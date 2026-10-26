<?php

use App\Livewire\Dashboard\Credenciales\Index;
use App\Livewire\Dashboard\Facebook\Resumen as FacebookResumen;
use App\Livewire\Dashboard\Ga4\Resumen as Ga4Resumen;
use App\Models\DataSnapshot;
use App\Models\User;
use App\Services\DataSources\FacebookProderiService;
use App\Services\DataSources\GoogleAnalyticsProderiService;
use App\Support\DataSourceRegistry;
use App\Support\SourceCredentials;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));
    $this->actingAs($this->admin);
});

it('serves the Proderi routes reading each Proderi source', function () {
    DataSnapshot::create(['source' => 'facebook_proderi', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'error de proderi fb', 'payload' => []]);
    DataSnapshot::create(['source' => 'ga4_proderi', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'error de proderi ga', 'payload' => []]);

    $this->get('/proderi/facebook/resumen')->assertOk()->assertSee('error de proderi fb')->assertSee('Proderi');
    $this->get('/proderi/facebook/detalle')->assertOk();
    $this->get('/proderi/facebook/pagina')->assertOk();
    $this->get('/proderi/ga4/resumen')->assertOk()->assertSee('error de proderi ga');
    $this->get('/proderi/ga4/top-paginas')->assertOk();
});

it('does not mix Acoficum and Proderi snapshots', function () {
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'solo acoficum', 'payload' => []]);

    Livewire::test(FacebookResumen::class, ['source' => 'facebook_proderi'])->assertDontSee('solo acoficum');
    Livewire::test(FacebookResumen::class)->assertSee('solo acoficum');
});

it('rejects an unknown source', function () {
    Livewire::test(Ga4Resumen::class, ['source' => 'facebook_ads'])->assertNotFound();
});

it('reads each service credentials from its own source key', function () {
    SourceCredentials::set('facebook_proderi.system_user_token', str_repeat('p', 30));
    SourceCredentials::set('facebook_proderi.ad_account_id', 'act_1');
    SourceCredentials::set('facebook_proderi.page_id', '2');

    expect((new FacebookProderiService)->sourceName())->toBe('facebook_proderi')
        ->and((new FacebookProderiService)->validateConfig())->toBeTrue()
        ->and((new GoogleAnalyticsProderiService)->sourceName())->toBe('ga4_proderi')
        ->and((new GoogleAnalyticsProderiService)->validateConfig())->toBeFalse();
});

it('skips unconfigured Proderi sources on refresh but not once configured', function () {
    $registry = app(DataSourceRegistry::class);
    $names = fn () => $registry->getRefreshableSources()->map->sourceName()->all();

    expect($names())->not->toContain('crm_proderi', 'facebook_proderi', 'ga4_proderi');

    SourceCredentials::set('crm_proderi.base_url', 'https://crm.proderi.test');
    SourceCredentials::set('crm_proderi.token', str_repeat('t', 30));

    expect($names())->toContain('crm_proderi');
});

it('shows only the selected company credentials in the credentials screen', function () {
    Livewire::test(Index::class)
        ->assertSee('CRM Acoficum (Krayin)')
        ->assertDontSee('CRM Proderi (Krayin)')
        ->set('empresa', 'proderi')
        ->assertSee('CRM Proderi (Krayin)')
        ->assertSee('Facebook Proderi')
        ->assertSee('Google Analytics 4 Proderi')
        ->assertDontSee('CRM Acoficum (Krayin)');
});
