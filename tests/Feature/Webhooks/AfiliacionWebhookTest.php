<?php

use App\Models\Afiliacion;
use App\Support\IdentityHash;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    config(['afiliaciones.webhook_token' => 'secreto-de-prueba']);
});

/** Cuerpo tal como lo manda el add-on Webhooks de Gravity Forms con "Todos los campos". */
function entradaGravity(array $cambios = []): array
{
    // array_replace y no array_merge: este último renumera las claves numéricas.
    return array_replace([
        'id' => '4321',
        'form_id' => '8',
        'date_created' => '2026-12-10 15:04:05',
        'source_url' => 'https://acoficum.org/afiliacion/',
        'ip' => '203.0.113.10',
        '1' => ' Ana María ',
        '22' => 'Pérez Gómez',
        '3' => '1.020.304.050',
        '16' => 'Ana.Perez@Ejemplo.test',
        '30' => 'Colombia',
        '28' => 'Bogotá',
        '29' => 'Calle 1 # 2-3',
        '4' => '+57 300 000 0000',
        '11' => 'Empresa de Prueba SAS',
        '5' => 'Oficial de Cumplimiento',
        '26' => '',
        '23' => '',
        '24' => 'https://acoficum.org/wp-content/uploads/gravity_forms/8/foto.jpg',
        '20.1' => 'Autorizo',
        '25.1' => 'Acepto',
        '21.1' => 'Acepto',
    ], $cambios);
}

function enviarWebhook(array $cuerpo, ?string $token = 'secreto-de-prueba')
{
    return test()->postJson('/api/webhooks/afiliaciones', $cuerpo, $token ? ['X-Webhook-Token' => $token] : []);
}

it('guarda la afiliación mapeando los campos del formulario 8', function () {
    enviarWebhook(entradaGravity())->assertCreated();

    $a = Afiliacion::sole();

    expect($a->gf_entry_id)->toBe(4321)
        ->and($a->gf_form_id)->toBe(8)
        ->and($a->origen)->toBe('webhook')
        ->and($a->nombres)->toBe('Ana María')
        ->and($a->apellidos)->toBe('Pérez Gómez')
        ->and($a->cedula)->toBe('1.020.304.050')
        ->and($a->email)->toBe('ana.perez@ejemplo.test')
        ->and($a->pais)->toBe('Colombia')
        ->and($a->ciudad)->toBe('Bogotá')
        ->and($a->cargo)->toBe('Oficial de Cumplimiento')
        ->and($a->observaciones)->toBeNull()
        ->and($a->hoja_vida_url)->toBeNull()
        ->and($a->foto_url)->toEndWith('foto.jpg')
        ->and($a->autoriza_publicacion)->toBeTrue()
        ->and($a->acepta_politica_datos)->toBeTrue()
        ->and($a->acepta_condiciones)->toBeTrue()
        ->and($a->document_hash)->toBe(IdentityHash::document('1020304050'))
        ->and($a->email_hash)->toBe(IdentityHash::email('ana.perez@ejemplo.test'))
        ->and($a->enviado_at->utc()->toDateTimeString())->toBe('2026-12-10 15:04:05')
        ->and($a->payload['ip'])->toBe('203.0.113.10');
});

it('acepta el formato form-urlencoded, donde PHP convierte 20.1 en 20_1', function () {
    $cuerpo = entradaGravity();
    unset($cuerpo['20.1'], $cuerpo['25.1'], $cuerpo['21.1']);
    $cuerpo += ['20_1' => 'Autorizo', '25_1' => 'Acepto', '21_1' => 'Acepto'];

    $this->post('/api/webhooks/afiliaciones', $cuerpo, ['X-Webhook-Token' => 'secreto-de-prueba', 'Accept' => 'application/json'])
        ->assertCreated();

    expect(Afiliacion::sole())
        ->autoriza_publicacion->toBeTrue()
        ->acepta_condiciones->toBeTrue();
});

it('deja la casilla en falso si no viene marcada', function () {
    enviarWebhook(entradaGravity(['20.1' => '']))->assertCreated();

    expect(Afiliacion::sole()->autoriza_publicacion)->toBeFalse();
});

it('no duplica si Gravity Forms reintenta la misma entrada', function () {
    enviarWebhook(entradaGravity())->assertCreated();
    enviarWebhook(entradaGravity(['5' => 'Gerente']))->assertOk();

    expect(Afiliacion::count())->toBe(1)
        ->and(Afiliacion::sole())
        ->cargo->toBe('Gerente')
        ->envios->toBe(1);
});

it('fusiona un nuevo envío de la misma persona en vez de duplicarla', function () {
    enviarWebhook(entradaGravity())->assertCreated();
    enviarWebhook(entradaGravity([
        'id' => '5000',
        'date_created' => '2026-12-20 10:00:00',
        '3' => '1020304050',          // misma cédula, escrita distinto
        '16' => 'otro@ejemplo.test',  // correo nuevo
        '5' => 'Gerente',
    ]))->assertOk()->assertJson(['nueva' => false]);

    $a = Afiliacion::sole();

    expect($a->envios)->toBe(2)
        ->and($a->enviado_at->utc()->toDateTimeString())->toBe('2026-12-10 15:04:05')
        ->and($a->ultimo_envio_at->utc()->toDateTimeString())->toBe('2026-12-20 10:00:00')
        ->and($a->cargo)->toBe('Gerente')
        ->and($a->email)->toBe('otro@ejemplo.test')
        ->and($a->gf_entry_id)->toBe(5000);
});

it('reconoce a la persona por el correo si cambió la cédula', function () {
    enviarWebhook(entradaGravity())->assertCreated();
    enviarWebhook(entradaGravity(['id' => '5000', '3' => '99999999']))->assertOk();

    expect(Afiliacion::count())->toBe(1)
        ->and(Afiliacion::sole()->envios)->toBe(2);
});

it('un envío más antiguo no pisa los datos del más reciente', function () {
    enviarWebhook(entradaGravity(['date_created' => '2026-12-20 10:00:00', '5' => 'Gerente']))->assertCreated();
    enviarWebhook(entradaGravity(['id' => '1', 'date_created' => '2026-01-01 10:00:00', '5' => 'Analista']))->assertOk();

    $a = Afiliacion::sole();

    expect($a->cargo)->toBe('Gerente')
        ->and($a->enviado_at->utc()->toDateTimeString())->toBe('2026-01-01 10:00:00');
});

it('la base de datos impide dos filas de la misma persona', function () {
    enviarWebhook(entradaGravity())->assertCreated();
    $existente = Afiliacion::sole();

    expect(fn () => Afiliacion::create(['persona_key' => $existente->persona_key, 'origen' => 'webhook']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('acepta la clave en la cabecera Authorization: Bearer', function () {
    $this->postJson('/api/webhooks/afiliaciones', entradaGravity(), ['Authorization' => 'Bearer secreto-de-prueba'])
        ->assertCreated();
});

it('rechaza sin token o con token incorrecto', function () {
    enviarWebhook(entradaGravity(), null)->assertUnauthorized();
    enviarWebhook(entradaGravity(), 'otro')->assertUnauthorized();

    expect(Afiliacion::count())->toBe(0);
});

it('rechaza todo si no hay token configurado', function () {
    config(['afiliaciones.webhook_token' => null]);

    enviarWebhook(entradaGravity(), '')->assertUnauthorized();
});

it('rechaza entradas de otro formulario', function () {
    enviarWebhook(entradaGravity(['form_id' => '3']))->assertUnprocessable();

    expect(Afiliacion::count())->toBe(0);
});

it('rechaza entradas sin cédula ni correo', function () {
    enviarWebhook(entradaGravity(['3' => '', '16' => '']))->assertUnprocessable();
});

it('no expone el payload crudo al serializar el modelo', function () {
    enviarWebhook(entradaGravity());

    expect(Afiliacion::sole()->toArray())->not->toHaveKey('payload');
});
