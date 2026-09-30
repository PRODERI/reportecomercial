<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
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

            $vendedores = collect($leads)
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

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'vendedores' => $vendedores,
                    'negociaciones_ganadas' => $negociaciones,
                    'productos_vendidos' => $productos,
                    'origenes' => $origenes,
                ],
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
        $leads = [];
        $page = 1;
        $lastPage = 1;

        do {
            $response = $this->client()->get('api/reports/leads', [
                'from' => $startDate,
                'to' => $endDate,
                'date_field' => 'closed_at',
                'stage_code' => 'won',
                'per_page' => self::PER_PAGE,
                'page' => $page,
            ])->throw();

            $leads = array_merge($leads, $response->json('data', []));
            $lastPage = (int) $response->json('meta.last_page', 1);
            $page++;
        } while ($page <= $lastPage);

        return $leads;
    }

    /** La API ya devuelve ISO 8601; nos quedamos solo con "YYYY-MM-DD". */
    private function dateOnly(?string $raw): ?string
    {
        return $raw === null ? null : substr($raw, 0, 10);
    }
}
