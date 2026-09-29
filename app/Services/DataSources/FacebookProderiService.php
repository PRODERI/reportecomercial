<?php

namespace App\Services\DataSources;

/**
 * Facebook (pauta + página orgánica) de Proderi: la misma lógica que
 * `FacebookAdsService`, con las credenciales propias de la fuente
 * `facebook_proderi` (System User token, Ad Account y Page ID de Proderi).
 */
class FacebookProderiService extends FacebookAdsService
{
    public function sourceName(): string
    {
        return 'facebook_proderi';
    }
}
