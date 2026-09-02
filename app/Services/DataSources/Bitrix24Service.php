<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class Bitrix24Service implements DataSourceInterface
{
    private const BATCH_SIZE = 50;

    private const REQUESTS_PER_SECOND = 2;

    public function sourceName(): string
    {
        return 'bitrix24';
    }

    public function validateConfig(): bool
    {
        return filled(config('services.bitrix24.webhook_url'));
    }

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
                        'fecha_cierre' => $d['CLOSEDATE'] ?? null,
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
            Log::error('Bitrix24Service::extract falló', ['message' => $e->getMessage()]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $e->getMessage(),
                'data' => [],
            ]);
        }
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.bitrix24.webhook_url'), '/').'/')
            ->retry(3, 200)
            ->timeout(30);
    }

    public function getUsers(): array
    {
        return $this->client()
            ->get('user.get', ['FILTER' => ['ACTIVE' => 'true']])
            ->throw()
            ->json('result', []);
    }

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
                'select' => ['ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID', 'OPPORTUNITY', 'CURRENCY_ID', 'CLOSEDATE', 'SOURCE_ID'],
                'start' => $start,
            ])->throw();

            $deals = array_merge($deals, $response->json('result', []));
            $start = $response->json('next');
        } while ($start !== null);

        return $deals;
    }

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

    public function getSourcesCatalog(): array
    {
        return $this->client()
            ->get('crm.status.list', ['filter' => ['ENTITY_ID' => 'SOURCE']])
            ->throw()
            ->json('result', []);
    }
}
