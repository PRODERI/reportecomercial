@php
    $esProderi = str_ends_with($source, '_proderi');
    $columnas = [
        'campana' => 'Campaña',
        'inversion' => 'Inversión',
        'alcance' => 'Alcance',
        'impresiones' => 'Impresiones',
        'clics' => 'Clics',
        'ctr' => 'CTR',
        'cpc' => 'CPC',
        'cpm' => 'CPM',
        'frecuencia' => 'Frecuencia',
        'resultados' => 'Resultados',
        'costo_por_resultado' => 'Costo/Resultado',
    ];
    $s = $this->seleccion;
    $kpiCards = [
        ['Inversión', '$'.number_format($s['inversion'], 0, ',', '.'), 'text-amber-600'],
        ['Alcance', number_format($s['alcance'], 0, ',', '.'), ''],
        ['Impresiones', number_format($s['impresiones'], 0, ',', '.'), ''],
        ['Frecuencia', number_format($s['frecuencia'], 2, ',', '.'), ''],
        ['Clics', number_format($s['clics'], 0, ',', '.'), ''],
        ['CTR', number_format($s['ctr'], 2).'%', ''],
        ['CPC', '$'.number_format($s['cpc'], 0, ',', '.'), ''],
        ['CPM', '$'.number_format($s['cpm'], 0, ',', '.'), ''],
        ['Resultados', number_format($s['resultados'], 0, ',', '.'), ''],
        ['Costo por Resultado', '$'.number_format($s['costo_por_resultado'], 0, ',', '.'), ''],
    ];
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook Ads — Campañas{{ $esProderi ? ' · Proderi' : '' }}</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }}
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Facebook Ads. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @elseif ($snapshot->status === 'error')
        <flux:callout icon="exclamation-triangle" color="red" heading="Error en la última actualización">
            {{ $snapshot->error_message }}
        </flux:callout>
    @else
        <div class="flex flex-wrap items-end gap-3">
            <flux:field class="w-48">
                <flux:label>Ver</flux:label>
                <flux:select wire:model.live="preset">
                    <option value="todo">Todo el período</option>
                    <option value="mes_actual">Mes actual</option>
                    <option value="mes_anterior">Mes anterior</option>
                    <option value="ultimos_7">Últimos 7 días</option>
                    <option value="ultimos_30">Últimos 30 días</option>
                </flux:select>
            </flux:field>
            <flux:field class="w-40">
                <flux:label>Desde</flux:label>
                <flux:input type="date" wire:model.live="desde" />
            </flux:field>
            <flux:field class="w-40">
                <flux:label>Hasta</flux:label>
                <flux:input type="date" wire:model.live="hasta" />
            </flux:field>
        </div>

        {{-- 1. Ranking de campañas --}}
        <div>
            <flux:heading size="lg">1. Todas las campañas</flux:heading>
            <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            @foreach ($columnas as $clave => $etiqueta)
                                <th class="whitespace-nowrap px-3 py-2 {{ $clave === 'campana' ? '' : 'text-right' }}">
                                    <button type="button" wire:click="ordenarPor('{{ $clave }}')" class="font-medium hover:text-zinc-900 dark:hover:text-white">
                                        {{ $etiqueta }}@if ($orden === $clave) {{ $direccion === 'asc' ? '▲' : '▼' }}@endif
                                    </button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->ranking as $fila)
                            <tr wire:key="camp-{{ $loop->index }}-{{ $fila['campana'] }}"
                                class="cursor-pointer border-t border-neutral-200 hover:bg-neutral-50 dark:border-neutral-700 dark:hover:bg-neutral-800 {{ $campana === $fila['campana'] ? 'bg-amber-50 dark:bg-amber-950/30' : '' }}"
                                wire:click="verCampana(@js($fila['campana']))">
                                <td class="px-3 py-2 font-medium">{{ $fila['campana'] !== '' ? $fila['campana'] : '(sin nombre)' }}</td>
                                <td class="px-3 py-2 text-right text-amber-600">${{ number_format($fila['inversion'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['alcance'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['impresiones'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['clics'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['ctr'], 2) }}%</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['cpc'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['cpm'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['frecuencia'], 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['resultados'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['costo_por_resultado'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columnas) }}" class="px-3 py-6 text-center text-zinc-500">Sin campañas con actividad en el rango seleccionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Una fila por campaña con actividad en el rango. Haz clic en un encabezado para ordenar y en una fila para ver esa campaña en detalle abajo. CTR: % de impresiones que terminaron en clic. CPC: costo por clic. CPM: costo por 1.000 impresiones. Frecuencia: veces promedio que cada persona vio el anuncio (impresiones ÷ alcance). Costo/Resultado: inversión ÷ resultados; compara campañas con ese valor, no solo con la inversión.
            </flux:text>
        </div>

        {{-- 2. Detalle individual --}}
        <div>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <flux:heading size="lg">2. Detalle {{ $campana === '' ? 'del total de campañas' : 'de la campaña' }}</flux:heading>
                <flux:field class="w-full sm:w-96">
                    <flux:label>Campaña</flux:label>
                    <flux:select wire:model.live="campana">
                        <option value="">Todas (total)</option>
                        @foreach ($this->campanasDisponibles as $nombre)
                            <option value="{{ $nombre }}">{{ $nombre }}</option>
                        @endforeach
                    </flux:select>
                </flux:field>
            </div>

            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($kpiCards as [$etiqueta, $valor, $clase])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg" class="{{ $clase }}">{{ $valor }}</flux:heading>
                    </div>
                @endforeach
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Métricas de la campaña elegida (o del total de la cuenta) dentro del rango. Se calculan desde los totales, no promediando días, así que son comparables con la tabla de arriba.
            </flux:text>

            <div class="mt-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="md">Inversión y resultados por día</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="fb-campanas-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las barras son lo invertido cada día y la línea los resultados obtenidos. Si la inversión sube y los resultados no, el costo por resultado se está encareciendo.
                </flux:text>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (serie) => {
        const canvas = document.getElementById('fb-campanas-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            data: {
                labels: serie.map(d => d.fecha),
                datasets: [
                    {
                        type: 'bar',
                        label: 'Inversión',
                        data: serie.map(d => d.gasto),
                        backgroundColor: 'rgba(212,160,23,0.5)',
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Resultados',
                        data: serie.map(d => d.resultados),
                        borderColor: '#1e3a5f',
                        backgroundColor: '#1e3a5f',
                        tension: 0.3,
                        pointRadius: 2,
                        yAxisID: 'y1',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { position: 'left', beginAtZero: true },
                    y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
                },
            },
        });
    };

    render(@js($this->serieDiaria()));
    $wire.on('fb-campanas-chart-update', ({ serie }) => render(serie));
</script>
@endscript
