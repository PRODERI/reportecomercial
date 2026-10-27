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
    /** Días hacia atrás que se piden a `/{pixel}/stats` (ver getPixelEvents). */
    private const PIXEL_DIAS = 30;

    /** `action_type` de Meta para "conversación de mensajes iniciada" (click-to-WhatsApp/Messenger). */
    private const ACTION_MENSAJES = 'onsite_conversion.messaging_conversation_started_7d';

    /** `action_type` de Meta para visitas a la página de destino (requiere pixel/SDK en el destino). */
    private const ACTION_VISITA_PAGINA = 'landing_page_view';

    /** Días hacia atrás que se piden a nivel de anuncio (ver getAdInsights). */
    private const ANUNCIOS_DIAS = 90;

    /** `action_type` de Meta para clientes potenciales (leads). */
    private const ACTION_LEAD = 'lead';

    /** Prefijo del `action_type` de una conversión personalizada: `offsite_conversion.custom.<id>`. */
    private const ACTION_CUSTOM_PREFIX = 'offsite_conversion.custom.';

    /** `action_type` de Meta para reproducciones de video de 3 segundos. */
    private const ACTION_VIDEO_3S = 'video_view';

    /**
     * Campos de campaña solicitados a `/insights` (Marketing API).
     * `reach` (personas distintas alcanzadas) alimenta el KPI "Alcance" de
     * Facebook/Resumen — se suma día a día, por lo que en rangos largos
     * puede contar personas repetidas entre días (aclarado en la UI).
     * `inline_link_clicks` y los `video_*` alimentan Facebook/Campañas
     * (calidad del tráfico y retención de video).
     */
    private const FIELDS = [
        'campaign_id', 'campaign_name', 'spend', 'impressions', 'clicks', 'reach', 'actions',
        'inline_link_clicks',
        'video_p25_watched_actions', 'video_p50_watched_actions', 'video_p75_watched_actions',
        'video_p100_watched_actions', 'video_thruplay_watched_actions',
    ];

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
            $campanasInfo = $this->getCampaignsInfoSafe();
            $eventosPixel = $this->getPixelEventsSafe($startDate, $endDate);
            $personalizadas = $this->getCustomConversionsSafe();
            $adsetsInfo = $this->getAdsetsInfoSafe();
            $anuncios = $this->getAdsSafe($startDate, $endDate);

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'por_campana' => $rows,
                    'pagina_organica' => $paginaOrganica,
                    // Estado actual de la cuenta (no depende del rango): cuántas
                    // campañas siguen corriendo hoy, para Facebook/Detalle.
                    'campanas_activas' => $campanasActivas,
                    // Estado/objetivo/presupuesto por campaña (id => datos); vacío si esa llamada falló.
                    'campanas_info' => $campanasInfo,
                    // Eventos del Pixel / conjuntos de datos por día (ver getPixelEvents); vacío si falló.
                    'eventos_pixel' => $eventosPixel,
                    // id => nombre de las conversiones personalizadas de la cuenta (columnas extra de las tablas).
                    'conversiones_personalizadas' => $personalizadas,
                    // campaign_id => atribución y puja tomadas de sus conjuntos de anuncios.
                    'adsets_info' => $adsetsInfo,
                    // Anuncios: filas diarias (últimos ANUNCIOS_DIAS días) y estado actual (id => estado).
                    'por_anuncio' => $anuncios['filas'],
                    'anuncios_estado' => $anuncios['estados'],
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
                    // Solo conversaciones de mensajes iniciadas (WhatsApp/Messenger): `conversiones`
                    // suma TODAS las acciones (reproducciones, reacciones...) y no sirve para costear.
                    'mensajes' => $this->actionValue($row['actions'] ?? [], self::ACTION_MENSAJES),
                    'campana_id' => $row['campaign_id'] ?? '',
                    // Calidad del tráfico (campañas con enlace).
                    'clics_enlace' => (int) ($row['inline_link_clicks'] ?? 0),
                    'visitas_pagina' => $this->actionValue($row['actions'] ?? [], self::ACTION_VISITA_PAGINA),
                    // Video: reproducciones de 3s (acción `video_view`) y quienes llegaron a cada hito.
                    'video_3s' => $this->actionValue($row['actions'] ?? [], self::ACTION_VIDEO_3S),
                    'video_p25' => $this->videoValue($row['video_p25_watched_actions'] ?? []),
                    'video_p50' => $this->videoValue($row['video_p50_watched_actions'] ?? []),
                    'video_p75' => $this->videoValue($row['video_p75_watched_actions'] ?? []),
                    'video_p100' => $this->videoValue($row['video_p100_watched_actions'] ?? []),
                    'thruplay' => $this->videoValue($row['video_thruplay_watched_actions'] ?? []),
                    // Clientes potenciales (acción `lead`, ya agrupa formularios, pixel y mensajes).
                    'leads' => $this->actionValue($row['actions'] ?? [], self::ACTION_LEAD),
                    // Conversiones personalizadas (id => cantidad); el nombre sale de `conversiones_personalizadas`.
                    'personalizadas' => $this->customConversionValues($row['actions'] ?? []),
                ];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $rows;
    }

    /**
     * Rendimiento por anuncio (`level=ad`), día por día, de los últimos ANUNCIOS_DIAS días como
     * máximo: a nivel de anuncio el histórico completo multiplicaría las filas del snapshot, así
     * que se acota igual que los eventos del Pixel. Complementaria a getCampaignInsights().
     *
     * @return list<array<string, mixed>>
     */
    public function getAdInsights(string $startDate, string $endDate): array
    {
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');
        $version = config('services.facebook_ads.api_version');
        $desde = max($startDate, Carbon::today()->subDays(self::ANUNCIOS_DIAS)->toDateString());

        $rows = [];
        $url = "https://graph.facebook.com/{$version}/".SourceCredentials::get($this->sourceName().'.ad_account_id').'/insights';
        $params = [
            'level' => 'ad',
            'fields' => 'ad_id,ad_name,adset_name,campaign_id,campaign_name,spend,impressions,reach,clicks,inline_link_clicks,actions',
            'time_range' => json_encode(['since' => $desde, 'until' => $endDate]),
            'time_increment' => 1,
            'limit' => 200,
        ];

        do {
            $response = $this->getPage($token, $url, $params);

            foreach ($response->json('data', []) as $row) {
                $actions = $row['actions'] ?? [];
                $rows[] = [
                    'fecha' => $row['date_start'] ?? null,
                    'anuncio_id' => $row['ad_id'] ?? '',
                    'anuncio' => $row['ad_name'] ?? '',
                    'conjunto' => $row['adset_name'] ?? '',
                    'campana_id' => $row['campaign_id'] ?? '',
                    'campana' => $row['campaign_name'] ?? '',
                    'gasto' => (float) ($row['spend'] ?? 0),
                    'impresiones' => (int) ($row['impressions'] ?? 0),
                    'alcance' => (int) ($row['reach'] ?? 0),
                    'clics' => (int) ($row['clicks'] ?? 0),
                    'clics_enlace' => (int) ($row['inline_link_clicks'] ?? 0),
                    'mensajes' => $this->actionValue($actions, self::ACTION_MENSAJES),
                    'visitas_pagina' => $this->actionValue($actions, self::ACTION_VISITA_PAGINA),
                    'leads' => $this->actionValue($actions, self::ACTION_LEAD),
                    'personalizadas' => $this->customConversionValues($actions),
                ];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $rows;
    }

    /**
     * Estado actual de cada anuncio (id => effective_status) desde `/ads`.
     *
     * @return array<string, string>
     */
    public function getAdsStatus(): array
    {
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');
        $version = config('services.facebook_ads.api_version');
        $url = "https://graph.facebook.com/{$version}/".SourceCredentials::get($this->sourceName().'.ad_account_id').'/ads';
        $params = ['fields' => 'effective_status', 'limit' => 200];
        $estados = [];

        do {
            $response = $this->getPage($token, $url, $params);

            foreach ($response->json('data', []) as $a) {
                $estados[(string) ($a['id'] ?? '')] = (string) ($a['effective_status'] ?? '');
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $estados;
    }

    /**
     * Los anuncios son información complementaria: si fallan (permiso, cuota) no deben tumbar la fuente.
     *
     * @return array{filas: list<array<string, mixed>>, estados: array<string, string>}
     */
    private function getAdsSafe(string $startDate, string $endDate): array
    {
        try {
            $filas = $this->getAdInsights($startDate, $endDate);
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getAdInsights falló', ['message' => SecretMasker::mask($e->getMessage())]);

            return ['filas' => [], 'estados' => []];
        }

        try {
            $estados = $this->getAdsStatus();
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getAdsStatus falló', ['message' => SecretMasker::mask($e->getMessage())]);
            $estados = [];
        }

        return ['filas' => $filas, 'estados' => $estados];
    }

    /**
     * Eventos de cada Pixel / conjunto de datos de la cuenta publicitaria, sumados por día.
     * Descubre los conjuntos con `/{cuenta}/adspixels` y pide `/{id}/stats?aggregation=event`,
     * que entrega conteos HORA por hora (en UTC): aquí se pasan a la zona horaria de la app y
     * se suman por día. Meta solo conserva estos conteos un tiempo y cada página trae ~4 días de
     * horas, así que se limita a los últimos PIXEL_DIAS días para no multiplicar las llamadas.
     * Un conjunto que falle (permiso, tipo sin `/stats`) se omite sin afectar a los demás.
     *
     * @return list<array{id: string, nombre: string, eventos: list<array{fecha: string, evento: string, cantidad: int}>}>
     */
    public function getPixelEvents(string $startDate, string $endDate): array
    {
        $adAccountId = SourceCredentials::get($this->sourceName().'.ad_account_id');
        $version = config('services.facebook_ads.api_version');
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');

        $desde = max($startDate, Carbon::today()->subDays(self::PIXEL_DIAS)->toDateString());
        $hasta = Carbon::parse($endDate)->addDay()->toDateString(); // `end_time` es exclusivo
        $zona = config('app.timezone');

        $pixels = [];
        $url = "https://graph.facebook.com/{$version}/{$adAccountId}/adspixels";
        $params = ['fields' => 'id,name', 'limit' => 50];

        do {
            $response = $this->getPage($token, $url, $params);

            foreach ($response->json('data', []) as $p) {
                $pixels[] = ['id' => (string) ($p['id'] ?? ''), 'nombre' => (string) ($p['name'] ?? '')];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        $resultado = [];

        foreach ($pixels as $pixel) {
            try {
                $porDia = [];
                $statsUrl = "https://graph.facebook.com/{$version}/{$pixel['id']}/stats";
                $statsParams = ['aggregation' => 'event', 'start_time' => $desde, 'end_time' => $hasta, 'limit' => 1000];

                do {
                    $response = $this->getPage($token, $statsUrl, $statsParams);

                    foreach ($response->json('data', []) as $hora) {
                        $fecha = Carbon::parse($hora['start_time'] ?? 'now')->setTimezone($zona)->toDateString();

                        foreach ($hora['data'] ?? [] as $e) {
                            $clave = $fecha.'|'.($e['value'] ?? '');
                            $porDia[$clave] = ($porDia[$clave] ?? 0) + (int) ($e['count'] ?? 0);
                        }
                    }

                    $statsUrl = $response->json('paging.next');
                    $statsParams = [];
                } while ($statsUrl !== null);
            } catch (Throwable $e) {
                Log::channel('sources')->warning('FacebookAdsService::getPixelEvents falló para un conjunto de datos', [
                    'pixel' => $pixel['id'],
                    'message' => SecretMasker::mask($e->getMessage()),
                ]);

                continue;
            }

            if ($porDia === []) {
                continue;
            }

            $eventos = [];
            foreach ($porDia as $clave => $cantidad) {
                [$fecha, $evento] = explode('|', $clave, 2);
                $eventos[] = ['fecha' => $fecha, 'evento' => $evento, 'cantidad' => $cantidad];
            }

            $resultado[] = $pixel + ['eventos' => $eventos];
        }

        return $resultado;
    }

    /**
     * Igual que getCampaignsInfoSafe(): los eventos del Pixel son información complementaria
     * y no deben tumbar la fuente si falla el descubrimiento de conjuntos de datos.
     *
     * @return list<array<string, mixed>>
     */
    private function getPixelEventsSafe(string $startDate, string $endDate): array
    {
        try {
            return $this->getPixelEvents($startDate, $endDate);
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getPixelEvents falló', ['message' => SecretMasker::mask($e->getMessage())]);

            return [];
        }
    }

    /**
     * Metadatos de campañas es información complementaria: si esa llamada falla (permiso,
     * cuota) no debe tumbar toda la fuente, así que se registra y se devuelve vacío.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getCampaignsInfoSafe(): array
    {
        try {
            return $this->getCampaignsInfo();
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getCampaignsInfo falló', ['message' => SecretMasker::mask($e->getMessage())]);

            return [];
        }
    }

    /**
     * Valor de un `action_type` dentro de la lista `actions` de una fila de insights (0 si no viene).
     *
     * @param  array<int, array<string, mixed>>  $actions
     */
    private function actionValue(array $actions, string $actionType): float
    {
        return (float) (collect($actions)->firstWhere('action_type', $actionType)['value'] ?? 0);
    }

    /**
     * Cantidad por conversión personalizada dentro de `actions` (id => valor, solo las > 0).
     *
     * @param  array<int, array<string, mixed>>  $actions
     * @return array<string, float>
     */
    private function customConversionValues(array $actions): array
    {
        $valores = [];

        foreach ($actions as $a) {
            $tipo = (string) ($a['action_type'] ?? '');

            if (str_starts_with($tipo, self::ACTION_CUSTOM_PREFIX) && (float) ($a['value'] ?? 0) > 0) {
                $valores[substr($tipo, strlen(self::ACTION_CUSTOM_PREFIX))] = (float) $a['value'];
            }
        }

        return $valores;
    }

    /**
     * Nombres de las conversiones personalizadas de la cuenta (id => nombre), para titular las
     * columnas. Información complementaria: si falla (permiso, cuota) se registra y queda vacío.
     *
     * @return array<string, string>
     */
    private function getCustomConversionsSafe(): array
    {
        try {
            $token = SourceCredentials::get($this->sourceName().'.system_user_token');
            $version = config('services.facebook_ads.api_version');
            $url = 'https://graph.facebook.com/'.$version.'/'.SourceCredentials::get($this->sourceName().'.ad_account_id').'/customconversions';
            $params = ['fields' => 'id,name', 'limit' => 200];
            $nombres = [];

            do {
                $response = $this->getPage($token, $url, $params);

                foreach ($response->json('data', []) as $c) {
                    $nombres[(string) ($c['id'] ?? '')] = (string) ($c['name'] ?? '');
                }

                $url = $response->json('paging.next');
                $params = [];
            } while ($url !== null);

            return $nombres;
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getCustomConversions falló', ['message' => SecretMasker::mask($e->getMessage())]);

            return [];
        }
    }

    /**
     * Configuración de atribución y estrategia de puja por campaña, leídas de sus conjuntos de
     * anuncios (en Meta ambas viven ahí; la puja puede además venir de la campaña). Si una campaña
     * tiene varios conjuntos se toma el primero que las defina. Información complementaria:
     * si falla se registra y queda vacío.
     *
     * @return array<string, array{atribucion: ?string, puja: ?string}> Indexado por id de campaña.
     */
    private function getAdsetsInfoSafe(): array
    {
        try {
            $token = SourceCredentials::get($this->sourceName().'.system_user_token');
            $version = config('services.facebook_ads.api_version');
            $url = 'https://graph.facebook.com/'.$version.'/'.SourceCredentials::get($this->sourceName().'.ad_account_id').'/adsets';
            $params = ['fields' => 'campaign_id,attribution_spec,bid_strategy', 'limit' => 200];
            $info = [];
            $evento = ['CLICK_THROUGH' => 'clic', 'VIEW_THROUGH' => 'ver', 'ENGAGED_VIDEO_VIEW' => 'reproducción'];

            do {
                $response = $this->getPage($token, $url, $params);

                foreach ($response->json('data', []) as $s) {
                    $id = (string) ($s['campaign_id'] ?? '');
                    $atribucion = collect($s['attribution_spec'] ?? [])
                        ->map(fn (array $a) => ($a['window_days'] ?? '?').' '.((int) ($a['window_days'] ?? 0) === 1 ? 'día' : 'días').' tras '.($evento[$a['event_type'] ?? ''] ?? strtolower((string) ($a['event_type'] ?? ''))))
                        ->implode(' o ');

                    $info[$id] = [
                        'atribucion' => ($info[$id]['atribucion'] ?? null) ?: ($atribucion ?: null),
                        'puja' => ($info[$id]['puja'] ?? null) ?: ($s['bid_strategy'] ?? null),
                    ];
                }

                $url = $response->json('paging.next');
                $params = [];
            } while ($url !== null);

            return $info;
        } catch (Throwable $e) {
            Log::channel('sources')->warning('FacebookAdsService::getAdsetsInfo falló', ['message' => SecretMasker::mask($e->getMessage())]);

            return [];
        }
    }

    /**
     * Los campos `video_*_watched_actions` vienen como lista de `{action_type, value}`
     * (un solo elemento, `video_view`); se devuelve su valor sumado.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function videoValue(array $items): float
    {
        return (float) collect($items)->sum(fn (array $a) => (float) ($a['value'] ?? 0));
    }

    /**
     * Estado, objetivo y presupuesto de cada campaña (endpoint `/campaigns`, todas las
     * campañas, no solo las activas). Es estado ACTUAL de la cuenta, no depende del rango.
     * Los presupuestos llegan en la unidad mínima de la moneda de la cuenta (Meta); el peso
     * colombiano no tiene centavos, así que ya vienen en pesos y se guardan tal cual.
     *
     * @return array<string, array<string, mixed>> Indexado por id de campaña.
     */
    public function getCampaignsInfo(): array
    {
        $adAccountId = SourceCredentials::get($this->sourceName().'.ad_account_id');
        $version = config('services.facebook_ads.api_version');
        $token = SourceCredentials::get($this->sourceName().'.system_user_token');

        $info = [];
        $url = "https://graph.facebook.com/{$version}/{$adAccountId}/campaigns";
        $params = [
            'fields' => 'name,effective_status,objective,daily_budget,lifetime_budget,start_time,stop_time,bid_strategy',
            'limit' => 200,
        ];

        do {
            $response = $this->getPage($token, $url, $params);

            foreach ($response->json('data', []) as $c) {
                $info[(string) ($c['id'] ?? '')] = [
                    'nombre' => $c['name'] ?? '',
                    'estado' => $c['effective_status'] ?? null,
                    'objetivo' => $c['objective'] ?? null,
                    'presupuesto_diario' => isset($c['daily_budget']) ? (float) $c['daily_budget'] : null,
                    'presupuesto_total' => isset($c['lifetime_budget']) ? (float) $c['lifetime_budget'] : null,
                    'inicio' => $c['start_time'] ?? null,
                    'fin' => $c['stop_time'] ?? null,
                    'puja' => $c['bid_strategy'] ?? null,
                ];
            }

            $url = $response->json('paging.next');
            $params = [];
        } while ($url !== null);

        return $info;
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
