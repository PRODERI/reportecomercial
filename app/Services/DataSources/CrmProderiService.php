<?php

namespace App\Services\DataSources;

/**
 * Krayin CRM de Proderi (fuente `crm_proderi`): el mismo CRM que usa ACOFICUM
 * pero instalado en otro servidor, con su propia URL, token y moneda.
 * Toda la lógica vive en `KrayinCrmService`.
 */
class CrmProderiService extends KrayinCrmService
{
    public function sourceName(): string
    {
        return 'crm_proderi';
    }

    protected function label(): string
    {
        return 'CRM Proderi';
    }
}
