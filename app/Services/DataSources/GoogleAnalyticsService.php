<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Conector de Google Analytics 4 (GA4 Data API) vía Service Account.
 *
 * No depende de `google/auth` ni `google/analytics-data`: firma su propio
 * JWT (RS256) con la clave privada del service account y lo intercambia por
 * un access token OAuth2 directamente contra el endpoint de Google, para
 * evitar una dependencia pesada solo por esta autenticación (ver CLAUDE.md
 * sección 1.2, que deja ambas opciones abiertas).
 */
class GoogleAnalyticsService implements DataSourceInterface
{
    /** Scope de solo lectura de GA4 Data API requerido por el JWT. */
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const DATA_API_BASE = 'https://analyticsdata.googleapis.com/v1beta';

    public function sourceName(): string
    {
        return 'ga4';
    }

    /**
     * Verifica que exista `GA4_PROPERTY_ID` y que el archivo del service
     * account (`GA4_SERVICE_ACCOUNT_PATH`) exista, sea JSON válido y tenga
     * las claves necesarias para firmar el JWT.
     */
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

    /**
     * Extrae 5 vistas del mismo rango (totales, por canal, por origen/medio,
     * por día y por página) usando las métricas/dimensiones base definidas
     * en CLAUDE.md sección 1.2, y las normaliza al esquema común. `por_pagina`
     * (dimensión `pagePath`, métrica `screenPageViews`) no estaba en la
     * lista original de dimensiones base, pero es necesaria para alimentar
     * la vista "Top Páginas" (ver `Ga4/TopPaginas.php`). Nunca deja escapar
     * una excepción: cualquier fallo de auth o de la API se refleja como
     * `status: 'error'`.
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
            $porPagina = $this->runReport($token, $startDate, $endDate, ['pagePath'], ['screenPageViews']);

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'resumen' => $resumenRows[0] ?? array_fill_keys($metrics, 0.0),
                    'por_canal' => $porCanal,
                    'por_origen' => $porOrigen,
                    'por_dia' => $porDia,
                    'por_pagina' => collect($porPagina)
                        ->sortByDesc('screenPageViews')
                        ->values()
                        ->take(20)
                        ->all(),
                ],
            ]);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->error('GoogleAnalyticsService::extract falló', ['message' => $message]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $message,
                'data' => [],
            ]);
        }
    }

    /**
     * Lee y decodifica el JSON del service account, buscándolo primero
     * relativo a la raíz del proyecto y luego en el disco de Storage.
     * Devuelve null si no existe o no es JSON válido (usado tanto por
     * validateConfig() como por getAccessToken()).
     */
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

    /**
     * Genera un access token OAuth2 vía el flujo "JWT Bearer" de Google:
     * construye y firma un JWT (RS256) con la private_key del service
     * account, y lo intercambia por un access_token en `token_uri`.
     * El token dura 1 hora (`exp`) y se solicita uno nuevo en cada extract().
     */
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

    /**
     * Llama a `properties/{id}:runReport` con las dimensiones/métricas
     * dadas y aplana la respuesta (dimensionHeaders/metricHeaders + rows)
     * en un array asociativo por fila, indexado por nombre de campo.
     * Un array de dimensiones vacío produce una sola fila con los totales.
     */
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
