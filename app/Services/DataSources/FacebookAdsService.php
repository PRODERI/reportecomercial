<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FacebookAdsService implements DataSourceInterface
{
    private const FIELDS = ['campaign_name', 'spend', 'impressions', 'clicks', 'ctr', 'cpc', 'actions'];

    public function sourceName(): string
    {
        return 'facebook_ads';
    }

    public function validateConfig(): bool
    {
        return filled(config('services.facebook_ads.system_user_token'))
            && filled(config('services.facebook_ads.ad_account_id'));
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
                'error_message' => 'FB_SYSTEM_USER_TOKEN o FB_AD_ACCOUNT_ID no configurados.',
                'data' => [],
            ]);
        }

        try {
            $rows = $this->getCampaignInsights($startDate, $endDate);

            $resumen = [
                'gasto' => collect($rows)->sum('gasto'),
                'impresiones' => collect($rows)->sum('impresiones'),
                'clics' => collect($rows)->sum('clics'),
                'conversiones' => collect($rows)->sum('conversiones'),
            ];

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'resumen' => $resumen,
                    'por_campana' => $rows,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('FacebookAdsService::extract falló', ['message' => $e->getMessage()]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $this->isOAuthError($e)
                    ? 'El token de Facebook Ads expiró o es inválido. Genera un nuevo System User token.'
                    : $e->getMessage(),
                'data' => [],
            ]);
        }
    }

    public function getCampaignInsights(string $startDate, string $endDate): array
    {
        $adAccountId = config('services.facebook_ads.ad_account_id');
        $version = config('services.facebook_ads.api_version');
        $token = config('services.facebook_ads.system_user_token');

        $rows = [];
        $url = "https://graph.facebook.com/{$version}/{$adAccountId}/insights";
        $params = [
            'level' => 'campaign',
            'fields' => implode(',', self::FIELDS),
            'time_range' => json_encode(['since' => $startDate, 'until' => $endDate]),
            'limit' => 100,
        ];

        do {
            $response = Http::withToken($token)
                ->retry(3, 200)
                ->get($url, $params)
                ->throw();

            foreach ($response->json('data', []) as $row) {
                $rows[] = [
                    'campana' => $row['campaign_name'] ?? '',
                    'gasto' => (float) ($row['spend'] ?? 0),
                    'impresiones' => (int) ($row['impressions'] ?? 0),
                    'clics' => (int) ($row['clicks'] ?? 0),
                    'ctr' => (float) ($row['ctr'] ?? 0),
                    'cpc' => (float) ($row['cpc'] ?? 0),
                    'conversiones' => collect($row['actions'] ?? [])->sum(fn (array $a) => (float) ($a['value'] ?? 0)),
                ];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $rows;
    }

    private function isOAuthError(Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'OAuthException') || str_contains($e->getMessage(), '"code":190');
    }
}
