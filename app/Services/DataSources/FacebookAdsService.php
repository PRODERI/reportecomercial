<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector de Facebook — cubre DOS APIs de Graph bajo una sola fuente
 * (`facebook_ads` en config/sources.php y en data_snapshots):
 *
 *  (a) Marketing API: campañas pagadas de la cuenta publicitaria
 *      (`getCampaignInsights`), autenticado con el mismo System User token.
 *  (b) Page Insights API: métricas orgánicas de la página — seguidores,
 *      vistas de contenido, interacciones — (`getPageOrganicMetrics`),
 *      que alimentan la vista "Facebook — Página (orgánico)".
 *
 * Ambos métodos son independientes entre sí (endpoints y datos distintos);
 * ver CLAUDE.md sección 1.3 para el detalle de por qué conviven en un
 * mismo Service en vez de separarse en dos fuentes.
 */
class FacebookAdsService implements DataSourceInterface
{
    /** Campos de campaña solicitados a `/insights` (Marketing API). */
    private const FIELDS = ['campaign_name', 'spend', 'impressions', 'clicks', 'ctr', 'cpc', 'actions'];

    /** Métricas orgánicas diarias solicitadas a `/{page_id}/insights`. */
    private const PAGE_INSIGHTS_METRICS = ['page_fans', 'page_views_total', 'page_post_engagements'];

    public function sourceName(): string
    {
        return 'facebook_ads';
    }

    /**
     * Requiere las tres variables de entorno: el token cubre ambas APIs
     * (pauta y orgánico), y se necesita tanto el ad_account_id como el
     * page_id porque cada una consulta un recurso distinto de Graph API.
     */
    public function validateConfig(): bool
    {
        return filled(config('services.facebook_ads.system_user_token'))
            && filled(config('services.facebook_ads.ad_account_id'))
            && filled(config('services.facebook_ads.page_id'));
    }

    /**
     * Extrae campañas pagadas + métricas orgánicas de página y las
     * normaliza al esquema común. Nunca lanza excepción hacia afuera:
     * distingue errores de OAuth (token expirado, código 190) para dar un
     * mensaje accionable en vez del error crudo de la API.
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
                'error_message' => 'FB_SYSTEM_USER_TOKEN, FB_AD_ACCOUNT_ID o FB_PAGE_ID no configurados.',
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

            $paginaOrganica = $this->getPageOrganicMetrics($startDate, $endDate);

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'resumen' => $resumen,
                    'por_campana' => $rows,
                    'pagina_organica' => $paginaOrganica,
                ],
            ]);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->error('FacebookAdsService::extract falló', ['message' => $message]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $this->isOAuthError($e)
                    ? 'El token de Facebook Ads expiró o es inválido. Genera un nuevo System User token.'
                    : $message,
                'data' => [],
            ]);
        }
    }

    /**
     * Marketing API: rendimiento por campaña (gasto, impresiones, clics,
     * ctr, cpc, conversiones) en el rango dado, paginando vía `paging.next`
     * hasta agotar los resultados.
     */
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

    /**
     * Métricas orgánicas de la página (no pautadas): seguidores, vistas de
     * contenido e interacciones. Independiente de getCampaignInsights() —
     * usa el Graph API de Página (FB_PAGE_ID), no el de cuenta publicitaria.
     */
    public function getPageOrganicMetrics(string $startDate, string $endDate): array
    {
        $pageId = config('services.facebook_ads.page_id');
        $version = config('services.facebook_ads.api_version');
        $token = config('services.facebook_ads.system_user_token');

        $seguidoresActuales = (int) Http::withToken($token)
            ->retry(3, 200)
            ->get("https://graph.facebook.com/{$version}/{$pageId}", ['fields' => 'followers_count'])
            ->throw()
            ->json('followers_count', 0);

        $porDia = [];

        foreach (self::PAGE_INSIGHTS_METRICS as $metric) {
            $response = Http::withToken($token)
                ->retry(3, 200)
                ->get("https://graph.facebook.com/{$version}/{$pageId}/insights", [
                    'metric' => $metric,
                    'period' => 'day',
                    'since' => $startDate,
                    'until' => $endDate,
                ])
                ->throw();

            $values = collect($response->json('data.0.values', []));

            foreach ($values as $point) {
                $fecha = substr((string) ($point['end_time'] ?? ''), 0, 10);
                $porDia[$fecha][$metric] = is_array($point['value'] ?? null)
                    ? array_sum($point['value'])
                    : (int) ($point['value'] ?? 0);
            }
        }

        $serie = collect($porDia)
            ->map(fn (array $valores, string $fecha) => [
                'fecha' => $fecha,
                'seguidores' => $valores['page_fans'] ?? 0,
                'vistas' => $valores['page_views_total'] ?? 0,
                'interacciones' => $valores['page_post_engagements'] ?? 0,
            ])
            ->sortBy('fecha')
            ->values();

        return [
            'seguidores_actuales' => $seguidoresActuales,
            'seguidores_inicio_rango' => $serie->first()['seguidores'] ?? null,
            'crecimiento_pct' => $this->crecimientoPct($serie),
            'vistas_contenido_total' => $serie->sum('vistas'),
            'interacciones_total' => $serie->sum('interacciones'),
            'tendencia_seguidores' => $serie->map(fn (array $d) => ['fecha' => $d['fecha'], 'seguidores' => $d['seguidores']])->all(),
            'por_dia' => $serie->all(),
        ];
    }

    /**
     * % de crecimiento de seguidores entre el primer y último punto de la
     * serie diaria del rango. Null si no hay serie o el punto inicial es 0
     * (para evitar división por cero).
     *
     * @param  \Illuminate\Support\Collection<int, array{fecha: string, seguidores: int, vistas: int, interacciones: int}>  $serie
     */
    private function crecimientoPct($serie): ?float
    {
        $inicio = $serie->first()['seguidores'] ?? null;
        $fin = $serie->last()['seguidores'] ?? null;

        if (! $inicio) {
            return null;
        }

        return round((($fin - $inicio) / $inicio) * 100, 2);
    }

    /** Detecta si la excepción HTTP corresponde a un token OAuth expirado/inválido (código 190). */
    private function isOAuthError(Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'OAuthException') || str_contains($e->getMessage(), '"code":190');
    }
}
