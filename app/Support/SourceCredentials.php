<?php

namespace App\Support;

use App\Models\SourceCredential;
use Throwable;

/**
 * Resuelve las credenciales de las fuentes de datos: primero lo guardado
 * desde la UI (/configuracion/credenciales, tabla `source_credentials`) y,
 * si ahí no hay nada, lo que traiga `.env` vía config/services.php.
 *
 * Los Services NUNCA deben leer `config('services.<fuente>.<campo>')`
 * directamente: si lo hacen, un token cambiado desde la UI no les llega.
 *
 * DELIBERADAMENTE SIN CACHÉ. Cada lectura va a la base de datos (son 8
 * filas como máximo, una consulta trivial). Cachearlas —en `Cache` o en una
 * propiedad estática— reintroduciría exactamente el problema que motivó
 * esta pantalla: un worker de cola de larga vida se queda con el valor
 * viejo en memoria y sigue fallando después de cambiar el token, sin
 * ninguna señal visible. El costo de las consultas es despreciable frente a
 * las llamadas HTTP a las APIs externas que vienen justo después.
 */
class SourceCredentials
{
    /**
     * Campos editables desde la UI, agrupados por fuente. La clave de cada
     * campo es la misma que en config/services.php, de modo que la clave
     * completa (`facebook_ads.system_user_token`) sirve tanto para la fila
     * de `source_credentials` como para el fallback a `.env`.
     *
     * `type`:
     *  - `text`   — valor visible en la UI (ids, URLs, moneda).
     *  - `secret` — nunca se muestra completo, solo enmascarado.
     *  - `file`   — no se teclea: se sube un archivo y se guarda su ruta.
     *
     * @var array<string, array<string, array{label: string, type: string, hint: string}>>
     */
    public const FIELDS = [
        'crm_acoficum' => [
            'base_url' => [
                'label' => 'URL base del CRM',
                'type' => 'text',
                'hint' => 'Ej. https://crm.acoficum.org — sin barra final ni /api.',
            ],
            'token' => [
                'label' => 'Token de API (Sanctum)',
                'type' => 'secret',
                'hint' => 'Se emite en la instalación de Krayin con `php artisan crm:api-token <email>`. Debe tener la habilidad reports:read.',
            ],
            'leads_token' => [
                'label' => 'Token para crear leads (API v1)',
                'type' => 'secret',
                'hint' => 'Token Bearer de la API de Krayin (/api/v1/leads) con el que se crea un lead por cada afiliado nuevo del formulario de acoficum.org.',
            ],
            'currency' => [
                'label' => 'Moneda',
                'type' => 'text',
                'hint' => 'Código ISO de 3 letras con el que se reportan los valores, ej. COP.',
            ],
        ],
        'pagos_acoficum' => [
            'base_url' => [
                'label' => 'URL base del Portal de Pagos',
                'type' => 'text',
                'hint' => 'Ej. https://pagos.acoficum.org — sin barra final ni /api/v1/analytics.',
            ],
            'token' => [
                'label' => 'Token de API (Sanctum)',
                'type' => 'secret',
                'hint' => 'Token Bearer con la habilidad analytics:read.',
            ],
        ],
        'crm_proderi' => [
            'base_url' => [
                'label' => 'URL base del CRM',
                'type' => 'text',
                'hint' => 'Ej. https://crm.proderi.com — sin barra final ni /api.',
            ],
            'token' => [
                'label' => 'Token de API (Sanctum)',
                'type' => 'secret',
                'hint' => 'Se emite en la instalación de Krayin con `php artisan crm:api-token <email>`. Debe tener la habilidad reports:read.',
            ],
            'currency' => [
                'label' => 'Moneda',
                'type' => 'text',
                'hint' => 'Código ISO de 3 letras con el que se reportan los valores, ej. COP.',
            ],
        ],
        'facebook_ads' => [
            'system_user_token' => [
                'label' => 'System User token',
                'type' => 'secret',
                'hint' => 'Token de System User (no de usuario personal, que caduca a los 60 días). Cubre pauta y página orgánica.',
            ],
            'ad_account_id' => [
                'label' => 'Ad Account ID',
                'type' => 'text',
                'hint' => 'Con el prefijo act_, ej. act_123456789.',
            ],
            'page_id' => [
                'label' => 'Page ID',
                'type' => 'text',
                'hint' => 'Id numérico de la página de Facebook, para las métricas orgánicas.',
            ],
        ],
        'ga4' => [
            'property_id' => [
                'label' => 'Property ID',
                'type' => 'text',
                'hint' => 'Id numérico de la propiedad GA4 (Admin → Property Settings).',
            ],
            'service_account_path' => [
                'label' => 'Service account (JSON)',
                'type' => 'file',
                'hint' => 'Archivo JSON de la cuenta de servicio con acceso de lectura a la propiedad. Se guarda cifrado en disco privado, fuera de public/.',
            ],
        ],
        'mailjet' => [
            'api_key' => [
                'label' => 'API Key (pública)',
                'type' => 'text',
                'hint' => 'Mailjet → Configuración de la cuenta → Gestión de claves API. Debe ser la de la cuenta donde están las campañas (Cuenta principal), no la de una subcuenta.',
            ],
            'secret_key' => [
                'label' => 'Secret Key',
                'type' => 'secret',
                'hint' => 'La clave secreta que va en pareja con la API Key anterior.',
            ],
        ],
        'facebook_proderi' => [
            'system_user_token' => [
                'label' => 'System User token',
                'type' => 'secret',
                'hint' => 'Token de System User (no de usuario personal, que caduca a los 60 días). Cubre pauta y página orgánica.',
            ],
            'ad_account_id' => [
                'label' => 'Ad Account ID',
                'type' => 'text',
                'hint' => 'Con el prefijo act_, ej. act_123456789.',
            ],
            'page_id' => [
                'label' => 'Page ID',
                'type' => 'text',
                'hint' => 'Id numérico de la página de Facebook, para las métricas orgánicas.',
            ],
        ],
        'ga4_proderi' => [
            'property_id' => [
                'label' => 'Property ID',
                'type' => 'text',
                'hint' => 'Id numérico de la propiedad GA4 (Admin → Property Settings).',
            ],
            'service_account_path' => [
                'label' => 'Service account (JSON)',
                'type' => 'file',
                'hint' => 'Archivo JSON de la cuenta de servicio con acceso de lectura a la propiedad. Se guarda cifrado en disco privado, fuera de public/.',
            ],
        ],
    ];

    /** Nombre legible de cada fuente para los encabezados de la pantalla. */
    public const LABELS = [
        'crm_acoficum' => 'CRM Acoficum (Krayin)',
        'pagos_acoficum' => 'Portal de Pagos Acoficum',
        'crm_proderi' => 'CRM Proderi (Krayin)',
        'facebook_ads' => 'Facebook (pauta + página)',
        'ga4' => 'Google Analytics 4',
        'mailjet' => 'Mailjet (campañas de correo)',
        'facebook_proderi' => 'Facebook Proderi (pauta + página)',
        'ga4_proderi' => 'Google Analytics 4 Proderi',
    ];

    /**
     * Agrupación de las fuentes por empresa: es lo que pinta las pestañas
     * de /configuracion/credenciales, para saber de un vistazo a quién
     * pertenece cada credencial.
     *
     * @var array<string, array{label: string, sources: array<int, string>}>
     */
    public const EMPRESAS = [
        'acoficum' => ['label' => 'Acoficum', 'sources' => ['crm_acoficum', 'pagos_acoficum', 'facebook_ads', 'ga4', 'mailjet']],
        'proderi' => ['label' => 'Proderi', 'sources' => ['crm_proderi', 'facebook_proderi', 'ga4_proderi']],
    ];

    /**
     * Valor efectivo de una credencial: lo guardado desde la UI si existe,
     * si no lo de `.env`.
     */
    public static function get(string $key): ?string
    {
        $stored = self::stored($key);

        return filled($stored) ? $stored : self::fromEnv($key);
    }

    /**
     * Valor guardado desde la UI, o null si esa credencial todavía se está
     * heredando de `.env`. Se usa en la pantalla para distinguir el origen
     * de cada campo.
     */
    public static function stored(string $key): ?string
    {
        try {
            return SourceCredential::query()->where('key', $key)->first()?->value;
        } catch (Throwable) {
            // En un despliegue limpio la tabla puede no existir todavía
            // (`migrate` aún no corrió) y la app tiene que seguir
            // arrancando con lo que haya en .env.
            return null;
        }
    }

    /** Valor de `.env` vía config/services.php, sin mirar la base de datos. */
    public static function fromEnv(string $key): ?string
    {
        $value = config("services.{$key}");

        return $value === null ? null : (string) $value;
    }

    public static function set(string $key, string $value, ?int $userId = null): void
    {
        SourceCredential::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $userId],
        );
    }

    /**
     * Borra los valores guardados de una fuente para que vuelva a regir lo
     * que diga `.env` — la salida de emergencia si alguien pega un token
     * equivocado y deja la fuente sin poder actualizarse.
     */
    public static function forgetSource(string $source): void
    {
        $keys = collect(self::FIELDS[$source] ?? [])
            ->keys()
            ->map(fn (string $field) => "{$source}.{$field}")
            ->all();

        SourceCredential::query()->whereIn('key', $keys)->delete();
    }
}
