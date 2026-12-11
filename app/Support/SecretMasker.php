<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Enmascara credenciales conocidas (token de Facebook Ads, token Sanctum de
 * la API de reportes de Krayin/CRM Acoficum, Secret Key de Mailjet) dentro de un mensaje de texto
 * libre antes de que se loguee o se muestre en la UI. Necesario porque las
 * excepciones HTTP de Laravel (ej. errores de conexión) suelen incluir la
 * URL completa de la petición junto con sus cabeceras o parámetros.
 *
 * Nunca loguear/mostrar `$e->getMessage()` de una llamada a estas fuentes
 * sin pasarlo antes por `SecretMasker::mask()` (regla de Fase 4, sección
 * `laravel-security-owasp`: nunca loguear tokens completos).
 */
class SecretMasker
{
    public static function mask(string $message): string
    {
        foreach (self::secrets() as $secret) {
            if ($secret === '' || $secret === null) {
                continue;
            }

            $message = str_replace($secret, Str::mask($secret, '*', 4), $message);
        }

        return $message;
    }

    /**
     * Se resuelven vía `SourceCredentials` y no con `config()` directo: si el
     * token vigente se cambió desde /configuracion/credenciales, es ESE el
     * que puede aparecer en un mensaje de error, no el de `.env`.
     *
     * @return array<int, string|null>
     */
    private static function secrets(): array
    {
        return [
            SourceCredentials::get('facebook_ads.system_user_token'),
            SourceCredentials::get('crm_acoficum.token'),
            SourceCredentials::get('crm_acoficum.leads_token'),
            SourceCredentials::get('crm_proderi.token'),
            SourceCredentials::get('pagos_acoficum.token'),
            SourceCredentials::get('facebook_proderi.system_user_token'),
            SourceCredentials::get('mailjet.secret_key'),
        ];
    }
}
