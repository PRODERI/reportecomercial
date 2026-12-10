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
