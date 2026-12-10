<?php

use App\Livewire\Dashboard\Afiliacion\Afiliados;
use App\Models\Afiliacion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('lector');
    $lector = User::factory()->create();
    $lector->assignRole('lector');
    $this->actingAs($lector);
});

/** Una persona; la fecha va en hora de Colombia y se guarda en UTC como lo hace la app. */
function afiliado(string $cedula, ?string $fechaColombia, array $extra = []): Afiliacion
{
    $fecha = $fechaColombia ? Carbon::parse($fechaColombia, 'America/Bogota')->utc() : null;

    return Afiliacion::create(array_merge([
        'persona_key' => 'k'.$cedula,
        'origen' => 'webhook',
        'nombres' => 'Nombre Privado',
        'cedula' => $cedula,
        'email' => "c{$cedula}@ejemplo.test",
        'pais' => 'Colombia',
        'ciudad' => 'Bogotá',
        'enviado_at' => $fecha,
        'ultimo_envio_at' => $fecha,
    ], $extra));
}

it('cualquier usuario con sesión la ve y no muestra datos personales', function () {
    afiliado('1020304050', '2025-03-10 09:00');

    $this->get(route('acoficum.afiliados'))
        ->assertOk()
        ->assertDontSee('Nombre Privado')
        ->assertDontSee('1020304050')
        ->assertDontSee('c1020304050@ejemplo.test');
});

it('cuenta personas por su primer envío y encuentra el mes pico', function () {
    afiliado('111111111', '2025-03-05 10:00', ['envios' => 2]);
    afiliado('222222222', '2025-03-20 10:00');
    afiliado('333333333', '2025-05-02 10:00');

    $a = Livewire::test(Afiliados::class)->get('analisis');

    expect($a['kpis']['personas'])->toBe(3)
        ->and($a['kpis']['envios'])->toBe(4)
        ->and($a['kpis']['repiten'])->toBe(1)
        ->and($a['kpis']['pico']['mes'])->toBe('2025-03')
        ->and($a['kpis']['pico']['valor'])->toBe(2)
        ->and(collect($a['graficos']['mes'])->pluck('valor', 'mes')->all())->toBe(['2025-03' => 2, '2025-04' => 0, '2025-05' => 1])
        ->and(collect($a['graficos']['mes'])->pluck('acumulado', 'mes')->all())->toBe(['2025-03' => 2, '2025-04' => 2, '2025-05' => 3]);
});

it('analiza día y hora en hora de Colombia, no en UTC', function () {
    // Domingo 9 de marzo 2025, 21:30 en Colombia = lunes 02:30 UTC.
    afiliado('111111111', '2025-03-09 21:30');

    $g = Livewire::test(Afiliados::class)->get('analisis')['graficos'];

    expect(collect($g['dia'])->firstWhere('etiqueta', 'Domingo')['valor'])->toBe(1)
        ->and(collect($g['hora'])->firstWhere('etiqueta', '21:00')['valor'])->toBe(1);
});

it('une variantes de escritura de la ciudad', function () {
    afiliado('111111111', '2025-03-01', ['ciudad' => 'BOGOTA']);
    afiliado('222222222', '2025-03-01', ['ciudad' => 'Bogotá D.C.']);
    afiliado('333333333', '2025-03-01', ['ciudad' => 'Bogotá']);
    afiliado('444444444', '2025-03-01', ['ciudad' => 'Cali']);

    $ciudades = Livewire::test(Afiliados::class)->get('analisis')['graficos']['ciudad'];

    expect($ciudades[0])->toMatchArray(['valor' => 3])
        ->and($ciudades[1])->toMatchArray(['etiqueta' => 'Cali', 'valor' => 1]);
});

it('agrupa cargos por perfil', function () {
    afiliado('111111111', '2025-03-01', ['cargo' => 'OFICIAL DE CUMPLIMIENTO']);
    afiliado('222222222', '2025-03-01', ['cargo' => 'Gerente General']);
    afiliado('333333333', '2025-03-01', ['cargo' => 'Analista de riesgos']);

    $perfiles = collect(Livewire::test(Afiliados::class)->get('analisis')['graficos']['perfil'])->pluck('valor', 'etiqueta');

    expect($perfiles->all())->toMatchArray([
        'Oficial de cumplimiento' => 1,
        'Gerencia y dirección' => 1,
        'Riesgos y SARLAFT' => 1,
    ]);
});

it('separa a los independientes del ranking de empresas', function () {
    afiliado('111111111', '2025-03-01', ['empresa' => 'INDEPENDIENTE']);
    afiliado('222222222', '2025-03-01', ['empresa' => 'Profesional independiente']);
    afiliado('333333333', '2025-03-01', ['empresa' => 'Banco Uno S.A.']);
    afiliado('444444444', '2025-03-01', ['empresa' => 'BANCO UNO SA']);

    $a = Livewire::test(Afiliados::class)->get('analisis');

    expect($a['kpis']['independientes'])->toBe(2)
        ->and($a['graficos']['empresa'])->toHaveCount(1)
        ->and($a['graficos']['empresa'][0]['valor'])->toBe(2);
});

it('los afiliados sin fecha solo cuentan con "Todo el período"', function () {
    afiliado('111111111', '2025-03-01');
    afiliado('222222222', null);

    $c = Livewire::test(Afiliados::class);
    expect($c->get('analisis')['kpis']['personas'])->toBe(2)
        ->and($c->get('analisis')['sin_fecha_total'])->toBe(1);

    $c->set('desde', '2025-01-01')->set('hasta', '2025-12-31');
    expect($c->get('preset'))->toBe('personalizado')
        ->and($c->get('analisis')['kpis']['personas'])->toBe(1);
});

it('aparece en el menú', function () {
    $this->get(route('dashboard'))->assertSee(route('acoficum.afiliados'));
});
