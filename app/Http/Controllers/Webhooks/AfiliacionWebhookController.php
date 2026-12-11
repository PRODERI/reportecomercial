<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\CrearLeadAfiliacionJob;
use App\Support\GravityFormsAfiliacion;
use App\Support\RegistroAfiliacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Recibe cada envío del formulario de afiliación de acoficum.org desde el
 * add-on Webhooks de Gravity Forms. Reemplaza el flujo de Power Automate:
 * guarda el envío y, si la persona es nueva, crea su lead en el CRM. Los
 * correos (bienvenida y aviso interno) los envía Gravity Forms.
 */
class AfiliacionWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $esperado = (string) config('afiliaciones.webhook_token');
        // Cabecera propia o, si el plugin solo ofrece las estándar, Authorization: Bearer.
        $recibido = (string) ($request->header('X-Webhook-Token') ?: $request->bearerToken());

        if ($esperado === '' || ! hash_equals($esperado, $recibido)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $payload = $request->all();
        $atributos = GravityFormsAfiliacion::atributos($payload);

        if ($atributos['gf_form_id'] !== config('afiliaciones.form_id')) {
            return response()->json(['message' => 'Formulario no reconocido.'], 422);
        }

        if ($atributos['document_hash'] === null && $atributos['email_hash'] === null) {
            return response()->json(['message' => 'La entrada no trae una cédula ni un correo válidos.'], 422);
        }

        [$afiliacion, $nueva] = RegistroAfiliacion::registrar($atributos, 'webhook', $payload);

        Log::info('Afiliación recibida por webhook', [
            'id' => $afiliacion->id,
            'gf_entry_id' => $atributos['gf_entry_id'],
            'nueva' => $nueva,
            'envios' => $afiliacion->envios,
        ]);

        if ($nueva) {
            CrearLeadAfiliacionJob::dispatch($afiliacion->id);
        }

        return response()->json(['id' => $afiliacion->id, 'nueva' => $nueva], $nueva ? 201 : 200);
    }
}
