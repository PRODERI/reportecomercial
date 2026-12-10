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
 * Carga el histórico del formulario de afiliación exportado de Gravity Forms
 * (CSV). Para repetir la carga se usa --reemplazar, que borra solo lo
 * importado y nunca lo recibido por webhook.
 *
 * Reconoce las columnas por su título. Además de los campos del formulario,
 * toma "Fecha de entrada" e "ID de entrada" si se incluyeron en el export:
 * sin fecha no se puede analizar cuándo llegó cada afiliado.
 */
class ImportarAfiliaciones extends Command
{
    protected $signature = 'afiliaciones:importar {archivo : Ruta del CSV exportado de Gravity Forms} {--reemplazar : Borra la importación anterior antes de cargar}';

    protected $description = 'Importa el histórico del formulario de afiliación desde el CSV de Gravity Forms';

    /** Gravity Forms exporta las fechas en la hora del sitio (Colombia). */
    private const ZONA_SITIO = 'America/Bogota';

    /** Título del CSV (sin tildes, minúsculas) => columna. */
    private const COLUMNAS = [
        'nombres' => 'nombres',
        'apellidos' => 'apellidos',
        'cedula de ciudadania' => 'cedula',
        'correo electronico' => 'email',
        'pais' => 'pais',
        'ciudad' => 'ciudad',
        'direccion' => 'direccion',
        'telefono' => 'telefono',
        'empresa' => 'empresa',
        'cargo' => 'cargo',
        'observaciones' => 'observaciones',
        'adjuntar hoja de vida' => 'hoja_vida_url',
        'foto formal con buena resolucion' => 'foto_url',
        'entry id' => 'gf_entry_id',
        'id de entrada' => 'gf_entry_id',
        'id de la entrada' => 'gf_entry_id',
        'entry date' => 'enviado_at',
        'date created' => 'enviado_at',
        'fecha de entrada' => 'enviado_at',
        'fecha de la entrada' => 'enviado_at',
        'fecha de creacion' => 'enviado_at',
        'source url' => 'source_url',
        'url de origen' => 'source_url',
    ];

    /** Casillas de aceptación: el título exportado empieza por su etiqueta. */
    private const CASILLAS = [
        'acepto la publicacion' => 'autoriza_publicacion',
        'he leido y acepto la politica' => 'acepta_politica_datos',
        'he leido y acepto las condiciones' => 'acepta_condiciones',
    ];

    public function handle(): int
    {
        $ruta = $this->argument('archivo');

        if (! is_readable($ruta)) {
            $this->error("No se puede leer el archivo: {$ruta}");

            return self::FAILURE;
        }

        $previas = Afiliacion::where('origen', 'importacion')->count();

        if ($previas > 0 && ! $this->option('reemplazar')) {
            $this->error("Ya hay {$previas} afiliaciones importadas. Usa --reemplazar para volver a cargar.");

            return self::FAILURE;
        }

        $manejador = fopen($ruta, 'r');

        // El BOM de UTF-8 va pegado a la comilla del primer título: si no se
        // salta antes de fgetcsv, ese título se lee con las comillas incluidas.
        if (fread($manejador, 3) !== "\xEF\xBB\xBF") {
            rewind($manejador);
        }

        $mapa = $this->mapear(fgetcsv($manejador, escape: '') ?: []);

        if (! in_array('cedula', $mapa, true) && ! in_array('email', $mapa, true)) {
            fclose($manejador);
            $this->error('El CSV no tiene columnas de cédula ni de correo.');

            return self::FAILURE;
        }

        $deWebhook = Afiliacion::whereNotNull('gf_entry_id')->where('origen', 'webhook')->pluck('gf_entry_id')->flip();
        $filas = [];
        $omitidas = 0;
        $repetidas = 0;
        $sinFecha = 0;
        $plantilla = array_fill_keys(array_unique(array_merge(array_values(self::COLUMNAS), array_values(self::CASILLAS))), null);

        while (($registro = fgetcsv($manejador, escape: '')) !== false) {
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

            $fila['gf_entry_id'] = is_numeric($fila['gf_entry_id']) ? (int) $fila['gf_entry_id'] : null;

            if ($fila['gf_entry_id'] !== null && isset($deWebhook[$fila['gf_entry_id']])) {
                $repetidas++;

                continue;
            }

            foreach (self::CASILLAS as $columna) {
                $fila[$columna] = $fila[$columna] !== null;
            }

            $fila['enviado_at'] = $this->fecha($fila['enviado_at']);
            $sinFecha += $fila['enviado_at'] === null ? 1 : 0;
            $filas[] = $fila;
        }

        fclose($manejador);

        // Del más antiguo al más reciente: así cada persona queda con su primer
        // envío como fecha de llegada y con los datos de su último envío.
        usort($filas, fn (array $a, array $b) => [$a['enviado_at'] === null, $a['enviado_at']] <=> [$b['enviado_at'] === null, $b['enviado_at']]);

        $nuevas = 0;

        DB::transaction(function () use ($filas, &$nuevas) {
            Afiliacion::where('origen', 'importacion')->delete();

            foreach ($filas as $fila) {
                [, $esNueva] = RegistroAfiliacion::registrar($fila, 'importacion');
                $nuevas += $esNueva ? 1 : 0;
            }
        });

        $this->info(count($filas)." envíos leídos: {$nuevas} afiliados, ".(count($filas) - $nuevas).' envíos repetidos fusionados con su persona.');

        if ($omitidas) {
            $this->line("{$omitidas} filas sin una cédula ni un correo válidos omitidas.");
        }

        if ($repetidas) {
            $this->line("{$repetidas} filas ya habían llegado por webhook y se dejaron como estaban.");
        }

        if ($sinFecha) {
            $this->warn("{$sinFecha} filas sin fecha de envío: no aparecerán en los análisis por mes, día u hora. Exporta incluyendo la columna \"Fecha de entrada\".");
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

                continue;
            }

            foreach (self::CASILLAS as $prefijo => $columna) {
                if (str_starts_with($clave, $prefijo)) {
                    $mapa[$indice] = $columna;
                }
            }
        }

        return $mapa;
    }

    /** Fecha del export (hora de Colombia) a UTC, que es como guarda la app. */
    private function fecha(?string $valor): ?Carbon
    {
        if ($valor === null) {
            return null;
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'Y-m-d', 'm/d/Y h:i a', 'm/d/Y'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat('!'.$formato, $valor, self::ZONA_SITIO);
            } catch (\Throwable) {
                continue;
            }

            if ($fecha && $fecha->format($formato) === $valor) {
                return $fecha->utc();
            }
        }

        try {
            return Carbon::parse($valor, self::ZONA_SITIO)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
