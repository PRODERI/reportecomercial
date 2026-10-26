<?php

use App\Livewire\Dashboard\Ventas\RendimientoComercial;
use App\Livewire\Dashboard\Ventas\Vendedores;
use App\Models\DataSnapshot;
use App\Models\SellerGoal;
use App\Models\User;
use Livewire\Livewire;

function snapshotCrm(array $payload, string $status = 'ok'): void
{
    DataSnapshot::create([
        'source' => 'crm_acoficum',
        'extracted_at' => now(),
        'status' => $status,
        'error_message' => $status === 'ok' ? null : 'falló',
        'payload' => $payload,
    ]);
}

function leadDe(int $id, ?int $vendedor, string $etapaCodigo, string $etapa): array
{
    return ['id' => $id, 'vendedor_id' => $vendedor, 'etapa_codigo' => $etapaCodigo, 'etapa' => $etapa, 'valor' => 0, 'origen_id' => 'WEB', 'fecha_creacion' => '2026-10-01', 'fecha_actualizacion' => '2026-10-01', 'fecha_cierre' => null];
}

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders without a snapshot', function () {
    Livewire::test(Vendedores::class)->assertOk()->assertSee('Todavía no se ha ejecutado');
});

it('asks for a refresh when the snapshot has no full funnel', function () {
    snapshotCrm(['vendedores' => [], 'negociaciones_ganadas' => []]);

    Livewire::test(Vendedores::class)->assertOk()->assertSee('Falta el embudo completo');
});

it('creates one tab per seller from the data, including new ones', function () {
    snapshotCrm([
        'vendedores' => [['id' => 1, 'nombre' => 'Daniel Arroyo', 'activo' => true], ['id' => 7, 'nombre' => 'Vendedor Nuevo', 'activo' => true]],
        'negociaciones_ganadas' => [],
        'leads' => [
            leadDe(1, 1, 'en-gestion', 'EN GESTIÓN'),
            leadDe(2, 7, 're-marketing', 'RE-MARKETING'),
        ],
    ]);

    Livewire::test(Vendedores::class)
        ->assertSee('Daniel Arroyo')
        ->assertSee('Vendedor Nuevo')
        ->assertSee('RE-MARKETING')
        ->call('seleccionar', '7')
        ->assertSet('pestana', '7')
        ->assertSee('Embudo de leads creados');
});

it('does not break when the selected seller does not exist', function () {
    snapshotCrm([
        'vendedores' => [],
        'negociaciones_ganadas' => [],
        'leads' => [leadDe(1, 1, 'won', 'GANADO')],
    ]);

    Livewire::withQueryParams(['vendedor' => '999'])->test(Vendedores::class)->assertOk()->assertSee('no tiene leads');
});

function snapshotConDosVendedores(): void
{
    snapshotCrm([
        'vendedores' => [['id' => 1, 'nombre' => 'Daniel Arroyo', 'activo' => true]],
        'negociaciones_ganadas' => [
            ['id' => 10, 'vendedor_id' => 1, 'valor' => 500, 'fecha_creacion' => '2026-10-01', 'fecha_cierre' => '2026-10-05', 'fecha_venta' => '2026-10-05'],
        ],
        'leads' => [leadDe(1, 1, 'won', 'GANADO'), leadDe(2, null, 'en-gestion', 'EN GESTIÓN')],
    ]);
}

it('saves, shows and deletes a goal for the selected seller', function () {
    snapshotConDosVendedores();

    Livewire::test(Vendedores::class)
        ->call('seleccionar', '1')
        ->set('metaAno', 2026)->set('metaMes', 10)->set('metaMonto', '1000')
        ->call('guardarMeta')
        ->assertHasNoErrors();

    $meta = SellerGoal::where('vendedor_id', '1')->where('year', 2026)->where('month', 10)->first();
    expect($meta)->not->toBeNull()->and((float) $meta->target_amount)->toBe(1000.0);

    // Guardar otra vez el mismo mes reemplaza, no duplica.
    Livewire::test(Vendedores::class)
        ->call('seleccionar', '1')
        ->set('metaAno', 2026)->set('metaMes', 10)->set('metaMonto', '2000')
        ->call('guardarMeta');
    expect(SellerGoal::where('vendedor_id', '1')->count())->toBe(1)
        ->and((float) SellerGoal::first()->target_amount)->toBe(2000.0);

    Livewire::test(Vendedores::class)->call('seleccionar', '1')->call('eliminarMeta', $meta->id);
    expect(SellerGoal::count())->toBe(0);
});

it('shows goal compliance against the seller goal for the selected range', function () {
    snapshotConDosVendedores();
    SellerGoal::create(['vendedor_id' => '1', 'year' => 2026, 'month' => 10, 'target_amount' => 1000]);

    Livewire::test(Vendedores::class)
        ->set('desde', '2026-10-01')->set('hasta', '2026-10-31')
        ->call('seleccionar', '1')
        ->assertSee('50.0%'); // 500 de ingreso sobre meta de 1000
});

it('validates the goal amount and rejects unassigned or team tabs', function () {
    snapshotConDosVendedores();

    Livewire::test(Vendedores::class)
        ->call('seleccionar', '1')
        ->set('metaMonto', '-5')
        ->call('guardarMeta')
        ->assertHasErrors('metaMonto');

    Livewire::test(Vendedores::class)->set('metaMonto', '100')->call('guardarMeta');
    Livewire::test(Vendedores::class)->call('seleccionar', '')->set('metaMonto', '100')->call('guardarMeta');

    expect(SellerGoal::count())->toBe(0);
});

it('always shows the lost stage in the funnel, even with no lost leads', function () {
    snapshotConDosVendedores();

    Livewire::test(Vendedores::class)->assertSee('Cerrado Perdido')->assertSee('Perdidos');
});

it('links each seller in Rendimiento Comercial to their detail', function () {
    snapshotConDosVendedores();

    Livewire::test(RendimientoComercial::class)
        ->assertSeeHtml(route('ventas.vendedores', ['vendedor' => '1']));
});

it('requires authentication', function () {
    auth()->logout();

    $this->get(route('ventas.vendedores'))->assertRedirect();
});

it('keeps each CRM isolated: Proderi reads its own snapshot and goals', function () {
    DataSnapshot::create([
        'source' => 'crm_proderi',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [['id' => 5, 'nombre' => 'Vendedora Proderi', 'activo' => true]],
            'negociaciones_ganadas' => [],
            'leads' => [leadDe(1, 5, 'en-gestion', 'EN GESTIÓN')],
        ],
    ]);
    snapshotConDosVendedores(); // crm_acoficum

    Livewire::test(Vendedores::class, ['source' => 'crm_proderi'])
        ->assertSee('Vendedora Proderi')
        ->assertDontSee('Daniel Arroyo')
        ->call('seleccionar', '5')
        ->set('metaAno', 2026)->set('metaMes', 10)->set('metaMonto', '700')
        ->call('guardarMeta');

    expect(SellerGoal::where('source', 'crm_proderi')->where('vendedor_id', '5')->count())->toBe(1)
        ->and(SellerGoal::where('source', 'crm_acoficum')->count())->toBe(0);

    Livewire::test(Vendedores::class, ['source' => 'otra'])->assertStatus(404);
});
