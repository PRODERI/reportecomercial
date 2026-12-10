<?php

use App\Http\Controllers\Webhooks\AfiliacionWebhookController;
use Illuminate\Support\Facades\Route;

// Webhook del formulario de afiliación de acoficum.org (Gravity Forms).
// Se autentica con la cabecera X-Webhook-Token, no con sesión.
Route::post('webhooks/afiliaciones', AfiliacionWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.afiliaciones');
