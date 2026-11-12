<?php

namespace App\Support;

/**
 * Huellas irreversibles de correo, teléfono y documento para cruzar el Portal
 * de Pagos con el CRM sin guardar datos personales en claro: ni en las tablas
 * `pagos_*` ni en `data_snapshots`. Es un HMAC-SHA256 con la clave de la app,
 * así que no se puede revertir con un diccionario de correos.
 *
 * Los valores se normalizan antes (minúsculas, solo dígitos, etc.) para que el
 * mismo contacto produzca la misma huella en ambos sistemas.
 *
 * Si se rota APP_KEY las huellas dejan de coincidir: hay que recalcularlas con
 * `php artisan pagos:sync --full` y un refresh del CRM.
 */
class IdentityHash
{
    public static function email(?string $valor): ?string
    {
        $v = mb_strtolower(trim((string) $valor));

        return str_contains($v, '@') ? self::hash('e:'.$v) : null;
    }

    /** Compara por los últimos 10 dígitos, para ignorar indicativos de país y formato. */
    public static function phone(?string $valor): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $valor);

        return strlen($d) >= 7 ? self::hash('p:'.substr($d, -10)) : null;
    }

    public static function document(?string $valor): ?string
    {
        $d = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $valor));

        return strlen($d) >= 5 ? self::hash('d:'.$d) : null;
    }

    private static function hash(string $valor): string
    {
        return hash_hmac('sha256', $valor, (string) config('app.key'));
    }
}
