<?php

use App\Livewire\Dashboard\Mailjet\Campana;
use App\Models\DataSnapshot;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Cache::flush();

    config(['services.mailjet.api_key' => 'k', 'services.mailjet.secret_key' => 's']);

    $base = ['asunto' => 'Asunto', 'lista' => 'Base A', 'fecha' => '2026-11-25', 'fecha_envio' => '2026-11-25 07:40',
        'rebotes' => 0, 'rebotes_duros' => 0, 'rebotes_suaves' => 0, 'bloqueados' => 0, 'spam' => 0, 'bajas' => 0];

    DataSnapshot::create([
        'source' => 'mailjet', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['campanas' => [
            array_merge($base, ['id' => '77', 'titulo' => 'CONGRESO DIA 2', 'procesados' => 1000, 'entregados' => 1000, 'abiertos' => 300, 'clics' => 30]),
            array_merge($base, ['id' => '78', 'titulo' => 'Otra', 'procesados' => 1000, 'entregados' => 1000, 'abiertos' => 100, 'clics' => 10]),
        ], 'enlaces' => [], 'avisos' => []],
    ]);

    // 10 horas: 50% de las aperturas en la 1.ª hora, 80% acumulado en la 3.ª.
    $horas = collect([50, 20, 10, 5, 5, 4, 3, 1, 1, 1])->map(fn ($n, $i) => [
        'Timeslice' => sprintf('2026-11-25T%02d:00:00Z', 12 + $i), 'MessageOpenedCount' => $n, 'MessageClickedCount' => 1,
    ])->all();

    Http::swap(new Factory);
    Http::fake([
        'api.mailjet.com/v3/REST/campaign/77' => Http::response(['Data' => [['ID' => 77, 'NewsLetterID' => 900, 'FromName' => 'ACOFICUM', 'SendStartAt' => '2026-11-25T12:40:02Z']]]),
        'api.mailjet.com/v3/REST/campaigndraft/900/detailcontent' => Http::response(['Data' => [['Html-part' => '<p>Hola "mundo"</p>']]]),
        'api.mailjet.com/v3/REST/campaigndraft/900' => Http::response(['Data' => [['Url' => 'http://xi215.mjt.lu/nl3/abc']]]),
        'api.mailjet.com/v3/REST/statcounters*' => Http::response(['Data' => $horas]),
        'api.mailjet.com/v3/REST/statistics/link-click*' => Http::response(['Data' => [
            ['URL' => 'https://acoficum.org/congreso', 'PositionIndex' => 1, 'ClickedMessagesCount' => 20, 'ClickedEventsCount' => 25],
        ]]),
    ]);
});

it('returns 404 for a campaign that is not in the snapshot', function () {
    $this->get(route('mailjet.campana', '999'))->assertNotFound();
});

it('shows the funnel, the comparison with the average and the live detail', function () {
    $this->get(route('mailjet.campana', '77'))
        ->assertOk()
        ->assertSee('CONGRESO DIA 2')
        ->assertSee('Embudo de la campaña')
        // Apertura 30% vs promedio (400/2000 = 20%): +10 pts.
        ->assertSee('+10,0 pts', false)
        ->assertSee('https://acoficum.org/congreso')
        ->assertSee('Ver el correo en el navegador');
});

it('renders the email preview in a sandboxed iframe, escaped', function () {
    $this->get(route('mailjet.campana', '77'))
        ->assertSee('<iframe sandbox', false)
        ->assertSee('srcdoc="&lt;p&gt;Hola &quot;mundo&quot;&lt;/p&gt;"', false);
});

it('computes how many hours it took to reach 80% of the opens', function () {
    expect(Livewire::test(Campana::class, ['campana' => '77'])->instance()->horasHastaRespuesta())->toBe(3);
});

it('caches the live detail between visits', function () {
    Livewire::test(Campana::class, ['campana' => '77']);
    $llamadas = count(Http::recorded());

    Livewire::test(Campana::class, ['campana' => '77']);

    expect(count(Http::recorded()))->toBe($llamadas);
});

it('still shows the snapshot funnel when Mailjet does not answer', function () {
    Http::swap(new Factory);
    Http::fake(['api.mailjet.com/*' => Http::response([], 500)]);

    $this->get(route('mailjet.campana', '77'))
        ->assertOk()
        ->assertSee('Embudo de la campaña')
        ->assertSee('No se pudo consultar el detalle en Mailjet');
});

it('links each campaign row of the list to its detail', function () {
    $this->get(route('mailjet.campanas'))->assertSee(route('mailjet.campana', '77'));
});
