<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Convierte el cuerpo del webhook de Gravity Forms (formato "Todos los campos":
 * claves = id de campo, más metadatos de la entrada) en columnas de `afiliaciones`.
 *
 * Acepta JSON y form-urlencoded: en este último PHP convierte "20.1" en "20_1".
 */
class GravityFormsAfiliacion
{
    public static function atributos(array $payload): array
    {
        $fila = [];

        foreach (config('afiliaciones.campos') as $id => $columna) {
            $fila[$columna] = self::texto(self::valor($payload, $id));
        }

        foreach (config('afiliaciones.casillas') as $id => $columna) {
            $fila[$columna] = self::texto(self::valor($payload, $id)) !== null;
        }

        if ($fila['email'] !== null) {
            $fila['email'] = mb_strtolower($fila['email']);
        }

        $fila['document_hash'] = IdentityHash::document($fila['cedula']);
        $fila['email_hash'] = IdentityHash::email($fila['email']);

        $fila['gf_entry_id'] = is_numeric($payload['id'] ?? null) ? (int) $payload['id'] : null;
        $fila['gf_form_id'] = is_numeric($payload['form_id'] ?? null) ? (int) $payload['form_id'] : null;
        $fila['source_url'] = self::texto($payload['source_url'] ?? null);
        $fila['enviado_at'] = self::fecha($payload['date_created'] ?? null);

        return $fila;
    }

    private static function valor(array $payload, string $id): mixed
    {
        return $payload[$id] ?? $payload[str_replace('.', '_', $id)] ?? null;
    }

    private static function texto(mixed $valor): ?string
    {
        if (is_array($valor)) {
            $valor = implode(', ', array_filter($valor, 'is_scalar'));
        }

        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }

    /** Gravity Forms envía `date_created` en UTC ("2026-12-10 15:04:05"). */
    private static function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::parse($valor, 'UTC')->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }
}
