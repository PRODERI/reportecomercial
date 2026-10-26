<?php

namespace App\Services\DataSources;

/**
 * Google Analytics 4 de Proderi: la misma lógica que `GoogleAnalyticsService`,
 * con las credenciales propias de la fuente `ga4_proderi` (propiedad y
 * service account de Proderi).
 */
class GoogleAnalyticsProderiService extends GoogleAnalyticsService
{
    public function sourceName(): string
    {
        return 'ga4_proderi';
    }
}
