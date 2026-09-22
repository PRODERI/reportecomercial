<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Enmascara credenciales conocidas (token de Facebook Ads, token Sanctum de
 * la API de reportes de Krayin/CRM Acoficum) dentro de un mensaje de texto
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

    /** @return array<int, string|null> */
    private static function secrets(): array
    {
        return [
            config('services.facebook_ads.system_user_token'),
            config('services.crm_acoficum.token'),
        ];
    }
}
