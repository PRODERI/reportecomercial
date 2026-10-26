<?php

use App\Livewire\Dashboard\Facebook\Campanas;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function campanasSnapshot(string $source = 'facebook_ads'): void
{
    DataSnapshot::create([
        'source' => $source,
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 30000, 'clics' => 300, 'alcance' => 4000, 'conversiones' => 3, 'mensajes' => 3],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña A', 'gasto' => 200, 'impresiones' => 10000, 'clics' => 100, 'alcance' => 2000, 'conversiones' => 1, 'mensajes' => 1],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña B', 'gasto' => 400, 'impresiones' => 10000, 'clics' => 100, 'alcance' => 1000, 'conversiones' => 2, 'mensajes' => 2],
            ],
        ],
    ]);
}

it('renders without a snapshot', function () {
    Livewire::test(Campanas::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('groups the ranking by campaign and sorts by inversión desc by default', function () {
    campanasSnapshot();

    $ranking = Livewire::test(Campanas::class)->assertOk()->instance()->ranking();

    expect($ranking->pluck('campana')->all())->toBe(['Campaña A', 'Campaña B']);
    expect($ranking[0]['inversion'])->toBe(800.0);
    expect($ranking[0]['ctr'])->toBe(1.0); // 400 / 40000 * 100
    expect($ranking[0]['frecuencia'])->toBe(6.67); // 40000 / 6000
    expect($ranking[0]['resultados'])->toBe(4.0);
    expect($ranking[0]['costo_por_resultado'])->toBe(200.0); // 800 / 4
    expect($ranking[0]['mensajes'])->toBe(4.0);
    expect($ranking[0]['costo_por_mensaje'])->toBe(200.0); // 800 / 4
    expect($ranking[1]['costo_por_mensaje'])->toBe(200.0); // 400 / 2
});

it('reverses the order when clicking the same column and switches columns', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)->call('ordenarPor', 'inversion');

    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Campaña B', 'Campaña A']);

    $component->call('ordenarPor', 'campana');
    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Campaña A', 'Campaña B']);
});

it('computes KPIs for a single selected campaign and its daily series', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)->call('verCampana', 'Campaña B');

    expect($component->instance()->seleccion()['inversion'])->toBe(400.0);
    expect($component->instance()->serie())->toHaveCount(1);
});

it('falls back to the total when the selected campaign has no activity in the new range', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)
        ->set('campana', 'Campaña A')
        ->set('desde', '2026-08-02')
        ->set('hasta', '2026-08-02');
    expect($component->get('campana'))->toBe('Campaña A');

    $component->set('hasta', '2026-08-01')->set('desde', '2026-08-01')->set('campana', 'Campaña B')->set('desde', '2026-08-01');
    expect($component->get('campana'))->toBe('');
});

it('serves Proderi from its own source', function () {
    campanasSnapshot('facebook_proderi');

    Livewire::test(Campanas::class, ['source' => 'facebook_proderi'])
        ->assertOk()
        ->assertSee('Proderi');
});

it('rejects an unknown source', function () {
    Livewire::test(Campanas::class, ['source' => 'ga4'])->assertStatus(404);
});


function fatigaSnapshot(): void
{
    $filas = [];
    // 7 días previos sanos (CTR 2%, CPM 10) y 7 recientes con fatiga (CTR 1%, CPM 20).
    foreach (range(1, 7) as $d) {
        $filas[] = ['fecha' => sprintf('2026-10-%02d', $d), 'campana' => 'Video', 'gasto' => 100, 'impresiones' => 10000, 'clics' => 200, 'alcance' => 8000, 'conversiones' => 10, 'mensajes' => 5];
    }
    foreach (range(8, 14) as $d) {
        $filas[] = ['fecha' => sprintf('2026-10-%02d', $d), 'campana' => 'Video', 'gasto' => 200, 'impresiones' => 10000, 'clics' => 100, 'alcance' => 8000, 'conversiones' => 10, 'mensajes' => 5];
    }

    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => $filas,
            'campanas_info' => ['1' => ['nombre' => 'Video', 'estado' => 'ACTIVE', 'objetivo' => 'OUTCOME_ENGAGEMENT', 'presupuesto_diario' => 50000.0, 'presupuesto_total' => null]],
        ],
    ]);
}

it('flags fatigue when CTR drops and CPM / cost per message rise week over week', function () {
    fatigaSnapshot();

    $fatiga = Livewire::test(Campanas::class)->set('campana', 'Video')->instance()->fatiga();

    expect($fatiga['comparable'])->toBeTrue()
        ->and($fatiga['ctr'])->toBe(-50.0)
        ->and($fatiga['cpm'])->toBe(100.0)
        ->and($fatiga['costo_mensaje'])->toBe(100.0)
        ->and($fatiga['nivel'])->toBe('alerta')
        ->and($fatiga['motivos'])->toHaveCount(3);
});

it('does not evaluate fatigue for the account total, only per campaign', function () {
    fatigaSnapshot();

    expect(Livewire::test(Campanas::class)->instance()->fatiga())->toBeNull();
});

it('still flags high frequency when there are not two weeks of data to compare', function () {
    campanasSnapshot();

    $fatiga = Livewire::test(Campanas::class)->set('campana', 'Campaña A')->instance()->fatiga();

    expect($fatiga['comparable'])->toBeFalse()
        ->and($fatiga['ctr'])->toBeNull()
        ->and($fatiga['nivel'])->toBe('atencion')
        ->and($fatiga['motivos'])->toHaveCount(1); // frecuencia 6,67
});

it('computes investment vs message share, with status and budget in pesos', function () {
    fatigaSnapshot();

    $component = Livewire::test(Campanas::class);
    $fila = $component->instance()->ranking()->first();

    expect($fila['pct_inversion'])->toBe(100.0)
        ->and($fila['indice'])->toBe(1.0)
        ->and($fila['estado'])->toBe('ACTIVE')
        ->and($fila['presupuesto_diario'])->toBe(50000.0);

    $component->call('verCampana', 'Video');
    expect($component->instance()->infoSeleccion()['objetivo'])->toBe('OUTCOME_ENGAGEMENT');
});

it('has no efficiency index when no campaign generated messages', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_campana' => [
            ['fecha' => '2026-08-01', 'campana' => 'Solo video', 'gasto' => 100, 'impresiones' => 1000, 'clics' => 10, 'alcance' => 800, 'conversiones' => 50, 'mensajes' => 0],
        ]],
    ]);

    expect(Livewire::test(Campanas::class)->instance()->ranking()->first()['indice'])->toBeNull();
});

it('computes link quality and video retention KPIs from totals', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_campana' => [
            ['fecha' => '2026-08-01', 'campana' => 'V', 'gasto' => 400, 'impresiones' => 10000, 'clics' => 200, 'alcance' => 8000, 'conversiones' => 0, 'mensajes' => 0,
                'clics_enlace' => 100, 'visitas_pagina' => 70, 'video_3s' => 1000, 'video_p25' => 500, 'video_p50' => 250, 'video_p75' => 100, 'video_p100' => 50, 'thruplay' => 200],
        ]],
    ]);

    $s = Livewire::test(Campanas::class)->instance()->seleccion();

    expect($s['ctr_enlace'])->toBe(1.0)
        ->and($s['tasa_visita'])->toBe(70.0)
        ->and($s['costo_por_visita'])->toBe(6.0)
        ->and($s['ret_25'])->toBe(50.0)
        ->and($s['ret_100'])->toBe(5.0)
        ->and($s['costo_por_thruplay'])->toBe(2.0);
});


function variasCampanasSnapshot(): void
{
    $fila = fn (string $campana, string $fecha, int $gasto, int $mensajes) => [
        'fecha' => $fecha, 'campana' => $campana, 'gasto' => $gasto, 'impresiones' => 1000, 'clics' => 10, 'alcance' => 800, 'conversiones' => 5, 'mensajes' => $mensajes,
    ];

    DataSnapshot::create([
        'source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => [
            'por_campana' => [
                $fila('Vigente', '2026-10-20', 100, 2),
                $fila('Vieja', '2025-12-01', 300, 3),
            ],
            'campanas_info' => [
                '1' => ['nombre' => 'Vigente', 'estado' => 'ACTIVE', 'objetivo' => 'OUTCOME_ENGAGEMENT', 'presupuesto_diario' => null, 'presupuesto_total' => null],
                '2' => ['nombre' => 'Vieja', 'estado' => 'PAUSED', 'objetivo' => 'OUTCOME_TRAFFIC', 'presupuesto_diario' => null, 'presupuesto_total' => null],
            ],
        ],
    ]);
}

it('shows only active campaigns by default and all of them on request, with shares over the whole range', function () {
    variasCampanasSnapshot();

    $component = Livewire::test(Campanas::class);

    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Vigente'])
        ->and($component->instance()->ocultasPorFiltro())->toBe(1)
        // 100 de 400 de inversión, aunque la otra campaña esté oculta por el filtro.
        ->and($component->instance()->ranking()->first()['pct_inversion'])->toBe(25.0);

    $component->set('filtro', 'todas');

    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Vieja', 'Vigente'])
        ->and($component->instance()->ocultasPorFiltro())->toBe(0);
});

it('approximates active campaigns by recent activity when the snapshot has no campaign info', function () {
    campanasSnapshot();

    expect(Livewire::test(Campanas::class)->instance()->ranking()->pluck('campana')->all())->toBe(['Campaña A', 'Campaña B']);
});

it('lists only ACTIVE campaigns with fatigue signals as alerts', function () {
    fatigaSnapshot();

    $alertas = Livewire::test(Campanas::class)->instance()->alertas();

    expect($alertas)->toHaveCount(1)
        ->and($alertas->first()['campana'])->toBe('Video')
        ->and($alertas->first()['nivel'])->toBe('alerta');

    // Misma data pero pausada: no genera alerta.
    DataSnapshot::query()->delete();
    $payload = ['por_campana' => [['fecha' => '2026-10-01', 'campana' => 'Video', 'gasto' => 100, 'impresiones' => 100, 'clics' => 1, 'alcance' => 10, 'conversiones' => 0, 'mensajes' => 0]],
        'campanas_info' => ['1' => ['nombre' => 'Video', 'estado' => 'PAUSED', 'objetivo' => null, 'presupuesto_diario' => null, 'presupuesto_total' => null]]];
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => $payload]);

    expect(Livewire::test(Campanas::class)->instance()->alertas())->toBeEmpty();
});

it('groups chart series by day, week or month depending on the range length', function () {
    $filas = [];
    foreach (range(0, 449) as $i) {
        $filas[] = ['fecha' => now()->parse('2025-01-01')->addDays($i)->toDateString(), 'campana' => 'X', 'gasto' => 10, 'impresiones' => 100, 'clics' => 1, 'alcance' => 50, 'conversiones' => 0, 'mensajes' => 1];
    }
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => ['por_campana' => $filas]]);

    $c = Livewire::test(Campanas::class);
    expect($c->instance()->granularidad())->toBe('mes');
    expect($c->instance()->serie())->toHaveCount(15); // ene-2025 … mar-2026

    $c = Livewire::test(Campanas::class)->set('desde', '2025-01-01')->set('hasta', '2025-06-30');
    expect($c->instance()->granularidad())->toBe('semana');
    expect($c->instance()->serie()->first()['fecha'])->toBe('2024-12-30'); // lunes de la semana del 1-ene-2025

    $c = Livewire::test(Campanas::class)->set('desde', '2025-01-01')->set('hasta', '2025-01-20');
    expect($c->instance()->granularidad())->toBe('dia');
    expect($c->instance()->serie())->toHaveCount(20);
});

it('renders the tabs, the table and the detail without errors', function () {
    fatigaSnapshot();

    Livewire::test(Campanas::class)
        ->assertOk()
        ->assertSee('Detalle de campaña')
        ->assertSee('Más columnas')
        ->assertSee('Interacción')
        ->assertSee('1 campaña activa requiere atención')
        ->call('verCampana', 'Video')
        ->assertOk()
        ->assertSee('Posible fatiga del anuncio');
});
