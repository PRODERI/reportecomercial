<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector de Bitrix24 CRM vía webhook REST entrante.
 *
 * Reglas de negocio heredadas del modelo Power BI existente de ACOFICUM
 * (ver CLAUDE.md sección 1.1): solo se consideran negociaciones del embudo
 * de ventas `CATEGORY_ID = 13`, y "ganada" es el stage `C13:WON` (confirmado
 * contra `crm.dealcategory.stage.list` del webhook real, no asumido).
 */
class Bitrix24Service implements DataSourceInterface
{
    /** Máximo de comandos por llamada a /batch.json (límite de Bitrix24). */
    private const BATCH_SIZE = 50;

    /** Límite de throttling entre lotes de batch, en requests/segundo. */
    private const REQUESTS_PER_SECOND = 2;

    public function sourceName(): string
    {
        return 'bitrix24';
    }

    public function validateConfig(): bool
    {
        return filled(config('services.bitrix24.webhook_url'));
    }

    /**
     * Extrae vendedores, negociaciones ganadas, productos vendidos y el
     * catálogo de orígenes, y los normaliza al esquema común (sección 1.4
     * del CLAUDE.md). Nunca lanza una excepción hacia afuera: cualquier
     * fallo de red o de la API se captura y se refleja como
     * `status: 'error'` para que el Job que la invoca no se rompa.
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
                'error_message' => 'BITRIX24_WEBHOOK_URL no está configurado.',
                'data' => [],
            ]);
        }

        try {
            $users = $this->getUsers();
            $wonDeals = $this->getWonDeals($startDate, $endDate);
            $dealIds = collect($wonDeals)->pluck('ID')->all();
            $productRows = $this->getProductRows($dealIds);
            $sourcesCatalog = $this->getSourcesCatalog();

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'vendedores' => collect($users)->map(fn (array $u) => [
                        'id' => $u['ID'],
                        'nombre' => trim(($u['NAME'] ?? '').' '.($u['LAST_NAME'] ?? '')),
                        'activo' => ($u['ACTIVE'] ?? false) === true || ($u['ACTIVE'] ?? null) === 'Y',
                    ])->values()->all(),
                    'negociaciones_ganadas' => collect($wonDeals)->map(fn (array $d) => [
                        'id' => $d['ID'],
                        'titulo' => $d['TITLE'] ?? '',
                        'vendedor_id' => $d['ASSIGNED_BY_ID'] ?? null,
                        'valor' => (float) ($d['OPPORTUNITY'] ?? 0),
                        'moneda' => $d['CURRENCY_ID'] ?? null,
                        // Bitrix24 devuelve DATE_CREATE/CLOSEDATE como ISO8601
                        // completo con la zona horaria del servidor donde corre la
                        // cuenta (ej. "2025-05-27T03:00:00+03:00" — no es UTC, es
                        // la zona configurada en el portal). Truncar el string a lo
                        // bruto daría la fecha vista DESDE esa zona, no desde
                        // Bogotá: un cierre a las 02:00 en +03:00 ya es el día
                        // anterior en America/Bogota (UTC-05:00, 8h de diferencia).
                        // Por eso se convierte explícitamente antes de quedarse solo
                        // con la fecha.
                        'fecha_creacion' => $this->normalizeDate($d['DATE_CREATE'] ?? null),
                        'fecha_cierre' => $this->normalizeDate($d['CLOSEDATE'] ?? null),
                        'origen_id' => $d['SOURCE_ID'] ?? null,
                    ])->values()->all(),
                    'productos_vendidos' => $productRows,
                    'origenes' => collect($sourcesCatalog)->map(fn (array $s) => [
                        'id' => $s['STATUS_ID'],
                        'nombre' => $s['NAME'],
                    ])->values()->all(),
                ],
            ]);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->error('Bitrix24Service::extract falló', ['message' => $message]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $message,
                'data' => [],
            ]);
        }
    }

    /** Cliente HTTP preconfigurado hacia el webhook de Bitrix24, con retry con backoff. */
    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.bitrix24.webhook_url'), '/').'/')
            ->retry(3, 200)
            ->timeout(30);
    }

    /** Lista todos los usuarios activos (vendedores), vía `user.get`. */
    public function getUsers(): array
    {
        return $this->client()
            ->get('user.get', ['FILTER' => ['ACTIVE' => 'true']])
            ->throw()
            ->json('result', []);
    }

    /**
     * Lista las negociaciones ganadas del embudo ACOFICUM (`CATEGORY_ID=13`,
     * stage `C13:WON`) cerradas dentro del rango, paginando con el cursor
     * `next` que devuelve `crm.deal.list` hasta agotar los resultados.
     */
    public function getWonDeals(string $startDate, string $endDate): array
    {
        $categoryId = config('services.bitrix24.category_id');
        $wonStageId = config('services.bitrix24.won_stage_id');

        $deals = [];
        $start = 0;

        do {
            $response = $this->client()->get('crm.deal.list', [
                'filter' => [
                    'CATEGORY_ID' => $categoryId,
                    'STAGE_ID' => $wonStageId,
                    '>=CLOSEDATE' => $startDate,
                    '<=CLOSEDATE' => $endDate,
                ],
                'select' => ['ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID', 'OPPORTUNITY', 'CURRENCY_ID', 'DATE_CREATE', 'CLOSEDATE', 'SOURCE_ID'],
                'start' => $start,
            ])->throw();

            $deals = array_merge($deals, $response->json('result', []));
            $start = $response->json('next');
        } while ($start !== null);

        return $deals;
    }

    /**
     * Obtiene las líneas de producto de cada negociación ganada vía
     * `crm.deal.productrows.get`, agrupando las peticiones en lotes de
     * `/batch.json` (máx. BATCH_SIZE comandos por lote) y espaciándolos
     * con `usleep()` para no exceder el límite de 2 req/seg de Bitrix24.
     */
    public function getProductRows(array $dealIds): array
    {
        if (empty($dealIds)) {
            return [];
        }

        $rows = [];
        $chunks = array_chunk($dealIds, self::BATCH_SIZE);

        foreach ($chunks as $index => $chunk) {
            $cmd = [];
            foreach ($chunk as $dealId) {
                $cmd["deal_{$dealId}"] = "crm.deal.productrows.get?id={$dealId}";
            }

            $response = $this->client()->post('batch.json', ['cmd' => $cmd])->throw();
            $results = $response->json('result.result', []);

            foreach ($results as $key => $productRows) {
                $dealId = (int) str_replace('deal_', '', (string) $key);

                foreach ((array) $productRows as $row) {
                    $rows[] = [
                        'deal_id' => $dealId,
                        'producto' => $row['PRODUCT_NAME'] ?? '',
                        'precio' => (float) ($row['PRICE'] ?? 0),
                        'cantidad' => (float) ($row['QUANTITY'] ?? 0),
                    ];
                }
            }

            if ($index < count($chunks) - 1) {
                usleep((int) (1_000_000 / self::REQUESTS_PER_SECOND));
            }
        }

        return $rows;
    }

    /** Catálogo de orígenes (`SOURCE_ID` → nombre legible) vía `crm.status.list`. */
    public function getSourcesCatalog(): array
    {
        return $this->client()
            ->get('crm.status.list', ['filter' => ['ENTITY_ID' => 'SOURCE']])
            ->throw()
            ->json('result', []);
    }

    /**
     * Convierte un timestamp ISO8601 de Bitrix24 (en la zona horaria del
     * servidor del portal) a la fecha en America/Bogota, y se queda solo
     * con "YYYY-MM-DD" — el negocio opera en hora Colombia, así que todo
     * el dashboard (KPIs, agrupaciones por día/mes) debe basarse en esa
     * fecha, no en la del servidor de Bitrix24.
     */
    private function normalizeDate(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        return Carbon::parse($raw)->setTimezone('America/Bogota')->toDateString();
    }
}
