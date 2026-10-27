<?php

use App\Support\FacebookCampaignTable;

it('builds one row per campaign with meta-style results, custom conversions and totals', function () {
    $filas = collect([
        ['fecha' => '2026-08-01', 'campana_id' => '1', 'campana' => 'Tráfico', 'gasto' => 100.0, 'impresiones' => 1000, 'alcance' => 800, 'clics_enlace' => 50, 'visitas_pagina' => 40.0, 'mensajes' => 0.0, 'leads' => 2.0, 'personalizadas' => ['777' => 4.0]],
        ['fecha' => '2026-08-02', 'campana_id' => '1', 'campana' => 'Tráfico', 'gasto' => 100.0, 'impresiones' => 1000, 'alcance' => 800, 'clics_enlace' => 50, 'visitas_pagina' => 40.0, 'mensajes' => 0.0, 'leads' => 0.0, 'personalizadas' => []],
        ['fecha' => '2026-08-01', 'campana_id' => '2', 'campana' => 'Mensajes', 'gasto' => 50.0, 'impresiones' => 500, 'alcance' => 400, 'clics_enlace' => 10, 'visitas_pagina' => 0.0, 'mensajes' => 5.0, 'leads' => 0.0, 'personalizadas' => []],
    ]);

    $payload = [
        'campanas_info' => [
            '1' => ['objetivo' => 'OUTCOME_TRAFFIC', 'estado' => 'ACTIVE', 'presupuesto_diario' => 19000.0, 'presupuesto_total' => null, 'fin' => null, 'puja' => null],
            '2' => ['objetivo' => 'OUTCOME_ENGAGEMENT', 'estado' => 'PAUSED', 'presupuesto_diario' => null, 'presupuesto_total' => null, 'fin' => '2026-08-11', 'puja' => null],
        ],
        'adsets_info' => ['1' => ['atribucion' => '7 días tras clic', 'puja' => 'LOWEST_COST_WITHOUT_CAP']],
        'conversiones_personalizadas' => ['777' => 'Clic Pagar Premium'],
    ];

    $tabla = FacebookCampaignTable::build($filas, $payload);
    [$trafico, $mensajes] = $tabla['filas']; // ordenadas por gasto desc

    expect($trafico['campana'])->toBe('Tráfico')
        ->and($trafico['resultados'])->toBe(80.0)            // visitas, no mensajes
        ->and($trafico['costo_por_resultado'])->toBe(3.0)    // round(200 / 80)
        ->and($trafico['atribucion'])->toBe('7 días tras clic')
        ->and($trafico['puja'])->toBe('Volumen más alto')
        ->and($trafico['ctr_enlace'])->toBe(5.0)
        ->and($trafico['personalizadas']['777']['cantidad'])->toBe(4.0)
        ->and($mensajes['resultados'])->toBe(5.0)            // mensajes
        ->and($mensajes['costo_por_visita'])->toBeNull()
        ->and($tabla['personalizadas'])->toBe(['777' => 'Clic Pagar Premium'])
        ->and($tabla['totales']['gasto'])->toBe(250.0)
        ->and($tabla['totales']['resultados'])->toBe(85.0)   // suma de los de cada campaña
        ->and($tabla['totales']['costo_por_lead'])->toBe(125.0);
});

it('builds one row per ad using the objective of its campaign', function () {
    $filas = collect([
        ['fecha' => '2026-10-01', 'anuncio_id' => 'a1', 'anuncio' => 'Video 1', 'conjunto' => 'Conjunto X', 'campana_id' => '1', 'campana' => 'Tráfico', 'gasto' => 60.0, 'impresiones' => 600, 'alcance' => 500, 'clics_enlace' => 30, 'visitas_pagina' => 20.0, 'mensajes' => 1.0, 'leads' => 0.0],
        ['fecha' => '2026-10-02', 'anuncio_id' => 'a1', 'anuncio' => 'Video 1', 'conjunto' => 'Conjunto X', 'campana_id' => '1', 'campana' => 'Tráfico', 'gasto' => 40.0, 'impresiones' => 400, 'alcance' => 300, 'clics_enlace' => 20, 'visitas_pagina' => 10.0, 'mensajes' => 0.0, 'leads' => 0.0],
        ['fecha' => '2026-10-01', 'anuncio_id' => 'a2', 'anuncio' => 'Video 2', 'conjunto' => 'Conjunto X', 'campana_id' => '1', 'campana' => 'Tráfico', 'gasto' => 10.0, 'impresiones' => 100, 'alcance' => 90, 'clics_enlace' => 0, 'visitas_pagina' => 0.0, 'mensajes' => 0.0, 'leads' => 0.0],
    ]);

    $tabla = FacebookCampaignTable::buildAnuncios($filas, [
        'campanas_info' => ['1' => ['objetivo' => 'OUTCOME_TRAFFIC']],
        'anuncios_estado' => ['a1' => 'ACTIVE'],
    ]);

    expect($tabla['filas'])->toHaveCount(2)
        ->and($tabla['filas'][0]['anuncio'])->toBe('Video 1')   // mayor gasto primero
        ->and($tabla['filas'][0]['estado'])->toBe('ACTIVE')
        ->and($tabla['filas'][0]['resultados'])->toBe(30.0)     // visitas (campaña de tráfico)
        ->and($tabla['filas'][0]['costo_por_resultado'])->toBe(3.0)
        ->and($tabla['filas'][1]['estado'])->toBeNull()
        ->and($tabla['totales']['gasto'])->toBe(110.0)
        ->and($tabla['totales']['resultados'])->toBe(30.0);
});

it('returns an empty table without rows', function () {
    $tabla = FacebookCampaignTable::build(collect(), []);

    expect($tabla['filas'])->toBe([])->and($tabla['personalizadas'])->toBe([]);
});
