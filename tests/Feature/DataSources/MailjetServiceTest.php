<?php

use App\Services\DataSources\MailjetService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

function mailjetStat(int $id, string $envio, int $procesados = 100, array $extra = []): array
{
    return array_merge([
        'CampaignID' => $id, 'CampaignSubject' => "Asunto {$id}", 'CampaignSendStartAt' => $envio, 'NewsLetterID' => 1,
        'ProcessedCount' => $procesados, 'DeliveredCount' => 90, 'OpenedCount' => 30, 'ClickedCount' => 6,
        'BouncedCount' => 10, 'HardBouncedCount' => 4, 'SoftBouncedCount' => 6, 'BlockedCount' => 0,
        'SpamComplaintCount' => 1, 'UnsubscribedCount' => 2,
    ], $extra);
}

function fakeMailjet(array $stats, array $overrides = []): void
{
    Http::swap(new Factory);
    Http::fake(array_merge([
        'api.mailjet.com/v3/REST/campaignstatistics*' => Http::response(['Count' => count($stats), 'Data' => $stats, 'Total' => count($stats)]),
        'api.mailjet.com/v3/REST/campaignoverview*' => Http::response(['Data' => [
            ['ID' => 1, 'IDType' => 'Campaign', 'Title' => 'CONGRESO DIA 1'],
            ['ID' => 99, 'IDType' => 'NL', 'Title' => 'Borrador'],
        ]]),
        'api.mailjet.com/v3/REST/contactslist*' => Http::response(['Data' => [['ID' => 500, 'Name' => 'Base Acoficum']]]),
        'api.mailjet.com/v3/REST/campaign?*' => Http::response(['Data' => [['ID' => 1, 'ListID' => 500]]]),
        'api.mailjet.com/v3/REST/statistics/link-click*' => Http::response(['Data' => [
            ['URL' => 'https://acoficum.org/congreso?utm_source=mailjet', 'PositionIndex' => 1, 'ClickedMessagesCount' => 5, 'ClickedEventsCount' => 8],
            ['URL' => 'https://acoficum.org/sin-clics', 'PositionIndex' => 2, 'ClickedMessagesCount' => 0, 'ClickedEventsCount' => 0],
        ]]),
    ], $overrides));
}

beforeEach(function () {
    config([
        'services.mailjet.api_key' => 'clave-publica',
        'services.mailjet.secret_key' => 'clave-secreta-1234',
    ]);
});

it('falla con mensaje claro si faltan las claves', function () {
    config(['services.mailjet.secret_key' => null]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');

    expect($result['status'])->toBe('error')
        ->and($result['source'])->toBe('mailjet')
        ->and($result['error_message'])->toContain('MAILJET_API_KEY_SECRET');
});

it('normaliza campañas con nombre, lista y fecha en hora de Bogotá, usando Basic auth', function () {
    // 2026-11-25 12:40 UTC = 07:40 en Bogotá (así lo muestra Mailjet).
    fakeMailjet([mailjetStat(1, '2026-11-25T12:40:02Z')]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');
    $campana = $result['data']['campanas'][0];

    expect($result['status'])->toBe('ok')
        ->and($campana)->toMatchArray([
            'id' => '1', 'titulo' => 'CONGRESO DIA 1', 'asunto' => 'Asunto 1', 'lista' => 'Base Acoficum',
            'fecha' => '2026-11-25', 'fecha_envio' => '2026-11-25 07:40',
            'procesados' => 100, 'entregados' => 90, 'abiertos' => 30, 'clics' => 6, 'rebotes' => 10, 'bajas' => 2, 'spam' => 1,
        ])
        ->and($result['data']['avisos'])->toBe([]);

    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('clave-publica:clave-secreta-1234')));
    // `campaign` sin FromTS solo devuelve las recientes: hay que mandarlo.
    Http::assertSent(fn ($r) => str_contains($r->url(), '/REST/campaign?') && isset($r['FromTS']));
});

it('una campaña enviada tarde en la noche en Bogotá cuenta en ese día, no en el siguiente UTC', function () {
    // 2026-10-01 02:00 UTC = 2026-09-30 21:00 en Bogotá.
    fakeMailjet([mailjetStat(1, '2026-10-01T02:00:00Z')]);

    $result = app(MailjetService::class)->extract('2026-09-01', '2026-09-30');

    expect($result['data']['campanas'])->toHaveCount(1)
        ->and($result['data']['campanas'][0]['fecha'])->toBe('2026-09-30');
});

it('descarta campañas fuera del rango o sin envíos', function () {
    fakeMailjet([
        mailjetStat(1, '2026-11-25T12:40:02Z'),
        mailjetStat(2, '2024-01-10T12:00:00Z'),
        mailjetStat(3, '2026-11-20T12:00:00Z', 0),
    ]);

    $ids = collect(app(MailjetService::class)->extract('2026-01-01', '2026-11-30')['data']['campanas'])->pluck('id')->all();

    expect($ids)->toBe(['1']);
});

it('guarda los clics por enlace de las campañas recientes, sin los enlaces sin clics', function () {
    fakeMailjet([mailjetStat(1, '2026-11-25T12:40:02Z'), mailjetStat(2, '2026-03-01T12:00:00Z')]);

    $enlaces = app(MailjetService::class)->extract('2026-01-01', '2026-11-30')['data']['enlaces'];

    // La campaña 2 es de hace más de 90 días: no se le piden enlaces.
    expect($enlaces)->toBe([
        ['campana_id' => '1', 'url' => 'https://acoficum.org/congreso?utm_source=mailjet', 'clics_unicos' => 5, 'clics_totales' => 8],
    ]);
    Http::assertSentCount(5);
});

it('si fallan los nombres o los enlaces, la fuente sigue ok y deja un aviso', function () {
    fakeMailjet([mailjetStat(1, '2026-11-25T12:40:02Z')], [
        'api.mailjet.com/v3/REST/campaignoverview*' => Http::response(['ErrorMessage' => 'boom'], 500),
        'api.mailjet.com/v3/REST/statistics/link-click*' => Http::response(['ErrorMessage' => 'boom'], 500),
    ]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['campanas'][0]['titulo'])->toBe('Asunto 1')
        ->and($result['data']['avisos'])->toHaveKeys(['nombres', 'enlaces']);
});

it('avisa cuando la cuenta no tiene campañas (claves de una subcuenta)', function () {
    fakeMailjet([]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['avisos']['campanas'])->toContain('Cuenta principal');
});

it('traduce un 401 a un mensaje accionable sin filtrar la clave secreta', function () {
    fakeMailjet([], [
        'api.mailjet.com/v3/REST/campaignstatistics*' => Http::response(['ErrorMessage' => 'API key authentication/authorization failure'], 401),
    ]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');

    expect($result['status'])->toBe('error')
        ->and($result['error_message'])->toContain('401')
        ->and($result['error_message'])->not->toContain('clave-secreta-1234');
});

it('pagina campaignstatistics hasta que una página viene incompleta', function () {
    Http::swap(new Factory);
    $pagina = fn (int $desde, int $n) => array_map(fn ($i) => mailjetStat($i, '2026-11-25T12:40:02Z', 100, ['ClickedCount' => 0]), range($desde, $desde + $n - 1));
    Http::fake([
        'api.mailjet.com/v3/REST/campaignstatistics*' => Http::sequence()
            ->push(['Data' => $pagina(1, 1000)])
            ->push(['Data' => $pagina(1001, 3)]),
        'api.mailjet.com/*' => Http::response(['Data' => []]),
    ]);

    $result = app(MailjetService::class)->extract('2026-01-01', '2026-11-30');

    expect($result['data']['campanas'])->toHaveCount(1003);
});

function fakeDetalleMailjet(array $overrides = []): void
{
    Http::swap(new Factory);
    Http::fake(array_merge([
        'api.mailjet.com/v3/REST/campaign/77' => Http::response(['Data' => [['ID' => 77, 'NewsLetterID' => 900, 'FromName' => 'ACOFICUM', 'SendStartAt' => '2026-11-25T12:40:02Z']]]),
        'api.mailjet.com/v3/REST/campaigndraft/900/detailcontent' => Http::response(['Data' => [['Html-part' => '<p>Hola</p>', 'Text-part' => 'Hola']]]),
        'api.mailjet.com/v3/REST/campaigndraft/900' => Http::response(['Data' => [['Url' => 'http://xi215.mjt.lu/nl3/abc', 'SenderName' => 'ACOFICUM']]]),
        'api.mailjet.com/v3/REST/statcounters*' => Http::response(['Data' => [
            ['Timeslice' => '2026-11-25T13:00:00Z', 'MessageOpenedCount' => 218, 'MessageClickedCount' => 40, 'EventOpenedCount' => 340],
            ['Timeslice' => '2026-11-25T12:00:00Z', 'MessageOpenedCount' => 324, 'MessageClickedCount' => 10, 'EventOpenedCount' => 396],
        ]]),
        'api.mailjet.com/v3/REST/statistics/link-click*' => Http::response(['Data' => [
            ['URL' => 'https://a.test/uno', 'PositionIndex' => 2, 'ClickedMessagesCount' => 3, 'ClickedEventsCount' => 4],
            ['URL' => 'https://a.test/dos', 'PositionIndex' => 1, 'ClickedMessagesCount' => 9, 'ClickedEventsCount' => 12],
        ]]),
    ], $overrides));
}

it('arma el detalle de una campaña: series en hora de Bogotá con personas únicas, enlaces, html y versión web', function () {
    fakeDetalleMailjet();

    $d = app(MailjetService::class)->getCampaignDetail('77');

    expect($d['remitente'])->toBe('ACOFICUM')
        ->and($d['web_url'])->toBe('http://xi215.mjt.lu/nl3/abc')
        ->and($d['html'])->toBe('<p>Hola</p>')
        // Ordenadas por momento y en hora de Bogotá (12:00 UTC = 07:00); MessageOpenedCount, no EventOpenedCount.
        ->and($d['por_hora'][0])->toBe(['momento' => '2026-11-25 07:00', 'abiertos' => 324, 'clics' => 10])
        ->and($d['enlaces'][0]['url'])->toBe('https://a.test/dos')
        ->and($d['avisos'])->toBe([]);

    // La serie por hora se pide desde la hora del envío y por 72 h (Mailjet no acepta ventanas mucho mayores).
    Http::assertSent(fn ($r) => str_contains($r->url(), 'statcounters') && $r['CounterResolution'] === 'Hour'
        && $r['FromTS'] === '2026-11-25T12:00:00+00:00' && $r['ToTS'] === '2026-11-28T12:00:00+00:00');
});

it('si falla una parte del detalle, el resto sigue y queda el aviso', function () {
    fakeDetalleMailjet(['api.mailjet.com/v3/REST/campaigndraft/900/detailcontent' => Http::response([], 500)]);

    $d = app(MailjetService::class)->getCampaignDetail('77');

    expect($d['html'])->toBeNull()
        ->and($d['por_hora'])->toHaveCount(2)
        ->and($d['avisos'])->toHaveKey('contenido');
});

it('no acepta una versión web que no sea http(s)', function () {
    fakeDetalleMailjet(['api.mailjet.com/v3/REST/campaigndraft/900' => Http::response(['Data' => [['Url' => 'javascript:alert(1)']]])]);

    expect(app(MailjetService::class)->getCampaignDetail('77')['web_url'])->toBeNull();
});
