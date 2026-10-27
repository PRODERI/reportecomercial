{{-- Tabla estilo Administrador de anuncios de Meta. Recibe $tabla (ver App\Support\FacebookCampaignTable). --}}
@php
    $dinero = fn ($v) => $v === null ? '—' : '$'.number_format($v, 0, ',', '.');
    $num = fn ($v) => $v === null || (float) $v === 0.0 ? '—' : number_format($v, 0, ',', '.');
    $fecha = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->translatedFormat('j M Y') : 'Continua';
    $presupuesto = fn (array $f) => $f['presupuesto_diario'] !== null
        ? [$dinero($f['presupuesto_diario']), 'Diario']
        : ($f['presupuesto_total'] !== null ? [$dinero($f['presupuesto_total']), 'Total'] : ['—', null]);
    $th = 'whitespace-nowrap px-3 py-2 text-right font-medium';
    $td = 'whitespace-nowrap px-3 py-2 text-right';
@endphp

<div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
    <table class="w-full text-sm">
        <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
            <tr>
                <th class="sticky left-0 z-10 whitespace-nowrap bg-neutral-50 px-3 py-2 font-medium dark:bg-neutral-800">Campaña</th>
                <th class="whitespace-nowrap px-3 py-2 font-medium">Configuración de atribución</th>
                <th class="{{ $th }}">Resultados</th>
                <th class="{{ $th }}">Costo por resultado</th>
                <th class="{{ $th }}">Presupuesto</th>
                <th class="{{ $th }}">Monto gastado</th>
                <th class="{{ $th }}">Impresiones</th>
                <th class="{{ $th }}">Alcance</th>
                <th class="{{ $th }}">Finalización</th>
                <th class="whitespace-nowrap px-3 py-2 font-medium">Estrategia de puja</th>
                <th class="{{ $th }}">Visitas a la página de destino</th>
                <th class="{{ $th }}">Costo por visita</th>
                <th class="{{ $th }}">Clics en el enlace</th>
                <th class="{{ $th }}">CTR (enlace)</th>
                <th class="{{ $th }}">Clientes potenciales</th>
                <th class="{{ $th }}">Costo por cliente potencial</th>
                @foreach ($tabla['personalizadas'] as $nombre)
                    <th class="{{ $th }}">{{ $nombre }}</th>
                    <th class="{{ $th }}">Costo por {{ $nombre }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($tabla['filas'] as $f)
                @php [$presValor, $presTipo] = $presupuesto($f); @endphp
                <tr wire:key="ads-{{ $loop->index }}-{{ $f['campana'] }}" class="border-t border-neutral-200 dark:border-neutral-700">
                    <td class="sticky left-0 z-10 bg-white px-3 py-2 font-medium dark:bg-neutral-900">{{ $f['campana'] !== '' ? $f['campana'] : '(sin nombre)' }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-zinc-600 dark:text-zinc-300">{{ $f['atribucion'] ?? '—' }}</td>
                    <td class="{{ $td }}">{{ $num($f['resultados']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($f['costo_por_resultado']) }}</td>
                    <td class="{{ $td }}">{{ $presValor }}@if ($presTipo)<span class="block text-xs text-zinc-500">{{ $presTipo }}</span>@endif</td>
                    <td class="{{ $td }} text-amber-600">{{ $dinero($f['gasto']) }}</td>
                    <td class="{{ $td }}">{{ $num($f['impresiones']) }}</td>
                    <td class="{{ $td }}">{{ $num($f['alcance']) }}</td>
                    <td class="{{ $td }}">{{ $fecha($f['fin']) }}</td>
                    <td class="whitespace-nowrap px-3 py-2">{{ $f['puja'] ?? '—' }}</td>
                    <td class="{{ $td }}">{{ $num($f['visitas_pagina']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($f['costo_por_visita']) }}</td>
                    <td class="{{ $td }}">{{ $num($f['clics_enlace']) }}</td>
                    <td class="{{ $td }}">{{ $f['ctr_enlace'] === null ? '—' : number_format($f['ctr_enlace'], 2, ',', '.').'%' }}</td>
                    <td class="{{ $td }}">{{ $num($f['leads']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($f['costo_por_lead']) }}</td>
                    @foreach ($tabla['personalizadas'] as $id => $nombre)
                        <td class="{{ $td }}">{{ $num($f['personalizadas'][$id]['cantidad']) }}</td>
                        <td class="{{ $td }}">{{ $dinero($f['personalizadas'][$id]['costo']) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 16 + count($tabla['personalizadas']) * 2 }}" class="px-3 py-6 text-center text-zinc-500">Sin campañas en el rango seleccionado.</td>
                </tr>
            @endforelse
        </tbody>
        @if ($tabla['filas'])
            @php $t = $tabla['totales']; @endphp
            <tfoot class="border-t-2 border-neutral-300 bg-neutral-50 font-medium dark:border-neutral-600 dark:bg-neutral-800">
                <tr>
                    <td class="sticky left-0 z-10 bg-neutral-50 px-3 py-2 dark:bg-neutral-800">Total de {{ count($tabla['filas']) }} campañas</td>
                    <td></td>
                    <td class="{{ $td }}">{{ $num($t['resultados']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($t['costo_por_resultado']) }}</td>
                    <td></td>
                    <td class="{{ $td }}">{{ $dinero($t['gasto']) }}</td>
                    <td class="{{ $td }}">{{ $num($t['impresiones']) }}</td>
                    <td class="{{ $td }}">{{ $num($t['alcance']) }}</td>
                    <td></td>
                    <td></td>
                    <td class="{{ $td }}">{{ $num($t['visitas_pagina']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($t['costo_por_visita']) }}</td>
                    <td class="{{ $td }}">{{ $num($t['clics_enlace']) }}</td>
                    <td class="{{ $td }}">{{ $t['ctr_enlace'] === null ? '—' : number_format($t['ctr_enlace'], 2, ',', '.').'%' }}</td>
                    <td class="{{ $td }}">{{ $num($t['leads']) }}</td>
                    <td class="{{ $td }}">{{ $dinero($t['costo_por_lead']) }}</td>
                    @foreach ($tabla['personalizadas'] as $id => $nombre)
                        <td class="{{ $td }}">{{ $num($t['personalizadas'][$id]['cantidad']) }}</td>
                        <td class="{{ $td }}">{{ $dinero($t['personalizadas'][$id]['costo']) }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</div>
<flux:text class="mt-2 text-xs text-zinc-500">
    Mismas columnas que el Administrador de anuncios de Meta, sumadas sobre el rango elegido. <strong>Resultados</strong> sigue el objetivo de cada campaña: visitas a la página en las de tráfico, clientes potenciales en las de leads y conversaciones de mensajes en el resto. Atribución, presupuesto, finalización y puja son el estado actual en Meta (un "—" en presupuesto o puja indica que se define en el conjunto de anuncios o no está configurado); "Continua" significa sin fecha de fin. Las columnas de conversiones personalizadas aparecen solo si sumaron algo en el rango.
</flux:text>
