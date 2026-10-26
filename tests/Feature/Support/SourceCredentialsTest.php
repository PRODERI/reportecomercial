<?php

use App\Models\SourceCredential;
use App\Services\DataSources\CrmAcoficumService;
use App\Support\SourceCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.crm_acoficum.base_url' => 'https://desde-env.test',
        'services.crm_acoficum.token' => 'token-desde-env',
        'services.crm_acoficum.currency' => 'COP',
    ]);
});

it('cae a .env cuando no hay nada guardado desde la UI', function () {
    expect(SourceCredentials::get('crm_acoficum.token'))->toBe('token-desde-env');
    expect(SourceCredentials::stored('crm_acoficum.token'))->toBeNull();
});

it('prefiere el valor guardado por encima de .env', function () {
    SourceCredentials::set('crm_acoficum.token', 'token-guardado');

    expect(SourceCredentials::get('crm_acoficum.token'))->toBe('token-guardado');
});

it('guarda el valor cifrado en la base de datos', function () {
    SourceCredentials::set('crm_acoficum.token', 'token-secretisimo');

    $crudo = DB::table('source_credentials')->where('key', 'crm_acoficum.token')->value('value');

    expect($crudo)->not->toBeNull();
    expect($crudo)->not->toContain('token-secretisimo');
    expect(SourceCredential::query()->where('key', 'crm_acoficum.token')->first()->value)->toBe('token-secretisimo');
});

it('trata un valor guardado vacío como "no configurado" y usa .env', function () {
    SourceCredentials::set('crm_acoficum.token', '');

    expect(SourceCredentials::get('crm_acoficum.token'))->toBe('token-desde-env');
});

it('restablece solo la fuente indicada', function () {
    SourceCredentials::set('crm_acoficum.token', 'token-guardado');
    SourceCredentials::set('facebook_ads.page_id', '123456');

    SourceCredentials::forgetSource('crm_acoficum');

    expect(SourceCredentials::stored('crm_acoficum.token'))->toBeNull();
    expect(SourceCredentials::stored('facebook_ads.page_id'))->toBe('123456');
});

it('hace que el Service llame a la URL y con el token guardados, no a los de .env', function () {
    SourceCredentials::set('crm_acoficum.base_url', 'https://crm-nuevo.test');
    SourceCredentials::set('crm_acoficum.token', 'token-nuevo');

    Http::fake([
        '*' => Http::response(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1]]),
    ]);

    $resultado = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($resultado['status'])->toBe('ok');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://crm-nuevo.test/api/reports/leads')
        && $request->hasHeader('Authorization', 'Bearer token-nuevo'));
});
