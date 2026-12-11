<?php

use App\Jobs\CrearLeadAfiliacionJob;
use App\Models\Afiliacion;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'afiliaciones.webhook_token' => 'secreto-de-prueba',
        'services.crm_acoficum.base_url' => 'https://crm.ejemplo.test/',
        'services.crm_acoficum.leads_token' => 'token-de-leads-de-prueba-123',
        'afiliaciones.crm.vendedores' => [7, 9],
    ]);
});

function envioLead(array $cambios = []): array
{
    return array_replace([
        'id' => '9001',
        'form_id' => '8',
        'date_created' => '2026-12-11 15:00:00',
        '1' => 'Ana María',
        '22' => 'Pérez',
        '3' => '1020304050',
        '16' => 'ana@ejemplo.test',
        '30' => 'Colombia',
        '4' => '300 000 0000',
        '5' => 'Oficial de Cumplimiento',
        '26' => 'Quiero afiliarme',
    ], $cambios);
}

function postLead(array $cuerpo)
{
    return test()->postJson('/api/webhooks/afiliaciones', $cuerpo, ['X-Webhook-Token' => 'secreto-de-prueba']);
}

it('crea el lead en el CRM con el mismo cuerpo que usaba Power Automate', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 555]], 201)]);

    postLead(envioLead())->assertCreated();

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://crm.ejemplo.test/api/v1/leads'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer token-de-leads-de-prueba-123')
            && $request->data() === [
                'title' => 'Nuevo Registrado',
                'lead_source_id' => 5,
                'lead_type_id' => 1,
                'user_id' => 7,
                'lead_pipeline_stage_id' => 12,
                'description' => 'Quiero afiliarme',
                'person' => [
                    'name' => 'Ana María Pérez',
                    'emails' => [['label' => 'work', 'value' => 'ana@ejemplo.test']],
                    'contact_numbers' => [['label' => 'mobile', 'value' => '+573000000000']],
                    'job_title' => 'Oficial de Cumplimiento',
                    'numero_documento' => '1020304050',
                ],
            ];
    });

    $a = Afiliacion::sole();
    expect($a->crm_lead_id)->toBe('555')->and($a->crm_lead_at)->not->toBeNull()->and($a->crm_user_id)->toBe(7);
});

it('no crea otro lead cuando la misma persona vuelve a enviar el formulario', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 555]], 201)]);

    postLead(envioLead())->assertCreated();
    postLead(envioLead(['id' => '9002', 'date_created' => '2026-12-12 10:00:00']))->assertOk();
    postLead(envioLead(['id' => '9002', 'date_created' => '2026-12-12 10:00:00']))->assertOk();

    Http::assertSentCount(1);
});

it('no repite el lead si el trabajo se ejecuta de nuevo', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 555]], 201)]);
    postLead(envioLead())->assertCreated();

    CrearLeadAfiliacionJob::dispatchSync(Afiliacion::sole()->id);

    Http::assertSentCount(1);
});

it('encola el lead solo para personas nuevas', function () {
    Queue::fake();

    postLead(envioLead())->assertCreated();
    postLead(envioLead(['id' => '9002', 'date_created' => '2026-12-12 10:00:00']))->assertOk();

    Queue::assertPushed(CrearLeadAfiliacionJob::class, 1);
});

it('no llama al CRM si falta el token', function () {
    config(['services.crm_acoficum.leads_token' => null]);
    Http::fake();

    postLead(envioLead())->assertCreated();

    Http::assertNothingSent();
    expect(Afiliacion::sole()->crm_lead_at)->toBeNull();
});

it('omite el vendedor si no está configurado', function () {
    config(['afiliaciones.crm.vendedores' => []]);
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 1]], 201)]);

    postLead(envioLead())->assertCreated();

    Http::assertSent(fn (Request $request) => ! array_key_exists('user_id', $request->data()));
});

it('no insiste cuando el CRM rechaza los datos, y deja el lead pendiente', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['errors' => ['person.emails' => ['ya existe']]], 422)]);

    postLead(envioLead())->assertCreated();

    Http::assertSentCount(1);
    expect(Afiliacion::sole()->crm_lead_at)->toBeNull();
});

it('lanza para reintentar cuando el CRM falla', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response('caído', 503)]);
    Queue::fake();
    postLead(envioLead())->assertCreated();

    expect(fn () => (new CrearLeadAfiliacionJob(Afiliacion::sole()->id))->handle())
        ->toThrow(RuntimeException::class, '503');
});

it('reparte los leads por turnos entre los vendedores', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 1]], 201)]);

    foreach (range(1, 5) as $i) {
        postLead(envioLead(['id' => (string) (9100 + $i), '3' => "10203040{$i}", '16' => "persona{$i}@ejemplo.test"]))->assertCreated();
    }

    $asignados = [];
    Http::assertSent(function (Request $request) use (&$asignados) {
        $asignados[] = $request->data()['user_id'];

        return true;
    });

    expect($asignados)->toBe([7, 9, 7, 9, 7])
        ->and(Afiliacion::where('crm_user_id', 7)->count())->toBe(3)
        ->and(Afiliacion::where('crm_user_id', 9)->count())->toBe(2);
});

it('equilibra cuando se agrega un vendedor nuevo', function () {
    Http::fake(['crm.ejemplo.test/*' => Http::response(['data' => ['id' => 1]], 201)]);
    config(['afiliaciones.crm.vendedores' => [7]]);
    postLead(envioLead(['id' => '9201', '3' => '111111111', '16' => 'a@ejemplo.test']))->assertCreated();
    postLead(envioLead(['id' => '9202', '3' => '222222222', '16' => 'b@ejemplo.test']))->assertCreated();

    config(['afiliaciones.crm.vendedores' => [7, 9]]);

    expect(CrearLeadAfiliacionJob::siguienteVendedor())->toBe(9);
});

it('pone el indicativo según el país', function (?string $telefono, ?string $pais, ?string $esperado) {
    expect(CrearLeadAfiliacionJob::telefono($telefono, $pais))->toBe($esperado);
})->with([
    ['300 123 4567', 'Colombia', '+573001234567'],
    ['573001234567', 'Colombia', '+573001234567'],
    ['3001234567', null, '+573001234567'],
    ['+58 412 1234567', 'Venezuela', '+584121234567'],
    ['0412-1234567', 'Venezuela', '04121234567'],
    ['', 'Colombia', null],
]);
