<?php

use App\Livewire\Dashboard\Credenciales\Index;
use App\Models\DataSnapshot;
use App\Models\User;
use App\Support\SourceCredentials;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin');
    Role::findOrCreate('lector');

    config([
        'services.crm_acoficum.base_url' => 'https://desde-env.test',
        'services.crm_acoficum.token' => 'token-desde-env',
        'services.crm_acoficum.currency' => 'COP',
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('le niega la pantalla a un lector', function () {
    $lector = User::factory()->create();
    $lector->assignRole('lector');
    $this->actingAs($lector);

    $this->get(route('credentials.index'))->assertForbidden();

    Livewire::test(Index::class)->assertStatus(403);
});

it('renderiza la página completa para un admin, con el layout y el sidebar', function () {
    $this->actingAs($this->admin);

    $this->get(route('credentials.index'))
        ->assertOk()
        ->assertSee('Credenciales')
        ->assertSee('CRM Acoficum (Krayin)')
        ->assertSee('Google Analytics 4');
});

it('deja que un admin guarde un token nuevo sin tocar .env', function () {
    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->set('nuevos.crm_acoficum.token', 'token-nuevo-larguisimo-123456')
        ->call('guardar', 'crm_acoficum')
        ->assertHasNoErrors()
        ->assertDispatched('notify');

    expect(SourceCredentials::stored('crm_acoficum.token'))->toBe('token-nuevo-larguisimo-123456');
    expect(SourceCredentials::get('crm_acoficum.token'))->toBe('token-nuevo-larguisimo-123456');
    // .env sigue intacto: la pantalla nunca escribe el archivo.
    expect(config('services.crm_acoficum.token'))->toBe('token-desde-env');
});

it('no borra lo guardado cuando el campo se deja vacío', function () {
    SourceCredentials::set('crm_acoficum.token', 'token-ya-guardado-123456789');
    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->set('nuevos.crm_acoficum.currency', 'USD')
        ->call('guardar', 'crm_acoficum')
        ->assertHasNoErrors();

    expect(SourceCredentials::stored('crm_acoficum.token'))->toBe('token-ya-guardado-123456789');
    expect(SourceCredentials::stored('crm_acoficum.currency'))->toBe('USD');
});

it('valida el formato de los campos que no son secretos', function () {
    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->set('nuevos.crm_acoficum.base_url', 'esto-no-es-una-url')
        ->call('guardar', 'crm_acoficum')
        ->assertHasErrors(['nuevos.crm_acoficum.base_url']);

    Livewire::test(Index::class)
        ->set('nuevos.facebook_ads.ad_account_id', '123456')
        ->call('guardar', 'facebook_ads')
        ->assertHasErrors(['nuevos.facebook_ads.ad_account_id']);

    expect(SourceCredentials::stored('crm_acoficum.base_url'))->toBeNull();
});

it('rechaza un JSON que no es un service account de Google', function () {
    Storage::fake('local');
    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->set('archivoGa4', UploadedFile::fake()->createWithContent('cualquiera.json', json_encode(['hola' => 'mundo'])))
        ->call('guardar', 'ga4')
        ->assertHasErrors(['archivoGa4']);

    expect(SourceCredentials::stored('ga4.service_account_path'))->toBeNull();
});

it('guarda el service account de GA4 en el disco privado y registra su ruta', function () {
    Storage::fake('local');
    $this->actingAs($this->admin);

    $json = json_encode([
        'type' => 'service_account',
        'client_email' => 'sa@proyecto.iam.gserviceaccount.com',
        'private_key' => "-----BEGIN PRIVATE KEY-----\nfake\n-----END PRIVATE KEY-----\n",
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ]);

    Livewire::test(Index::class)
        ->set('archivoGa4', UploadedFile::fake()->createWithContent('sa.json', $json))
        ->call('guardar', 'ga4')
        ->assertHasNoErrors();

    $ruta = SourceCredentials::stored('ga4.service_account_path');

    expect($ruta)->toStartWith('ga4/');
    Storage::disk('local')->assertExists($ruta);
});

it('restablece una fuente a lo que diga .env', function () {
    SourceCredentials::set('crm_acoficum.token', 'token-guardado-123456789');
    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->call('restablecer', 'crm_acoficum');

    expect(SourceCredentials::stored('crm_acoficum.token'))->toBeNull();
    expect(SourceCredentials::get('crm_acoficum.token'))->toBe('token-desde-env');
});

it('prueba la conexión sin guardar snapshot', function () {
    Http::fake([
        '*' => Http::response(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1]]),
    ]);

    $this->actingAs($this->admin);

    Livewire::test(Index::class)
        ->call('probar', 'crm_acoficum')
        ->assertSet('prueba.crm_acoficum.status', 'ok');

    expect(DataSnapshot::count())->toBe(0);
});
