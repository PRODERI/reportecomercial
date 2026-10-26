<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector del CRM de ACOFICUM: Krayin CRM (self-hosted, proyecto `laravel-crm`),
 * reemplazo de Bitrix24 (ver `Bitrix24Service`, deshabilitado en
 * config/sources.php pero conservado por el histórico ya guardado).
 *
 * Krayin no trae una API REST propia para Leads (solo `api/user`) ni expone
 * los custom fields migrados desde Bitrix24 en su `LeadResource` interno, así
 * que el consumo es contra un endpoint de solo lectura construido a medida
 * en esa instalación: `GET /api/reports/leads` (Sanctum, ver
 * `app/Http/Controllers/Api/LeadReportController.php` y
 * `App\Console\Commands\IssueApiToken` en el repo de Krayin). "Ganada" se
 * filtra por `stage_code=won` — el código reservado de Krayin, estable frente
 * a renombrar la etiqueta de la etapa en Settings > Pipelines (a diferencia
 * del nombre de etapa, que sí puede cambiar entre instalaciones).
 */
class CrmAcoficumService implements DataSourceInterface
{
    /** Tamaño de página máximo que acepta LeadReportController (ver su validación `per_page: max:200`). */
    private const PER_PAGE = 200;

    public function sourceName(): string
    {
        return 'crm_acoficum';
    }

    public function validateConfig(): bool
    {
        return filled(config('services.crm_acoficum.base_url'))
            && filled(config('services.crm_acoficum.token'));
    }

    /**
     * Extrae las negociaciones ganadas (`stage_code=won`) cerradas dentro del
     * rango y las normaliza al esquema común (sección 1.4 del CLAUDE.md),
     * con el mismo shape que produce Bitrix24Service para que
     * `Ventas/RendimientoComercial` no tenga que distinguir el origen.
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
                'error_message' => 'CRM_ACOFICUM_BASE_URL o CRM_ACOFICUM_API_TOKEN no están configurados.',
                'data' => [],
            ]);
        }

        try {
            $leads = $this->getWonLeads($startDate, $endDate);
            $moneda = config('services.crm_acoficum.currency');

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
                Log::channel('sources')->error('CrmAcoficumService: no se pudo cargar el embudo completo', ['message' => $errorEmbudo]);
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
                 * Fecha real de venta (custom field `fecha_venta` migrado de
                 * Bitrix24), no `closed_at` — ver conversación 2026-09-21/22.
                 * `closed_at` es cuándo cambió la etapa en el CRM, que puede
                 * no coincidir con cuándo se cobró/facturó la venta.
                 * `RendimientoComercial` filtra y suma por este campo, con
                 * `fecha_cierre` como respaldo si viniera vacío.
                 */
                'fecha_venta' => $this->dateOnly($l['custom_fields']['fecha_venta'] ?? null),
                'origen_id' => $l['source'] ?? null,
            ])->values()->all();

            $productos = collect($leads)
                ->flatMap(fn (array $l) => collect($l['products'] ?? [])->map(fn (array $p) => [
                    'deal_id' => $l['id'],
                    'producto' => $p['name'] ?? '',
                    'precio' => (float) ($p['price'] ?? 0),
                    'cantidad' => (float) ($p['quantity'] ?? 0),
                ]))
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
            Log::channel('sources')->error('CrmAcoficumService::extract falló', ['message' => $message]);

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
        return Http::baseUrl(rtrim((string) config('services.crm_acoficum.base_url'), '/').'/')
            ->withToken((string) config('services.crm_acoficum.token'))
            ->acceptJson()
            ->retry(3, 200)
            ->timeout(30);
    }

    /**
     * Lista todas las negociaciones ganadas (`stage_code=won`) cerradas
     * dentro del rango, paginando con `meta.last_page` hasta agotar los
     * resultados. Filtra por `closed_at` (no `created_at`): "cerradas dentro
     * del rango" es lo que Bitrix24Service también hacía sobre `CLOSEDATE`.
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

    /** La API ya devuelve ISO 8601; nos quedamos solo con "YYYY-MM-DD". */
    private function dateOnly(?string $raw): ?string
    {
        return $raw === null ? null : substr($raw, 0, 10);
    }
}
