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

it('returns an empty table without rows', function () {
    $tabla = FacebookCampaignTable::build(collect(), []);

    expect($tabla['filas'])->toBe([])->and($tabla['personalizadas'])->toBe([]);
});
