<?php

use App\Jobs\CrearLeadAfiliacionJob;
use App\Models\Afiliacion;
use App\Support\IdentityHash;
use App\Support\RegistroAfiliacion;
use Illuminate\Support\Facades\Queue;

/** CSV como el export de la lista de SharePoint (BOM, títulos entre comillas); datos ficticios. */
function csvSharepoint(array $filas): string
{
    $titulos = ['Nombres', 'Apellidos', 'Correo electrónico', 'Cédula de ciudadanía', 'Edad', 'Dirección de residencia', 'Celular', 'Profesión', 'Empresa', 'Cargo', 'Estado de afiliación', 'Como te enteraste', 'País', 'llamada', 'Interes', 'Observacion', 'ID', 'Creado'];
    $ruta = tempnam(sys_get_temp_dir(), 'shp');
    $linea = fn (array $valores) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $valores))."\n";
    $contenido = "\u{FEFF}".$linea($titulos);

    foreach ($filas as $fila) {
        $contenido .= $linea($fila);
    }

    file_put_contents($ruta, $contenido);

    return $ruta;
}

function filaSharepoint(string $cedula, string $correo, string $creado, string $cargo = 'Oficial'): array
{
    return ['Ana', 'Pérez', $correo, $cedula, '30', 'Calle 1', '3000000000', 'Abogada', 'Empresa', $cargo, 'Aprobado', 'Redes', 'COLOMBIA', 'Realizada', 'Si', 'Nota', '2', $creado];
}

function afiliacionExistente(string $cedula, string $correo): Afiliacion
{
    return RegistroAfiliacion::registrar([
        'nombres' => 'Original',
        'cedula' => $cedula,
        'email' => $correo,
        'document_hash' => IdentityHash::document($cedula),
        'email_hash' => IdentityHash::email($correo),
        'enviado_at' => now(),
    ], 'importacion')[0];
}

it('carga las columnas que existen en la tabla, con la fecha de "Creado" en hora de Colombia', function () {
    Queue::fake();

    $csv = csvSharepoint([filaSharepoint('1020304050', 'ANA@ejemplo.test', '31/05/2022 8:14')]);

    $this->artisan('afiliaciones:importar-sharepoint', ['archivo' => $csv])
        ->expectsOutputToContain('1 filas leídas: 1 afiliados nuevos, 0 ya estaban registrados')
        ->assertSuccessful();

    expect(Afiliacion::sole())
        ->origen->toBe('sharepoint')
        ->nombres->toBe('Ana')
        ->email->toBe('ana@ejemplo.test')
        ->direccion->toBe('Calle 1')
        ->telefono->toBe('3000000000')
        ->pais->toBe('COLOMBIA')
        ->observaciones->toBe('Nota')
        ->gf_entry_id->toBeNull()
        ->and(Afiliacion::sole()->enviado_at->utc()->toDateTimeString())->toBe('2022-05-31 13:14:00');

    Queue::assertNotPushed(CrearLeadAfiliacionJob::class);
});

it('no toca a quien ya existe por cédula o por correo', function () {
    afiliacionExistente('1111111111', 'uno@ejemplo.test');
    afiliacionExistente('2222222222', 'dos@ejemplo.test');

    $csv = csvSharepoint([
        filaSharepoint('1111111111', 'otro@ejemplo.test', '01/01/2023 10:00'),
        filaSharepoint('9999999999', 'DOS@ejemplo.test', '01/01/2023 10:00'),
        filaSharepoint('3333333333', 'tres@ejemplo.test', '01/01/2023 10:00'),
    ]);

    $this->artisan('afiliaciones:importar-sharepoint', ['archivo' => $csv])
        ->expectsOutputToContain('3 filas leídas: 1 afiliados nuevos, 2 ya estaban registrados')
        ->assertSuccessful();

    expect(Afiliacion::count())->toBe(3)
        ->and(Afiliacion::where('origen', 'importacion')->pluck('nombres')->all())->toBe(['Original', 'Original'])
        ->and(Afiliacion::where('origen', 'importacion')->sum('envios'))->toEqual(2)
        ->and(Afiliacion::where('origen', 'sharepoint')->sole()->cedula)->toBe('3333333333');
});

it('fusiona las filas repetidas de la lista y se puede repetir sin duplicar', function () {
    $csv = csvSharepoint([
        filaSharepoint('1020304050', 'ana@ejemplo.test', '10/06/2024 9:00', 'Gerente'),
        filaSharepoint('1020304050', 'ana@ejemplo.test', '05/01/2023 9:00', 'Analista'),
    ]);

    $this->artisan('afiliaciones:importar-sharepoint', ['archivo' => $csv])
        ->expectsOutputToContain('1 filas repetidas en la lista fusionadas')
        ->assertSuccessful();

    $this->artisan('afiliaciones:importar-sharepoint', ['archivo' => $csv])
        ->expectsOutputToContain('0 afiliados nuevos, 2 ya estaban registrados')
        ->assertSuccessful();

    expect(Afiliacion::sole())
        ->envios->toBe(2)
        ->cargo->toBe('Gerente')
        ->and(Afiliacion::sole()->enviado_at->toDateString())->toBe('2023-01-05');
});

it('en modo simulación no guarda nada', function () {
    $csv = csvSharepoint([filaSharepoint('1020304050', 'ana@ejemplo.test', '31/05/2022 8:14')]);

    $this->artisan('afiliaciones:importar-sharepoint', ['archivo' => $csv, '--simular' => true])
        ->expectsOutputToContain('Simulación, no se guardó nada. 1 filas leídas: 1 afiliados nuevos')
        ->assertSuccessful();

    expect(Afiliacion::count())->toBe(0);
});
