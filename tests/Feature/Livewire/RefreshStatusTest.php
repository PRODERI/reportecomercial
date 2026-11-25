<?php

use App\Livewire\Dashboard\RefreshStatus;
use App\Models\SourceRefresh;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function fila(string $source, string $status, array $extra = []): SourceRefresh
{
    return SourceRefresh::create(array_merge([
        'source' => $source, 'origen' => 'manual', 'status' => $status, 'queued_at' => now(),
        'started_at' => in_array($status, ['en_proceso', 'ok', 'error'], true) ? now() : null,
    ], $extra));
}

it('renders nothing when no refresh is running', function () {
    Livewire::test(RefreshStatus::class)->assertSet('inicio', null)->assertDontSee('Actualizando datos');
});

it('shows progress and the sources in process', function () {
    fila('crm_acoficum', 'ok');
    fila('mailjet', 'en_proceso');
    fila('ga4', 'pendiente');

    Livewire::test(RefreshStatus::class)
        ->assertSee('Actualizando datos: 1 de 3 fuentes listas')
        ->assertSee('En proceso: Mailjet (campañas de correo)');
});

it('starts following when the button announces a new refresh', function () {
    $c = Livewire::test(RefreshStatus::class)->assertSet('inicio', null);

    fila('ga4', 'pendiente');

    $c->dispatch('refresh-started')->assertSee('Actualizando datos: 0 de 1');
});

it('keeps waiting while sources are still running', function () {
    fila('ga4', 'en_proceso');

    Livewire::test(RefreshStatus::class)->call('verificar')->assertNotDispatched('data-refreshed');
});

it('when everything finishes, reloads the reports and notifies success', function () {
    $fila = fila('ga4', 'en_proceso');
    $c = Livewire::test(RefreshStatus::class);

    $fila->marcarTerminada('ok');

    $c->call('verificar')
        ->assertSet('inicio', null)
        ->assertDispatched('data-refreshed')
        ->assertDispatched('notify', type: 'success');
});

it('notifies a warning naming the sources that ended in error', function () {
    $fila = fila('ga4', 'en_proceso');
    fila('mailjet', 'ok');
    $c = Livewire::test(RefreshStatus::class);

    $fila->marcarTerminada('error', 'boom');

    $c->call('verificar')->assertDispatched('notify', type: 'warning', message: 'Se actualizó, pero con errores en: Google Analytics 4.');
});

it('ignores rows stuck from a dead worker', function () {
    fila('ga4', 'pendiente', ['queued_at' => now()->subHour()]);

    Livewire::test(RefreshStatus::class)->assertSet('inicio', null);
});

it('appears on every report page', function () {
    fila('ga4', 'pendiente');

    $this->get(route('dashboard'))->assertOk()->assertSee('Actualizando datos: 0 de 1');
});
