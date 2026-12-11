<?php

return [

    // Formulario "Formulario AFILIADOS" de https://acoficum.org/afiliacion/ (gform_8).
    'form_id' => (int) env('AFILIACIONES_GF_FORM_ID', 8),

    // Se envía en la cabecera `X-Webhook-Token` del webhook de Gravity Forms.
    // Sin token configurado el endpoint rechaza todo.
    'webhook_token' => env('AFILIACIONES_WEBHOOK_TOKEN'),

    // Id de campo en Gravity Forms => columna de `afiliaciones`.
    'campos' => [
        '1' => 'nombres',
        '22' => 'apellidos',
        '3' => 'cedula',
        '16' => 'email',
        '30' => 'pais',
        '28' => 'ciudad',
        '29' => 'direccion',
        '4' => 'telefono',
        '11' => 'empresa',
        '5' => 'cargo',
        '26' => 'observaciones',
        '23' => 'hoja_vida_url',
        '24' => 'foto_url',
    ],

    // Lead que se crea en el CRM de ACOFICUM (Krayin, POST /api/v1/leads) por
    // cada afiliado nuevo. URL base y token: SourceCredentials
    // (crm_acoficum.base_url y crm_acoficum.leads_token). Los ids son los que
    // usaba el flujo de Power Automate.
    'crm' => [
        'activo' => (bool) env('AFILIACIONES_CRM_ACTIVO', true),
        'titulo' => env('AFILIACIONES_CRM_TITULO', 'Nuevo Registrado'),
        'lead_source_id' => (int) env('AFILIACIONES_CRM_SOURCE_ID', 5),
        'lead_type_id' => (int) env('AFILIACIONES_CRM_TYPE_ID', 1),
        'lead_pipeline_stage_id' => (int) env('AFILIACIONES_CRM_STAGE_ID', 12),
        // Ids de usuario (en el CRM) de los vendedores que reciben los leads,
        // separados por coma. Se reparten por turnos: cada lead va al que
        // lleva menos. Vacío = el lead queda sin asignar.
        'vendedores' => array_values(array_map('intval', array_filter(array_map('trim', explode(',', (string) env('AFILIACIONES_CRM_VENDEDORES', '')))))),
    ],

    // Asociados = clientes del Portal de Pagos con al menos un pago aprobado de
    // la membresía. Es el único producto de tipo suscripción del portal
    // ("MEMBRESIA ASOCIADO ACOFICUM"); si se crea otro, filtrar también por nombre.
    'asociados' => [
        'product_type' => env('ASOCIADOS_PRODUCT_TYPE', 'subscription'),
        'moneda' => 'COP',
    ],

    // Casillas de aceptación: marcadas si el sub-campo trae cualquier valor.
    'casillas' => [
        '20.1' => 'autoriza_publicacion',
        '25.1' => 'acepta_politica_datos',
        '21.1' => 'acepta_condiciones',
    ],

];
