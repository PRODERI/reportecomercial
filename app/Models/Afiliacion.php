<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Persona que llenó el formulario de afiliación de acoficum.org (Gravity
 * Forms), recibida por webhook o importada del histórico. Una fila por persona:
 * se guarda con App\Support\RegistroAfiliacion, nunca con create() directo.
 */
class Afiliacion extends Model
{
    protected $table = 'afiliaciones';

    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected $casts = [
        'autoriza_publicacion' => 'boolean',
        'acepta_politica_datos' => 'boolean',
        'acepta_condiciones' => 'boolean',
        'enviado_at' => 'datetime',
        'ultimo_envio_at' => 'datetime',
        'envios' => 'integer',
        'crm_lead_at' => 'datetime',
        'crm_user_id' => 'integer',
        'payload' => 'array',
    ];
}
