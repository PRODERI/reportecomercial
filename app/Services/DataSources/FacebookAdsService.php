<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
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
    /**
     * Campos de campaña solicitados a `/insights` (Marketing API).
     * `reach` (personas distintas alcanzadas) alimenta el KPI "Alcance" de
     * Facebook/Resumen — se suma día a día, por lo que en rangos largos
     * puede contar personas repetidas entre días (aclarado en la UI).
     */
    private const FIELDS = ['campaign_name', 'spend', 'impressions', 'clicks', 'reach', 'actions'];

    /**
     * Métricas orgánicas diarias solicitadas a `/{page_id}/insights`.
     * `page_fans` (seguidores por día) ya NO es una métrica válida en la
     * Graph API actual (Meta la deprecó junto con varias otras de
     * audiencia) — confirmado en vivo contra la cuenta real: devuelve
     * `(#100) The value must be a valid insights metric`. No hay
     * reemplazo directo; el histórico de seguidores se reconstruye a
     * partir de los propios `DataSnapshot` guardados en cada refresh (ver
     * `Facebook/Pagina.php`), no desde esta llamada.
     */
    private const PAGE_INSIGHTS_METRICS = ['page_views_total', 'page_post_engagements'];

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
        return filled(SourceCredentials::get($this->sourceName().'.system_user_token'))
            && filled(SourceCredentials::get($this->sourceName().'.ad_account_id'))
            && filled(SourceCredentials::get($this->sourceName().'.page_id'));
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
            // Sin agregar aquí (gasto/impresiones/etc. totales): las filas
            // vienen a nivel diario+campaña (`time_increment=1`), y son
            // App\Livewire\Dashboard\Facebook\Resumen/Detalle quienes
            // agrupan por campaña y filtran por rango — así los KPIs
            // respetan el Desde/Hasta que elige el usuario en la UI.
            $rows = $this->getCampaignInsights($startDate, $endDate);
            $paginaOrganica = $this->getPageOrganicMetrics($startDate, $endDate);
            $campanasActivas = $this->getActiveCampaignsCount();

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'por_campana' => $rows,
                    'pagina_organica' => $paginaOrganica,
                    // Estado actual de la cuenta (no depende del rango): cuántas
                    // campañas siguen corriendo hoy, para Facebook/Detalle.
                    'campanas_activas' => $campanasActivas,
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
     * ctr, cpc, conversiones), paginando vía `paging.next` hasta agotar los
     * resultados.
     *
     * `time_increment=1` pide el desglose **día por día y por campaña**
     * (cada fila trae `date_start`) en vez de un único total por campaña
     * para todo el rango: sin esto, las vistas Resumen/Detalle no podrían
     * ofrecer un filtro Desde/Hasta real (solo podrían mostrar el período
     * completo cacheado). El costo es más filas por refresh, aceptable
     * para el volumen de campañas de este proyecto.
     */
    public function getCampaignInsights(string $startDate, string $endDate): array
    {
        $adAccountId = SourceCredentials::get($this->sourceName().'.ad_account_id');
        $version = config('services.facebook_ads.api_version');
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');

        $rows = [];
        $url = "https://graph.facebook.com/{$version}/{$adAccountId}/insights";
        $params = [
            'level' => 'campaign',
            'fields' => implode(',', self::FIELDS),
            'time_range' => json_encode(['since' => $startDate, 'until' => $endDate]),
            'time_increment' => 1,
            'limit' => 100,
        ];

        do {
            $response = $this->getPage($token, $url, $params);

            foreach ($response->json('data', []) as $row) {
                $rows[] = [
                    'fecha' => $row['date_start'] ?? null,
                    'campana' => $row['campaign_name'] ?? '',
                    'gasto' => (float) ($row['spend'] ?? 0),
                    'impresiones' => (int) ($row['impressions'] ?? 0),
                    'clics' => (int) ($row['clicks'] ?? 0),
                    'alcance' => (int) ($row['reach'] ?? 0),
                    'conversiones' => collect($row['actions'] ?? [])->sum(fn (array $a) => (float) ($a['value'] ?? 0)),
                ];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $rows;
    }

    /**
     * GET de una página del Graph API. Con `$params` vacío (páginas 2+, cuyo
     * `paging.next` ya trae cursor, campos y rango en la propia URL) se llama
     * `get($url)` a secas: pasar `[]` como segundo argumento hace que Laravel
     * envíe `query => []` y Guzzle reemplace TODA la query de la URL, con lo
     * que Facebook respondía una consulta por defecto de una sola fila y sin
     * página siguiente (truncaba el histórico a 100 filas + 1 fila espuria).
     *
     * @param  array<string, mixed>  $params
     */
    private function getPage(string $token, string $url, array $params): Response
    {
        $request = Http::withToken($token)->retry(3, 200);

        return ($params === [] ? $request->get($url) : $request->get($url, $params))->throw();
    }

    /**
     * Cuenta las campañas con `effective_status = ACTIVE` **ahora mismo**
     * (no depende del rango Desde/Hasta — es un dato de estado actual de
     * la cuenta, no una métrica del período). Llamada distinta de
     * getCampaignInsights(): consulta `/campaigns`, no `/insights`.
     */
    public function getActiveCampaignsCount(): int
    {
        $adAccountId = SourceCredentials::get($this->sourceName().'.ad_account_id');
        $version = config('services.facebook_ads.api_version');
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');

        $count = 0;
        $url = "https://graph.facebook.com/{$version}/{$adAccountId}/campaigns";
        $params = [
            'fields' => 'effective_status',
            'filtering' => json_encode([['field' => 'effective_status', 'operator' => 'IN', 'value' => ['ACTIVE']]]),
            'limit' => 200,
        ];

        do {
            $response = $this->getPage($token, $url, $params);

            $count += count($response->json('data', []));
            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $count;
    }

    /** Máximo de días por ventana en `/{page_id}/insights` (ver docblock de getPageOrganicMetrics). */
    private const PAGE_INSIGHTS_MAX_WINDOW_DAYS = 90;

    /**
     * Métricas orgánicas de la página (no pautadas): seguidores actuales,
     * vistas de contenido e interacciones. Independiente de
     * getCampaignInsights() — usa el Graph API de Página (FB_PAGE_ID), no
     * el de cuenta publicitaria.
     *
     * Dos particularidades de esta edge, confirmadas en vivo contra la
     * cuenta real (ninguna documentada de forma obvia por Meta):
     *  1. Exige un **Page Access Token**, no el System User token tal cual
     *     — usarlo directo devuelve `(#190) This method must be called
     *     with a Page Access Token`, que antes se malinterpretaba como
     *     "token expirado". Por eso se intercambia vía `getPageAccessToken()`.
     *  2. `since`/`until` no pueden abarcar más de ~93 días por llamada
     *     (`error_subcode 1504016`, "Intervalo de tiempo demasiado
     *     amplio") — a diferencia de la Marketing API, que sí acepta el
     *     rango de 3 años por defecto sin problema. Por eso el rango se
     *     parte en ventanas de PAGE_INSIGHTS_MAX_WINDOW_DAYS y se hace una
     *     llamada por ventana, acumulando los resultados.
     */
    public function getPageOrganicMetrics(string $startDate, string $endDate): array
    {
        $pageId = SourceCredentials::get($this->sourceName().'.page_id');
        $version = config('services.facebook_ads.api_version');
        $systemUserToken = SourceCredentials::get($this->sourceName().'.system_user_token');

        $seguidoresActuales = (int) Http::withToken($systemUserToken)
            ->retry(3, 200)
            ->get("https://graph.facebook.com/{$version}/{$pageId}", ['fields' => 'followers_count'])
            ->throw()
            ->json('followers_count', 0);

        $pageToken = $this->getPageAccessToken($pageId, $version, $systemUserToken);
        $porDia = [];

        foreach (self::PAGE_INSIGHTS_METRICS as $metric) {
            foreach ($this->windowsOf90Days($startDate, $endDate) as [$since, $until]) {
                $response = Http::withToken($pageToken)
                    ->retry(3, 200)
                    ->get("https://graph.facebook.com/{$version}/{$pageId}/insights", [
                        'metric' => $metric,
                        'period' => 'day',
                        'since' => $since,
                        'until' => $until,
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
        }

        $serie = collect($porDia)
            ->map(fn (array $valores, string $fecha) => [
                'fecha' => $fecha,
                'vistas' => $valores['page_views_total'] ?? 0,
                'interacciones' => $valores['page_post_engagements'] ?? 0,
            ])
            ->sortBy('fecha')
            ->values();

        return [
            'seguidores_actuales' => $seguidoresActuales,
            'vistas_contenido_total' => $serie->sum('vistas'),
            'interacciones_total' => $serie->sum('interacciones'),
            'por_dia' => $serie->all(),
        ];
    }

    /**
     * Parte [startDate, endDate] en ventanas consecutivas de máximo
     * PAGE_INSIGHTS_MAX_WINDOW_DAYS días (ver límite de la Page Insights
     * API en el docblock de getPageOrganicMetrics).
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function windowsOf90Days(string $startDate, string $endDate): array
    {
        $windows = [];
        $cursor = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        while ($cursor->lte($end)) {
            $windowEnd = $cursor->copy()->addDays(self::PAGE_INSIGHTS_MAX_WINDOW_DAYS - 1)->min($end);
            $windows[] = [$cursor->toDateString(), $windowEnd->toDateString()];
            $cursor = $windowEnd->copy()->addDay();
        }

        return $windows;
    }

    /**
     * Intercambia el System User token por un Page Access Token, requerido
     * por la edge `/{page_id}/insights` (ver docblock de
     * getPageOrganicMetrics). El System User debe tener asignado el activo
     * de la página con el rol correspondiente en Meta Business Suite.
     */
    private function getPageAccessToken(string $pageId, string $version, string $systemUserToken): string
    {
        return (string) Http::withToken($systemUserToken)
            ->retry(3, 200)
            ->get("https://graph.facebook.com/{$version}/{$pageId}", ['fields' => 'access_token'])
            ->throw()
            ->json('access_token');
    }

    /** Detecta si la excepción HTTP corresponde específicamente a un token OAuth expirado/inválido (código 190). */
    private function isOAuthError(Throwable $e): bool
    {
        return str_contains($e->getMessage(), '"code":190') || str_contains($e->getMessage(), '(#190)');
    }
}
