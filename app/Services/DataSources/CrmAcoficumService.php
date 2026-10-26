<?php

namespace App\Services\DataSources;

/**
 * Krayin CRM de ACOFICUM (fuente `crm_acoficum`, única fuente de ventas de
 * ACOFICUM desde 2026-09-21). Toda la lógica vive en `KrayinCrmService`.
 */
class CrmAcoficumService extends KrayinCrmService
{
    public function sourceName(): string
    {
        return 'crm_acoficum';
    }

    protected function label(): string
    {
        return 'CRM Acoficum';
    }
}
