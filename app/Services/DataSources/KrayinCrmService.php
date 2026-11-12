<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\IdentityHash;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lógica compartida de los conectores contra una instalación de Krayin CRM.
 * Cada instalación (ACOFICUM, Proderi...) es una fuente distinta con sus
 * propias credenciales: la subclase solo define `sourceName()` (que además
 * es el prefijo de sus claves en `SourceCredentials` y `config/services.php`)
 * y `label()` para los mensajes de error.
 *
 * Conector original del CRM de ACOFICUM: Krayin CRM (self-hosted, proyecto `laravel-crm`),
 * única fuente de datos de ventas desde 2026-09-21.
 *
 * Krayin no trae una API REST propia para Leads (solo `api/user`) ni expone
 * los custom fields migrados desde el CRM anterior en su `LeadResource` interno, así
 * que el consumo es contra un endpoint de solo lectura construido a medida
 * en esa instalación: `GET /api/reports/leads` (Sanctum, ver
 * `app/Http/Controllers/Api/LeadReportController.php` y
 * `App\Console\Commands\IssueApiToken` en el repo de Krayin). "Ganada" se
 * filtra por `stage_code=won` — el código reservado de Krayin, estable frente
 * a renombrar la etiqueta de la etapa en Settings > Pipelines (a diferencia
 * del nombre de etapa, que sí puede cambiar entre instalaciones).
 */
abstract class KrayinCrmService implements DataSourceInterface
{
    /** Tamaño de página máximo que acepta LeadReportController (ver su validación `per_page: max:200`). */
    private const PER_PAGE = 200;

    /** Nombre legible del CRM para mensajes de error, ej. "CRM Acoficum". */
    abstract protected function label(): string;

    public function validateConfig(): bool
    {
        return filled(SourceCredentials::get($this->sourceName().'.base_url'))
            && filled(SourceCredentials::get($this->sourceName().'.token'));
    }

    /**
     * Extrae las negociaciones ganadas (`stage_code=won`) cerradas dentro del
     * rango y las normaliza al esquema común (sección 1.4 del CLAUDE.md),
     * con el shape que consume `Ventas/RendimientoComercial`.
     */
    public function extract(string $startDate, string $endDate): array
    {
        $base = [
            'source' => $this->sourceName(),
            'extracted_at' => now()->toIso8601String(),
            'period' => ['start' => $startDate, 'end' => $endDate],
        ];

        if (! $this->validateConfig()) {
            return array_merge($base, [
                'status' => 'error',
                'error_message' => "Falta la URL base o el token de {$this->label()} (Administración → Credenciales, o las variables del CRM en .env).",
                'data' => [],
            ]);
        }

        try {
            $leads = $this->getWonLeads($startDate, $endDate);
            $moneda = SourceCredentials::get($this->sourceName().'.currency');

            /**
             * Embudo completo (todas las etapas, sin filtro de fecha). Se aísla
             * del bloque de ganadas: si falla, `RendimientoComercial` sigue
             * funcionando con su dato y el snapshot queda como `partial`.
             */
            $todos = null;
            $errorEmbudo = null;

            try {
                $todos = $this->getAllLeads();
            } catch (Throwable $e) {
                $errorEmbudo = SecretMasker::mask($e->getMessage());
                Log::channel('sources')->error(static::class.': no se pudo cargar el embudo completo', ['message' => $errorEmbudo]);
            }

            $vendedores = collect($todos ?? [])
                ->merge($leads)
                ->filter(fn (array $l) => filled($l['owner']['id'] ?? null))
                ->unique(fn (array $l) => $l['owner']['id'])
                ->map(fn (array $l) => [
                    'id' => $l['owner']['id'],
                    'nombre' => $l['owner']['name'] ?? '',
                    'activo' => true,
                ])
                ->values()
                ->all();

            // Krayin no expone un id numérico para el origen en esta API (solo
            // el nombre) — se usa el propio nombre como identificador, igual
            // de estable para agrupar y suficientemente legible para mostrar.
            $origenes = collect($leads)
                ->pluck('source')
                ->filter()
                ->unique()
                ->map(fn (string $nombre) => ['id' => $nombre, 'nombre' => $nombre])
                ->values()
                ->all();

            $negociaciones = collect($leads)->map(fn (array $l) => [
                'id' => $l['id'],
                'titulo' => $l['title'] ?? '',
                'vendedor_id' => $l['owner']['id'] ?? null,
                'valor' => (float) ($l['value'] ?? 0),
                'moneda' => $moneda,
                'fecha_creacion' => $this->dateOnly($l['created_at'] ?? null),
                'fecha_cierre' => $this->dateOnly($l['closed_at'] ?? null),
                /**
                 * Fecha real de venta (custom field `fecha_venta` migrado del
                 * CRM anterior), no `closed_at` — ver conversación 2026-09-21/22.
                 * `closed_at` es cuándo cambió la etapa en el CRM, que puede
                 * no coincidir con cuándo se cobró/facturó la venta.
                 * `RendimientoComercial` filtra y suma por este campo, con
                 * `fecha_cierre` como respaldo si viniera vacío.
                 */
                'fecha_venta' => $this->dateOnly($l['custom_fields']['fecha_venta'] ?? null),
                'origen_id' => $l['source'] ?? null,
                // Correo y teléfono solo como huellas irreversibles, para cruzar con el Portal de Pagos (ver IdentityHash).
                'contacto' => $this->contactHashes($l),
                // Referencia de pago de ePayco: enlaza la venta con su pago en el Portal de Pagos (coincide con `reference`).
                'ref_epayco' => $this->normalizeRef($l['custom_fields']['ref_epayco'] ?? null),
                // Viene del CRM anterior (Bitrix24): se hizo en gran parte cuando el portal de pagos no operaba.
                'migrada_bitrix' => filled($l['custom_fields']['bitrix_deal_id'] ?? null),
                // Para identificar a quién se le vendió en el cruce con pagos (solo en las ganadas).
                'cliente' => [
                    'nombre' => $l['contact']['name'] ?? null,
                    'documento' => $l['contact']['document_number'] ?? null,
                    'empresa' => $l['contact']['organization']['name'] ?? null,
                ],
            ])->values()->all();

            /**
             * "Productos más vendidos" se arma desde la pestaña Productos de
             * cada lead ganado (`products`: nombre, cantidad, precio), ya que
             * desde 2026-09-30 el equipo comercial la diligencia en todos los
             * leads ganados. Antes se usaba el título del lead porque la
             * pestaña estaba incompleta (2026-09-23).
             *
             * Respaldo: si un lead ganado llega sin productos (ej. una
             * negociación nueva aún sin diligenciar), se cuenta una unidad con
             * el título del lead para que no desaparezca del reporte.
             */
            $productos = collect($leads)
                ->flatMap(function (array $l) {
                    $items = collect($l['products'] ?? [])
                        ->filter(fn ($p) => filled($p['name'] ?? null))
                        ->map(fn (array $p) => [
                            'deal_id' => $l['id'],
                            'producto' => trim($p['name']),
                            'precio' => (float) ($p['price'] ?? 0),
                            'cantidad' => (float) ($p['quantity'] ?? 1),
                        ]);

                    return $items->isNotEmpty() ? $items : [[
                        'deal_id' => $l['id'],
                        'producto' => $l['title'] ?? 'Sin producto',
                        'precio' => (float) ($l['value'] ?? 0),
                        'cantidad' => 1.0,
                    ]];
                })
                ->values()
                ->all();

            $data = [
                'vendedores' => $vendedores,
                'negociaciones_ganadas' => $negociaciones,
                'productos_vendidos' => $productos,
                'origenes' => $origenes,
            ];

            if ($todos !== null) {
                $data['leads'] = $this->normalizeLeads($todos);
            }

            return array_merge($base, [
                'status' => $errorEmbudo === null ? 'ok' : 'partial',
                'error_message' => $errorEmbudo === null ? null : 'Embudo completo no disponible: '.$errorEmbudo,
                'data' => $data,
            ]);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->error(static::class.'::extract falló', ['message' => $message]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $message,
                'data' => [],
            ]);
        }
    }

    /** Cliente HTTP preconfigurado hacia la API de reportes de Krayin, con retry con backoff. */
    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) SourceCredentials::get($this->sourceName().'.base_url'), '/').'/')
            ->withToken((string) SourceCredentials::get($this->sourceName().'.token'))
            ->acceptJson()
            ->retry(3, 200)
            ->timeout(30);
    }

    /**
     * Lista todas las negociaciones ganadas (`stage_code=won`) cerradas
     * dentro del rango, paginando con `meta.last_page` hasta agotar los
     * resultados. Filtra por `closed_at` (no `created_at`): el criterio de
     * negocio es "cerradas dentro del rango".
     */
    public function getWonLeads(string $startDate, string $endDate): array
    {
        return $this->fetchLeads([
            'from' => $startDate,
            'to' => $endDate,
            'date_field' => 'closed_at',
            'stage_code' => 'won',
        ]);
    }

    /**
     * Todos los leads del CRM en cualquier etapa y sin filtro de fecha: el
     * embudo por vendedor necesita los abiertos de hoy y los creados en
     * cualquier rango, y el filtrado Desde/Hasta ocurre en la vista.
     */
    public function getAllLeads(): array
    {
        return $this->fetchLeads([]);
    }

    /** Pagina `api/reports/leads` con `meta.last_page` hasta agotar los resultados. */
    private function fetchLeads(array $filters): array
    {
        $leads = [];
        $page = 1;
        $lastPage = 1;

        do {
            $response = $this->client()->get('api/reports/leads', $filters + [
                'per_page' => self::PER_PAGE,
                'page' => $page,
            ])->throw();

            $leads = array_merge($leads, $response->json('data', []));
            $lastPage = (int) $response->json('meta.last_page', 1);
            $page++;
        } while ($page <= $lastPage);

        return $leads;
    }

    /**
     * Versión mínima de cada lead para el embudo. A propósito NO se guardan
     * contacto, teléfonos, correos ni productos: el snapshot se versiona en
     * cada refresh y con miles de leads el payload crecería sin necesidad
     * (y sin exponer datos personales de clientes en `data_snapshots`).
     */
    private function normalizeLeads(array $leads): array
    {
        return collect($leads)->map(fn (array $l) => [
            'id' => $l['id'],
            'vendedor_id' => $l['owner']['id'] ?? null,
            'etapa_codigo' => $l['stage_code'] ?? null,
            'etapa' => $l['stage'] ?? null,
            'valor' => (float) ($l['value'] ?? 0),
            'origen_id' => $l['source'] ?? null,
            'fecha_creacion' => $this->dateOnly($l['created_at'] ?? null),
            'fecha_actualizacion' => $this->dateOnly($l['updated_at'] ?? null),
            'fecha_cierre' => $this->dateOnly($l['closed_at'] ?? null),
        ])->values()->all();
    }

    /**
     * Huellas de los correos, teléfonos y documento del contacto del lead. Acepta tanto
     * listas de textos como listas de `{value, label}` (formato de Krayin).
     *
     * @return array{emails: array<int, string>, telefonos: array<int, string>, documentos: array<int, string>}
     */
    private function contactHashes(array $lead): array
    {
        $contact = is_array($lead['contact'] ?? null) ? $lead['contact'] : [];

        $valores = function (array $claves) use ($contact): array {
            foreach ($claves as $clave) {
                $raw = $contact[$clave] ?? null;
                if ($raw === null || $raw === []) {
                    continue;
                }

                return collect(is_array($raw) && array_is_list($raw) ? $raw : [$raw])
                    ->map(fn ($v) => is_array($v) ? ($v['value'] ?? null) : $v)
                    ->filter(fn ($v) => is_string($v) || is_numeric($v))
                    ->map(fn ($v) => (string) $v)
                    ->all();
            }

            return [];
        };

        return [
            'emails' => collect($valores(['emails', 'email']))->map(IdentityHash::email(...))->filter()->unique()->values()->all(),
            'telefonos' => collect($valores(['contact_numbers', 'phones', 'phone']))->map(IdentityHash::phone(...))->filter()->unique()->values()->all(),
            'documentos' => collect($valores(['document_number']))->map(IdentityHash::document(...))->filter()->unique()->values()->all(),
        ];
    }

    /** Referencia en mayúsculas y sin separadores, igual que la guarda el portal; null si viene vacía. */
    private function normalizeRef(mixed $raw): ?string
    {
        $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $raw));

        return $ref === '' ? null : $ref;
    }

    /** La API ya devuelve ISO 8601; nos quedamos solo con "YYYY-MM-DD". */
    private function dateOnly(?string $raw): ?string
    {
        return $raw === null ? null : substr($raw, 0, 10);
    }
}
