<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GoogleAnalyticsService implements DataSourceInterface
{
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const DATA_API_BASE = 'https://analyticsdata.googleapis.com/v1beta';

    public function sourceName(): string
    {
        return 'ga4';
    }

    public function validateConfig(): bool
    {
        $path = config('services.ga4.service_account_path');

        if (blank(config('services.ga4.property_id')) || blank($path)) {
            return false;
        }

        $credentials = $this->readCredentials($path);

        return $credentials !== null
            && isset($credentials['client_email'], $credentials['private_key'], $credentials['token_uri']);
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
                'error_message' => 'Configuración de GA4 incompleta (GA4_PROPERTY_ID o service account inválidos).',
                'data' => [],
            ]);
        }

        try {
            $token = $this->getAccessToken();
            $metrics = ['sessions', 'activeUsers', 'conversions', 'totalRevenue'];

            $resumenRows = $this->runReport($token, $startDate, $endDate, [], $metrics);
            $porCanal = $this->runReport($token, $startDate, $endDate, ['sessionDefaultChannelGroup'], $metrics);
            $porOrigen = $this->runReport($token, $startDate, $endDate, ['sessionSourceMedium'], $metrics);
            $porDia = $this->runReport($token, $startDate, $endDate, ['date'], $metrics);

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'resumen' => $resumenRows[0] ?? array_fill_keys($metrics, 0.0),
                    'por_canal' => $porCanal,
                    'por_origen' => $porOrigen,
                    'por_dia' => $porDia,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('GoogleAnalyticsService::extract falló', ['message' => $e->getMessage()]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $e->getMessage(),
                'data' => [],
            ]);
        }
    }

    private function readCredentials(string $path): ?array
    {
        $fullPath = match (true) {
            file_exists(base_path($path)) => base_path($path),
            Storage::exists($path) => Storage::path($path),
            default => null,
        };

        if ($fullPath === null) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($fullPath), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function getAccessToken(): string
    {
        $credentials = $this->readCredentials(config('services.ga4.service_account_path'));

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => $credentials['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signatureInput = "{$header}.{$claims}";
        openssl_sign($signatureInput, $signature, $credentials['private_key'], 'sha256WithRSAEncryption');
        $jwt = $signatureInput.'.'.$this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->retry(3, 200)
            ->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])
            ->throw();

        return (string) $response->json('access_token');
    }

    private function runReport(string $token, string $startDate, string $endDate, array $dimensions, array $metrics): array
    {
        $propertyId = config('services.ga4.property_id');

        $response = Http::withToken($token)
            ->retry(3, 200)
            ->post(self::DATA_API_BASE."/properties/{$propertyId}:runReport", [
                'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
                'dimensions' => collect($dimensions)->map(fn (string $d) => ['name' => $d])->all(),
                'metrics' => collect($metrics)->map(fn (string $m) => ['name' => $m])->all(),
            ])
            ->throw();

        $dimensionHeaders = collect($response->json('dimensionHeaders', []))->pluck('name')->all();
        $metricHeaders = collect($response->json('metricHeaders', []))->pluck('name')->all();

        return collect($response->json('rows', []))
            ->map(function (array $row) use ($dimensionHeaders, $metricHeaders) {
                $values = [];

                foreach ($dimensionHeaders as $i => $name) {
                    $values[$name] = $row['dimensionValues'][$i]['value'] ?? null;
                }

                foreach ($metricHeaders as $i => $name) {
                    $values[$name] = (float) ($row['metricValues'][$i]['value'] ?? 0);
                }

                return $values;
            })
            ->values()
            ->all();
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
