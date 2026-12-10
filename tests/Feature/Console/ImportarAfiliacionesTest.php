<?php

use App\Models\Afiliacion;
use App\Support\IdentityHash;

/** CSV con BOM y comillas en los títulos, igual que el export de Gravity Forms; datos ficticios. */
function csvAfiliaciones(array $filas, array $titulos = ['Nombres', 'Apellidos', 'Cedula de ciudadanía', 'Correo electrónico', 'Pais', 'Ciudad', 'Dirección', 'Teléfono', 'Empresa', 'Cargo', 'Entry Date']): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'afil');
    $linea = fn (array $valores) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $valores))."\n";
    $contenido = "\u{FEFF}".$linea($titulos);

    foreach ($filas as $fila) {
        $contenido .= $linea($fila);
    }

    file_put_contents($ruta, $contenido);

    return $ruta;
}

it('importa el CSV de Gravity Forms, incluido el primer título pegado al BOM y la fecha', function () {
    $csv = csvAfiliaciones([
        ['Ana', 'Pérez', '1020304050', 'ANA@ejemplo.test', 'Colombia', 'Bogotá', 'Calle 1', '3000000000', 'Empresa, S.A.S.', 'Analista', '2025-03-09 21:30:00'],
        ['Luis', 'Gómez', '', 'luis@ejemplo.test', '', 'Lima', 'Av. 2', '999', 'Otra', 'Gerente', '2025-04-01 08:00:00'],
        ['Sin', 'Datos', '', '', 'Perú', 'Lima', 'x', '1', 'x', 'x', '2025-04-01 08:00:00'],
    ]);

    $this->artisan('afiliaciones:importar', ['archivo' => $csv])
        ->expectsOutputToContain('2 envíos leídos: 2 afiliados')
        ->expectsOutputToContain('1 filas sin una cédula ni un correo válidos omitidas')
        ->assertSuccessful();

    $ana = Afiliacion::where('cedula', '1020304050')->sole();

    // 21:30 en Colombia = 02:30 UTC del día siguiente.
    expect($ana->origen)->toBe('importacion')
        ->and($ana->nombres)->toBe('Ana')
        ->and($ana->apellidos)->toBe('Pérez')
        ->and($ana->email)->toBe('ana@ejemplo.test')
        ->and($ana->empresa)->toBe('Empresa, S.A.S.')
        ->and($ana->enviado_at->utc()->toDateTimeString())->toBe('2025-03-10 02:30:00')
        ->and($ana->persona_key)->toBe(IdentityHash::document('1020304050'))
        ->and(Afiliacion::where('email', 'luis@ejemplo.test')->sole()->pais)->toBeNull();
});

it('fusiona los envíos repetidos: fecha del primero, datos del último', function () {
    $csv = csvAfiliaciones([
        ['Ana', 'Pérez', '1020304050', 'ana@ejemplo.test', 'Colombia', 'Bogotá', 'Calle 1', '3', 'E', 'Gerente', '2025-06-01 10:00:00'],
        ['Ana', 'Pérez', '1.020.304.050', 'ana@ejemplo.test', 'Colombia', 'Medellín', 'Calle 1', '3', 'E', 'Analista', '2025-01-01 10:00:00'],
        ['Ana', 'Pérez', '1020304050', 'ana@ejemplo.test', 'Colombia', 'Cali', 'Calle 1', '3', 'E', 'Directora', '2025-03-01 10:00:00'],
    ]);

    $this->artisan('afiliaciones:importar', ['archivo' => $csv])
        ->expectsOutputToContain('3 envíos leídos: 1 afiliados, 2 envíos repetidos fusionados')
        ->assertSuccessful();

    $ana = Afiliacion::sole();

    expect($ana->envios)->toBe(3)
        ->and($ana->enviado_at->toDateString())->toBe('2025-01-01')
        ->and($ana->ultimo_envio_at->toDateString())->toBe('2025-06-01')
        ->and($ana->cargo)->toBe('Gerente')
        ->and($ana->ciudad)->toBe('Bogotá');
});

it('toma id de entrada y casillas si el export los trae', function () {
    $csv = csvAfiliaciones(
        [['77', 'Ana', '1020304050', 'ana@ejemplo.test', 'Autorizo', '']],
        ['ID de entrada', 'Nombres', 'Cedula de ciudadanía', 'Correo electrónico', 'Acepto la publicación de mis datos básicos e imagen en el portal de la ACOFICUM. (Autorizo)', 'He leído y Acepto las Condiciones de Adhesión (Acepto)'],
    );

    $this->artisan('afiliaciones:importar', ['archivo' => $csv])
        ->expectsOutputToContain('1 filas sin fecha de envío')
        ->assertSuccessful();

    expect(Afiliacion::sole())
        ->gf_entry_id->toBe(77)
        ->autoriza_publicacion->toBeTrue()
        ->acepta_condiciones->toBeFalse();
});

it('fusiona con la persona que ya llegó por webhook', function () {
    Afiliacion::create([
        'persona_key' => IdentityHash::document('1020304050'), 'document_hash' => IdentityHash::document('1020304050'),
        'origen' => 'webhook', 'cedula' => '1020304050', 'cargo' => 'Gerente',
        'enviado_at' => '2026-12-11 10:00:00', 'ultimo_envio_at' => '2026-12-11 10:00:00',
    ]);
    $csv = csvAfiliaciones([['Ana', 'Pérez', '1020304050', 'ana@ejemplo.test', 'Colombia', 'Bogotá', 'C', '3', 'E', 'Analista', '2025-01-01 10:00:00']]);

    $this->artisan('afiliaciones:importar', ['archivo' => $csv])->assertSuccessful();

    $a = Afiliacion::sole();

    expect($a->envios)->toBe(2)
        ->and($a->origen)->toBe('webhook')
        ->and($a->cargo)->toBe('Gerente')
        ->and($a->enviado_at->toDateString())->toBe('2025-01-01');
});

it('no vuelve a importar sin --reemplazar y reemplaza solo lo importado', function () {
    $csv = csvAfiliaciones([['Ana', 'Pérez', '1020304050', 'ana@ejemplo.test', 'Colombia', 'Bogotá', 'Calle 1', '3', 'E', 'C', '2025-01-01 10:00:00']]);

    $this->artisan('afiliaciones:importar', ['archivo' => $csv])->assertSuccessful();
    $this->artisan('afiliaciones:importar', ['archivo' => $csv])->assertFailed();
    $this->artisan('afiliaciones:importar', ['archivo' => $csv, '--reemplazar' => true])->assertSuccessful();

    expect(Afiliacion::count())->toBe(1)
        ->and(Afiliacion::sole()->envios)->toBe(1);
});
