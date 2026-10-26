<?php

use App\Support\SellerPerformance;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-10-26');
    config(['embudo.dias_dormido' => 15]);

    $this->leads = [
        ['id' => 1, 'vendedor_id' => 1, 'etapa_codigo' => 'won', 'etapa' => 'GANADO', 'valor' => 100.0, 'origen_id' => 'WEB', 'fecha_creacion' => '2026-10-01', 'fecha_actualizacion' => '2026-10-10', 'fecha_cierre' => '2026-10-10'],
        ['id' => 2, 'vendedor_id' => 1, 'etapa_codigo' => 'bandeja-entrada', 'etapa' => 'BANDEJA', 'valor' => 50.0, 'origen_id' => 'WEB', 'fecha_creacion' => '2026-10-02', 'fecha_actualizacion' => '2026-10-02', 'fecha_cierre' => null],
        ['id' => 3, 'vendedor_id' => 1, 'etapa_codigo' => 'en-gestion', 'etapa' => 'EN GESTIÓN', 'valor' => 0.0, 'origen_id' => null, 'fecha_creacion' => '2026-10-20', 'fecha_actualizacion' => '2026-10-25', 'fecha_cierre' => null],
        ['id' => 4, 'vendedor_id' => 2, 'etapa_codigo' => 're-marketing', 'etapa' => 'RE-MARKETING', 'valor' => 0.0, 'origen_id' => 'WEB', 'fecha_creacion' => '2026-10-05', 'fecha_actualizacion' => '2026-10-05', 'fecha_cierre' => null],
        ['id' => 5, 'vendedor_id' => null, 'etapa_codigo' => 'etapa-nueva', 'etapa' => 'NUEVA', 'valor' => 0.0, 'origen_id' => null, 'fecha_creacion' => '2026-09-01', 'fecha_actualizacion' => '2026-09-01', 'fecha_cierre' => null],
    ];
    $this->ganadas = [
        ['id' => 1, 'vendedor_id' => 1, 'valor' => 100.0, 'fecha_creacion' => '2026-10-01', 'fecha_cierre' => '2026-10-10', 'fecha_venta' => '2026-10-12'],
        ['id' => 9, 'vendedor_id' => 2, 'valor' => 300.0, 'fecha_creacion' => '2026-09-01', 'fecha_cierre' => '2026-09-11', 'fecha_venta' => null],
    ];
});

afterEach(fn () => Carbon::setTestNow());

it('builds one row per seller from the data, including unassigned leads', function () {
    $filas = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2026-10-01', '2026-10-31');

    // PHP convierte las claves numéricas ('1') a int en los arrays; se compara como texto.
    expect($filas->keys()->map(fn ($k) => (string) $k)->all())->toEqualCanonicalizing(['1', '2', SellerPerformance::SIN_ASIGNAR]);
});

it('computes funnel, conversion and portfolio metrics for a seller', function () {
    $f = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2026-10-01', '2026-10-31')['1'];

    expect($f['creados'])->toBe(3)
        ->and($f['ganados_cohorte'])->toBe(1)
        ->and($f['conversion'])->toBe(33.3)
        ->and($f['abiertos'])->toBe(2)
        ->and($f['sin_gestionar'])->toBe(1)
        ->and($f['pct_sin_gestionar'])->toBe(50.0)
        ->and($f['pipeline_valor'])->toBe(50.0)
        ->and($f['dormidos'])->toBe(1)
        ->and($f['por_etapa'])->toMatchArray(['won' => 1, 'bandeja-entrada' => 1, 'en-gestion' => 1]);
});

it('computes sales metrics by fecha_venta with fecha_cierre as fallback', function () {
    $filas = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2026-10-01', '2026-10-31');

    expect($filas['1']['ingreso'])->toBe(100.0)->and($filas['1']['tiempo_cierre'])->toBe(9.0);
    // Vendedor 2: sin fecha_venta, la venta del 11-sep queda fuera del rango de octubre.
    expect($filas['2']['ventas'])->toBe(0);

    $septiembre = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2026-09-01', '2026-09-30');
    expect($septiembre['2']['ingreso'])->toBe(300.0);
});

it('always lists configured stages (even empty, like lost) and appends unknown ones', function () {
    $etapas = (new SellerPerformance)->etapas($this->leads);

    expect(array_keys($etapas))->toBe([
        'bandeja-entrada', 'en-gestion', 'seguimiento-propuesta', 'pendiente-pago',
        're-marketing', 'afiliacion-gratuita', 'won', 'lost', 'etapa-nueva',
    ]);
    // Etapa sin leads: usa la etiqueta de respaldo; con leads: el nombre del CRM.
    expect($etapas['lost'])->toBe('Cerrado Perdido')->and($etapas['en-gestion'])->toBe('EN GESTIÓN');
});

it('computes lost leads and loss rate over closed leads', function () {
    $leads = [
        ...$this->leads,
        ['id' => 6, 'vendedor_id' => 1, 'etapa_codigo' => 'lost', 'etapa' => 'PERDIDO', 'valor' => 0.0, 'origen_id' => 'WEB', 'fecha_creacion' => '2026-10-03', 'fecha_actualizacion' => '2026-10-04', 'fecha_cierre' => '2026-10-04'],
    ];

    $f = (new SellerPerformance)->porVendedor($leads, $this->ganadas, '2026-10-01', '2026-10-31')['1'];

    // 1 ganado + 1 perdido entre los creados en el rango => 50% de pérdida sobre cerrados.
    expect($f['perdidos'])->toBe(1)->and($f['tasa_perdida'])->toBe(50.0);

    $sinPerdidos = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2026-10-01', '2026-10-31')['2'];
    expect($sinPerdidos['perdidos'])->toBe(0)->and($sinPerdidos['tasa_perdida'])->toBeNull();
});

it('avoids dividing by zero for sellers with no leads in range', function () {
    $f = (new SellerPerformance)->porVendedor($this->leads, $this->ganadas, '2025-01-01', '2025-01-31')['1'];

    expect($f['creados'])->toBe(0)->and($f['conversion'])->toBeNull();
});
