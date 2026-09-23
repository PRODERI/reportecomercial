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
 * Conector del CRM de ACOFICUM: Krayin CRM (self-hosted, proyecto `laravel-crm`),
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
        return filled(SourceCredentials::get('crm_acoficum.base_url'))
            && filled(SourceCredentials::get('crm_acoficum.token'));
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
                'error_message' => 'Falta la URL base o el token del CRM Acoficum (Administración → Credenciales, o CRM_ACOFICUM_BASE_URL / CRM_ACOFICUM_API_TOKEN en .env).',
                'data' => [],
            ]);
        }

        try {
            $leads = $this->getWonLeads($startDate, $endDate);
            $moneda = SourceCredentials::get('crm_acoficum.currency');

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
             * Muchas negociaciones ganadas en Krayin nunca tienen la pestaña
             * "Productos" diligenciada (confirmado en producción 2026-09-23:
             * de 112 negociaciones ganadas en el rango, solo ~43 unidades
             * quedaban registradas en `products`), pero el vendedor sí nombra
             * el producto vendido directamente en el título del lead (ej.
             * "Certificación Oficial de Cumplimiento - ACOFICUM"). Si el lead
             * ganado no trae ningún producto, se usa su título como producto
             * sintético de cantidad 1 (con el valor de la negociación como
             * precio) para que "Productos más vendidos" refleje el total real
             * de negociaciones ganadas en vez de solo las que sí cargaron la
             * pestaña de productos.
             */
            $productos = collect($leads)
                ->flatMap(function (array $l) {
                    $items = collect($l['products'] ?? []);

                    if ($items->isEmpty()) {
                        return [[
                            'deal_id' => $l['id'],
                            'producto' => $l['title'] ?? 'Sin producto',
                            'precio' => (float) ($l['value'] ?? 0),
                            'cantidad' => 1.0,
                        ]];
                    }

                    return $items->map(fn (array $p) => [
                        'deal_id' => $l['id'],
                        'producto' => $p['name'] ?? '',
                        'precio' => (float) ($p['price'] ?? 0),
                        'cantidad' => (float) ($p['quantity'] ?? 0),
                    ])->all();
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
        return Http::baseUrl(rtrim((string) SourceCredentials::get('crm_acoficum.base_url'), '/').'/')
            ->withToken((string) SourceCredentials::get('crm_acoficum.token'))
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
