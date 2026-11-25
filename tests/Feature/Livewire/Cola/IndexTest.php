<?php

use App\Livewire\Dashboard\Cola\Index;
use App\Models\SourceRefresh;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin');
    Role::findOrCreate('lector');

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('le niega la pantalla a un lector', function () {
    $lector = User::factory()->create();
    $lector->assignRole('lector');

    $this->actingAs($lector)->get(route('queue.index'))->assertForbidden();
});

it('muestra lo que está en curso y el historial', function () {
    SourceRefresh::create(['source' => 'mailjet', 'origen' => 'manual', 'user_id' => $this->admin->id, 'status' => 'en_proceso', 'queued_at' => now(), 'started_at' => now()]);
    SourceRefresh::create(['source' => 'ga4', 'origen' => 'programado', 'status' => 'error', 'error_message' => 'Token vencido', 'queued_at' => now()->subDay(), 'started_at' => now()->subDay(), 'finished_at' => now()->subDay()]);

    $this->actingAs($this->admin)->get(route('queue.index'))
        ->assertOk()
        ->assertSee('Mailjet (campañas de correo)')
        ->assertSee('En proceso')
        ->assertSee('Programado (06:00)')
        ->assertSee('Token vencido');
});

it('pagina el historial y lo filtra por estado', function () {
    foreach (range(1, 20) as $i) {
        SourceRefresh::create(['source' => 'ga4', 'origen' => 'programado', 'status' => $i <= 3 ? 'error' : 'ok', 'queued_at' => now()->subHours($i), 'finished_at' => now()->subHours($i)]);
    }

    $this->actingAs($this->admin);
    $c = Livewire::test(Index::class);

    expect($c->instance()->historial()->total())->toBe(20)
        ->and($c->instance()->historial()->count())->toBe(15);

    $c->set('filtroEstado', 'error');
    expect($c->instance()->historial()->total())->toBe(3);
});

it('avisa cuando hay trabajos esperando y ninguno avanza', function () {
    SourceRefresh::create(['source' => 'ga4', 'origen' => 'manual', 'status' => 'pendiente', 'queued_at' => now()->subMinutes(5)]);

    $this->actingAs($this->admin);

    expect(Livewire::test(Index::class)->instance()->workerDetenido())->toBeTrue();
});

it('no avisa si algo se está procesando', function () {
    SourceRefresh::create(['source' => 'ga4', 'origen' => 'manual', 'status' => 'pendiente', 'queued_at' => now()->subMinutes(5)]);
    SourceRefresh::create(['source' => 'mailjet', 'origen' => 'manual', 'status' => 'en_proceso', 'queued_at' => now()->subMinutes(5), 'started_at' => now()]);

    $this->actingAs($this->admin);

    expect(Livewire::test(Index::class)->instance()->workerDetenido())->toBeFalse();
});

it('lista los trabajos fallidos con su fuente y permite descartarlos', function () {
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\RefreshDataSourceJob', 'data' => ['command' => 'O:28:"App\\Jobs\\RefreshDataSourceJob":4:{s:6:"source";s:7:"mailjet";}']]),
        'exception' => "Illuminate\\Queue\\TimeoutExceededException: job has timed out.\n#0 stack",
        'failed_at' => now(),
    ]);

    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->assertSee('Mailjet (campañas de correo)')
        ->assertSee('job has timed out')
        ->assertDontSee('#0 stack')
        ->call('descartar', $uuid);

    expect(DB::table('failed_jobs')->count())->toBe(0);
});
