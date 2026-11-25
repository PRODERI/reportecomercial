<?php

use App\Livewire\Dashboard\Mailjet\Campanas;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function mailjetCampana(string $id, string $fecha, array $extra = []): array
{
    return array_merge([
        'id' => $id, 'titulo' => "Campaña {$id}", 'asunto' => "Asunto {$id}", 'lista' => 'Base A',
        'fecha' => $fecha, 'fecha_envio' => "{$fecha} 07:40",
        'procesados' => 100, 'entregados' => 100, 'abiertos' => 20, 'clics' => 5,
        'rebotes' => 0, 'rebotes_duros' => 0, 'rebotes_suaves' => 0, 'bloqueados' => 0, 'spam' => 0, 'bajas' => 0,
    ], $extra);
}

function mailjetSnapshot(array $campanas, array $enlaces = [], array $avisos = []): void
{
    DataSnapshot::create([
        'source' => 'mailjet', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['campanas' => $campanas, 'enlaces' => $enlaces, 'avisos' => $avisos],
    ]);
}

it('renders the empty state without a snapshot', function () {
    $this->get(route('mailjet.campanas'))->assertOk()->assertSee('Todavía no se ha ejecutado un refresh para Mailjet');
});

it('computes range rates over totals, not averaging each campaign', function () {
    mailjetSnapshot([
        mailjetCampana('1', '2026-11-01', ['procesados' => 1000, 'entregados' => 1000, 'abiertos' => 100, 'clics' => 10]),
        mailjetCampana('2', '2026-11-02', ['procesados' => 10, 'entregados' => 10, 'abiertos' => 10, 'clics' => 10]),
    ]);

    $r = Livewire::test(Campanas::class)->instance()->resumen();

    // 110 / 1010 = 10,89% (el promedio simple de 10% y 100% daría 55%).
    expect($r['campanas'])->toBe(2)
        ->and($r['tasa_apertura'])->toBe(10.89)
        ->and($r['ctor'])->toBe(18.18);
});

it('filters campaigns by send date and recalculates the KPIs', function () {
    mailjetSnapshot([mailjetCampana('1', '2026-10-15'), mailjetCampana('2', '2026-11-20')]);

    $c = Livewire::test(Campanas::class)->set('desde', '2026-11-01')->set('hasta', '2026-11-30');

    expect($c->instance()->resumen()['campanas'])->toBe(1)
        ->and($c->instance()->campanasFiltradas()->pluck('id')->all())->toBe(['2']);
    $c->assertDispatched('mailjet-chart-update');
});

it('sorts the campaigns table and rejects unknown columns', function () {
    mailjetSnapshot([
        mailjetCampana('1', '2026-11-01', ['abiertos' => 50]),
        mailjetCampana('2', '2026-11-02', ['abiertos' => 10]),
    ]);

    $c = Livewire::test(Campanas::class)->call('ordenarPor', 'tasa_apertura');
    expect($c->instance()->campanasOrdenadas()->pluck('id')->all())->toBe(['1', '2']);

    $c->call('ordenarPor', 'tasa_apertura');
    expect($c->instance()->campanasOrdenadas()->pluck('id')->all())->toBe(['2', '1']);

    $c->call('ordenarPor', 'id; drop')->assertStatus(400);
});

it('groups top links by URL without query string, only for campaigns in range', function () {
    mailjetSnapshot(
        [mailjetCampana('1', '2026-11-01'), mailjetCampana('2', '2026-11-02'), mailjetCampana('3', '2026-09-01')],
        [
            ['campana_id' => '1', 'url' => 'https://acoficum.org/congreso?utm_campaign=a', 'clics_unicos' => 5, 'clics_totales' => 7],
            ['campana_id' => '2', 'url' => 'https://acoficum.org/congreso?utm_campaign=b', 'clics_unicos' => 3, 'clics_totales' => 3],
            ['campana_id' => '3', 'url' => 'https://acoficum.org/viejo', 'clics_unicos' => 50, 'clics_totales' => 50],
        ],
    );

    $top = Livewire::test(Campanas::class)->set('desde', '2026-11-01')->set('hasta', '2026-11-30')->instance()->enlacesTop();

    expect($top->all())->toBe([
        ['url' => 'https://acoficum.org/congreso', 'clics_unicos' => 8, 'clics_totales' => 10, 'campanas' => 2],
    ]);
});

it('shows campaigns, lists and connector warnings in the page', function () {
    mailjetSnapshot([mailjetCampana('1', '2026-11-01', ['titulo' => 'CONGRESO DIA 1'])], [], ['enlaces' => 'Fallaron las consultas de clics por enlace.']);

    $this->get(route('mailjet.campanas'))
        ->assertOk()
        ->assertSee('CONGRESO DIA 1')
        ->assertSee('Base A')
        ->assertSee('Fallaron las consultas de clics por enlace.');
});
