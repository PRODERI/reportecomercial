<?php

namespace App\Support;

use App\Models\Afiliacion;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Guarda un envío del formulario de afiliación sin duplicar personas.
 *
 * La persona se reconoce por la huella de su cédula o de su correo. Si ya
 * existe, el envío se fusiona: se suma a `envios`, `enviado_at` conserva el
 * primer envío (cuándo llegó) y los datos de contacto quedan los del envío
 * más reciente. Un reintento del webhook (mismo `gf_entry_id`) solo
 * actualiza, no cuenta como envío nuevo.
 *
 * Lo usan el webhook y la importación del histórico.
 */
class RegistroAfiliacion
{
    /** Columnas que se toman del envío más reciente si traen valor. */
    private const DATOS = [
        'nombres', 'apellidos', 'cedula', 'email', 'pais', 'ciudad', 'direccion', 'telefono',
        'empresa', 'cargo', 'observaciones', 'hoja_vida_url', 'foto_url',
        'autoriza_publicacion', 'acepta_politica_datos', 'acepta_condiciones', 'source_url', 'gf_form_id',
    ];

    /**
     * @param  array<string, mixed>  $atributos  columnas ya normalizadas (con hashes)
     * @return array{0: Afiliacion, 1: bool} la afiliación y si es una persona nueva
     */
    public static function registrar(array $atributos, string $origen, ?array $payload = null): array
    {
        $clave = $atributos['document_hash'] ?? $atributos['email_hash'] ?? null;

        if ($clave === null) {
            throw new \InvalidArgumentException('La afiliación no trae cédula ni correo.');
        }

        try {
            return DB::transaction(fn () => self::guardar($clave, $atributos, $origen, $payload));
        } catch (UniqueConstraintViolationException) {
            // Dos envíos de la misma persona al mismo tiempo: el segundo se fusiona con el primero.
            return DB::transaction(fn () => self::guardar($clave, $atributos, $origen, $payload));
        }
    }

    private static function guardar(string $clave, array $atributos, string $origen, ?array $payload): array
    {
        $existente = Afiliacion::query()
            ->where('persona_key', $clave)
            ->when($atributos['document_hash'] ?? null, fn ($q, $h) => $q->orWhere('document_hash', $h))
            ->when($atributos['email_hash'] ?? null, fn ($q, $h) => $q->orWhere('email_hash', $h))
            ->orderByRaw('persona_key = ? desc', [$clave])
            ->lockForUpdate()
            ->first();

        $fecha = $atributos['enviado_at'] ?? null;

        if (! $existente) {
            $nueva = Afiliacion::create(array_merge($atributos, [
                'persona_key' => $clave,
                'origen' => $origen,
                'enviado_at' => $fecha,
                'ultimo_envio_at' => $fecha,
                'envios' => 1,
                'payload' => $payload,
            ]));

            return [$nueva, true];
        }

        $reintento = isset($atributos['gf_entry_id']) && $atributos['gf_entry_id'] === $existente->gf_entry_id;
        $esMasReciente = $fecha === null || $existente->ultimo_envio_at === null || $fecha >= $existente->ultimo_envio_at;

        if ($esMasReciente) {
            foreach (self::DATOS as $columna) {
                if (array_key_exists($columna, $atributos) && $atributos[$columna] !== null) {
                    $existente->{$columna} = $atributos[$columna];
                }
            }

            $existente->gf_entry_id = $atributos['gf_entry_id'] ?? $existente->gf_entry_id;
            $existente->ultimo_envio_at = $fecha ?? $existente->ultimo_envio_at;
            $existente->payload = $payload ?? $existente->payload;
        }

        $existente->document_hash ??= $atributos['document_hash'] ?? null;
        $existente->email_hash ??= $atributos['email_hash'] ?? null;
        $existente->enviado_at = self::menor($existente->enviado_at, $fecha);

        if (! $reintento) {
            $existente->envios++;
        }

        $existente->save();

        return [$existente, false];
    }

    private static function menor(?CarbonInterface $a, ?CarbonInterface $b): ?CarbonInterface
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return $a <= $b ? $a : $b;
    }
}
