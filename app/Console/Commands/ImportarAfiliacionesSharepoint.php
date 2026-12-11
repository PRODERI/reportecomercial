<?php

namespace App\Console\Commands;

use App\Models\Afiliacion;
use App\Support\IdentityHash;
use App\Support\RegistroAfiliacion;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga el registro de afiliaciones que se llevaba en una lista de SharePoint
 * antes del formulario de la web (2022 a marzo de 2025).
 *
 * Solo agrega personas que todavía no existen: si la cédula o el correo ya
 * están en `afiliaciones`, la fila se ignora y la persona queda como estaba.
 * Por eso se puede repetir sin duplicar. No crea leads en el CRM, porque son
 * afiliaciones antiguas. Las columnas de la lista sin equivalente en la tabla
 * (edad, profesión, estado, etc.) no se cargan.
 */
class ImportarAfiliacionesSharepoint extends Command
{
    protected $signature = 'afiliaciones:importar-sharepoint {archivo : Ruta del CSV exportado de la lista de SharePoint} {--simular : Solo cuenta, sin guardar nada}';

    protected $description = 'Agrega las afiliaciones antiguas de la lista de SharePoint que no estén ya registradas';

    private const ORIGEN = 'sharepoint';

    /** SharePoint exporta "Creado" en la hora regional del sitio (Colombia). */
    private const ZONA_SITIO = 'America/Bogota';

    /** Título del CSV (sin tildes, minúsculas) => columna. */
    private const COLUMNAS = [
        'nombres' => 'nombres',
        'apellidos' => 'apellidos',
        'cedula de ciudadania' => 'cedula',
        'correo electronico' => 'email',
        'pais' => 'pais',
        'direccion de residencia' => 'direccion',
        'celular' => 'telefono',
        'empresa' => 'empresa',
        'cargo' => 'cargo',
        'observacion' => 'observaciones',
        'creado' => 'enviado_at',
    ];

    public function handle(): int
    {
        $ruta = $this->argument('archivo');

        if (! is_readable($ruta)) {
            $this->error("No se puede leer el archivo: {$ruta}");

            return self::FAILURE;
        }

        $manejador = fopen($ruta, 'r');

        if (fread($manejador, 3) !== "\xEF\xBB\xBF") {
            rewind($manejador);
        }

        $mapa = $this->mapear(fgetcsv($manejador, escape: '') ?: []);

        if (! in_array('cedula', $mapa, true) && ! in_array('email', $mapa, true)) {
            fclose($manejador);
            $this->error('El CSV no tiene columnas de cédula ni de correo.');

            return self::FAILURE;
        }

        $documentos = Afiliacion::whereNotNull('document_hash')->pluck('document_hash')->flip();
        $correos = Afiliacion::whereNotNull('email_hash')->pluck('email_hash')->flip();
        $plantilla = array_fill_keys(array_values(self::COLUMNAS), null);
        $filas = [];
        $leidas = 0;
        $omitidas = 0;
        $existentes = 0;
        $sinFecha = 0;

        while (($registro = fgetcsv($manejador, escape: '')) !== false) {
            if (count(array_filter($registro, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $leidas++;
            $fila = $plantilla;

            foreach ($mapa as $indice => $columna) {
                $valor = trim((string) ($registro[$indice] ?? ''));
                $fila[$columna] = $valor === '' ? null : $valor;
            }

            $fila['email'] = $fila['email'] !== null ? mb_strtolower($fila['email']) : null;
            $fila['document_hash'] = IdentityHash::document($fila['cedula']);
            $fila['email_hash'] = IdentityHash::email($fila['email']);

            if ($fila['document_hash'] === null && $fila['email_hash'] === null) {
                $omitidas++;

                continue;
            }

            if (isset($documentos[$fila['document_hash'] ?? '']) || isset($correos[$fila['email_hash'] ?? ''])) {
                $existentes++;

                continue;
            }

            $fila['enviado_at'] = $this->fecha($fila['enviado_at']);
            $sinFecha += $fila['enviado_at'] === null ? 1 : 0;
            $filas[] = $fila;
        }

        fclose($manejador);

        // Del más antiguo al más reciente: si la persona aparece varias veces
        // en la lista, queda con su primera fecha y los datos de la última.
        usort($filas, fn (array $a, array $b) => [$a['enviado_at'] === null, $a['enviado_at']] <=> [$b['enviado_at'] === null, $b['enviado_at']]);

        $nuevas = 0;

        // La simulación hace la carga completa y la deshace: así cuenta igual
        // que la real, incluidas las personas que se repiten con otra cédula.
        DB::beginTransaction();

        try {
            foreach ($filas as $fila) {
                [, $esNueva] = RegistroAfiliacion::registrar($fila, self::ORIGEN);
                $nuevas += $esNueva ? 1 : 0;
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->option('simular') ? DB::rollBack() : DB::commit();

        $prefijo = $this->option('simular') ? 'Simulación, no se guardó nada. ' : '';
        $this->info("{$prefijo}{$leidas} filas leídas: {$nuevas} afiliados nuevos, {$existentes} ya estaban registrados y se dejaron como estaban.");

        if (count($filas) > $nuevas) {
            $this->line((count($filas) - $nuevas).' filas repetidas en la lista fusionadas con su persona.');
        }

        if ($omitidas) {
            $this->line("{$omitidas} filas sin una cédula ni un correo válidos omitidas.");
        }

        if ($sinFecha) {
            $this->warn("{$sinFecha} filas sin fecha válida en \"Creado\": no aparecerán en los análisis por mes, día u hora.");
        }

        return self::SUCCESS;
    }

    /** @return array<int, string> índice de columna del CSV => columna de la tabla */
    private function mapear(array $encabezado): array
    {
        $mapa = [];

        foreach ($encabezado as $indice => $titulo) {
            $clave = Str::of((string) $titulo)->replace(["\u{FEFF}", '"'], '')->ascii()->lower()->squish()->toString();

            if (isset(self::COLUMNAS[$clave])) {
                $mapa[$indice] = self::COLUMNAS[$clave];
            }
        }

        return $mapa;
    }

    /** "31/05/2022 8:14" (hora de Colombia) a UTC, que es como guarda la app. */
    private function fecha(?string $valor): ?Carbon
    {
        if ($valor === null) {
            return null;
        }

        foreach (['d/m/Y G:i', 'd/m/Y H:i', 'd/m/Y G:i:s', 'd/m/Y H:i:s', 'd/m/Y'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat('!'.$formato, $valor, self::ZONA_SITIO);
            } catch (\Throwable) {
                continue;
            }

            if ($fecha && $fecha->format($formato) === $valor) {
                return $fecha->utc();
            }
        }

        return null;
    }
}
