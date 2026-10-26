<?php

/**
 * Embudo comercial del CRM de ACOFICUM (Krayin), usado por
 * `Ventas/Vendedores` y `App\Support\SellerPerformance`.
 *
 * Las columnas del embudo NO están escritas a mano: salen de las etapas que
 * traen los propios leads (`etapa_codigo` + `etapa`). Esta config solo define
 * el ORDEN en que se muestran las que ya conocemos y cuáles son de cierre;
 * una etapa nueva creada en Settings > Pipelines aparece sola al final.
 */
return [

    /** Orden de columnas por `stage_code`. Los códigos son estables aunque se renombre la etiqueta. */
    'orden' => [
        'bandeja-entrada',
        'en-gestion',
        'seguimiento-propuesta',
        'pendiente-pago',
        're-marketing',
        'afiliacion-gratuita',
        'won',
        'lost',
    ],

    /**
     * Etiquetas de respaldo para las etapas de `orden` que todavía no tienen
     * ningún lead (así Perdido se ve en el embudo aunque hoy esté en 0). Si
     * el CRM trae la etapa, se usa el nombre del CRM.
     */
    'etiquetas' => [
        'bandeja-entrada' => 'Bandeja de Entrada',
        'en-gestion' => 'En Gestión',
        'seguimiento-propuesta' => 'Seguimiento de Propuesta',
        'pendiente-pago' => 'Pendiente de Pago',
        're-marketing' => 'Re-Marketing',
        'afiliacion-gratuita' => 'Afiliación Gratuita',
        'won' => 'Cerrado Ganado',
        'lost' => 'Cerrado Perdido',
    ],

    /** Códigos reservados de Krayin: un lead en cualquiera de ellos ya no es "abierto". */
    'ganada' => 'won',
    'perdida' => 'lost',

    /** Etapa donde cae un lead sin gestionar (métrica "% sin gestionar"). */
    'sin_gestionar' => 'bandeja-entrada',

    /** Días sin cambio (`updated_at`) para considerar dormido un lead abierto. */
    'dias_dormido' => (int) env('EMBUDO_DIAS_DORMIDO', 15),

];
