@php
    $esProderi = str_ends_with($source, '_proderi');
    $r = $this->resumen;
    $eventos = $this->resumenEventos;
    $inactivos = $this->inactivos;
    $num = fn ($v, $d = 0) => number_format($v, $d, ',', '.');
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook Ads — Eventos{{ $esProderi ? ' · Proderi' : '' }}</flux:heading>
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
    @elseif ($this->pixelsDisponibles->isEmpty())
        <flux:callout icon="information-circle" color="zinc" heading="Sin eventos del Pixel">
            El último refresh no trajo eventos. Pulsa "Actualizar datos" para cargarlos; si sigue vacío, el usuario del sistema de Meta no tiene acceso a los conjuntos de datos (se asigna en el Administrador de negocios).
        </flux:callout>
    @else
        <div class="flex flex-wrap items-end gap-3">
            @if ($this->pixelsDisponibles->count() > 1)
                <flux:field class="w-full sm:w-72">
                    <flux:label>Conjunto de datos</flux:label>
                    <flux:select wire:model.live="pixel">
                        @foreach ($this->pixelsDisponibles as $p)
                            <option value="{{ $p['id'] }}">{{ $p['nombre'] }}</option>
                        @endforeach
                    </flux:select>
                </flux:field>
            @endif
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

        @if ($inactivos->isNotEmpty())
            <flux:callout icon="exclamation-triangle" color="amber"
                :heading="$inactivos->count() === 1 ? '1 evento dejó de llegar' : $inactivos->count().' eventos dejaron de llegar'">
                <ul class="list-disc pl-5">
                    @foreach ($inactivos as $i)
                        <li>{{ $i['evento'] }}: promediaba {{ $num($i['promedio'], 1) }} por día y lleva 2 días sin registrar ninguno.</li>
                    @endforeach
                </ul>
                <span class="text-sm">Puede ser una caída real de tráfico o un problema del seguimiento (pixel desinstalado, botón cambiado).</span>
            </flux:callout>
        @endif

        {{-- KPIs --}}
        <div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Eventos totales</flux:text>
                    <flux:heading size="lg" class="text-amber-600">{{ $num($r['total']) }}</flux:heading>
                </div>
                @foreach ($eventos->take(3) as $e)
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="kpi-{{ $e['evento'] }}">
                        <flux:text class="text-sm text-zinc-500">{{ $e['evento'] }}</flux:text>
                        <flux:heading size="lg">{{ $num($e['total']) }}</flux:heading>
                    </div>
                @endforeach
            </div>
            @if ($r['tasa_lead'] !== null)
                <flux:text class="mt-2 text-sm text-zinc-500">
                    De cada 100 visitas (PageView) se registran {{ $num($r['tasa_lead'], 2) }} Lead.
                </flux:text>
            @endif
            <flux:text class="mt-2 text-xs text-zinc-500">
                Eventos que el sitio, el CRM o el servidor enviaron al conjunto de datos de Meta dentro del rango. Un evento es una acción registrada, como una visita a la página (PageView) o un formulario enviado (Lead).
            </flux:text>
        </div>

        {{-- Gráfico --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="md">Eventos por día</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="fb-eventos-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Las barras son el evento más frecuente (eje izquierdo) y las líneas los demás (eje derecho, otra escala para que no queden aplastados). En la leyenda puedes ocultar o mostrar cada uno. Los días se cuentan en hora de Colombia.
            </flux:text>
        </div>

        {{-- Tabla por evento --}}
        <div>
            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-3 py-2">Evento</th>
                            <th class="px-3 py-2 text-right">Total</th>
                            <th class="px-3 py-2 text-right">% del total</th>
                            <th class="px-3 py-2 text-right">Promedio diario</th>
                            <th class="px-3 py-2 text-right">Últimos 7 días vs. 7 anteriores</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($eventos as $e)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="ev-{{ $e['evento'] }}">
                                <td class="px-3 py-2 font-medium">{{ $e['evento'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $num($e['total']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $num($e['pct'], 1) }}%</td>
                                <td class="px-3 py-2 text-right">{{ $num($e['promedio_diario'], 1) }}</td>
                                <td class="px-3 py-2 text-right font-medium {{ $e['variacion'] === null ? 'text-zinc-400' : ($e['variacion'] >= 0 ? 'text-emerald-600' : 'text-red-600') }}">
                                    {{ $e['variacion'] === null ? '—' : ($e['variacion'] > 0 ? '+' : '').$num($e['variacion'], 1).'%' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-zinc-500">Sin eventos en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                La última columna compara la última semana del rango con la anterior: verde sube, rojo baja, y "—" significa que no hay una semana previa con datos para comparar. Meta solo conserva estos conteos unos 30 días, por eso no hay histórico más largo.
            </flux:text>
            <details class="mt-1 text-xs text-zinc-500">
                <summary class="cursor-pointer">¿Cómo leer esta vista?</summary>
                <div class="mt-2 flex flex-col gap-1">
                    <p><strong>Conjunto de datos:</strong> lo que Meta llama Pixel o "dataset"; cada uno agrupa los eventos de un sitio o sistema.</p>
                    <p><strong>Aviso de eventos que dejaron de llegar:</strong> se activa cuando un evento promediaba 3 o más por día y lleva 2 días sin registrar ninguno. Es una señal de salud del seguimiento: si cae a cero de golpe, conviene revisar que el pixel siga instalado.</p>
                    <p><strong>Relación con las campañas:</strong> estos son todos los eventos del sitio, vengan o no de anuncios. Los resultados por campaña se ven en la vista Campañas.</p>
                </div>
            </details>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;
    const colores = ['#d4a017', '#059669', '#1e3a5f', '#dc2626', '#7c3aed', '#0891b2'];

    const render = (serie) => {
        const canvas = document.getElementById('fb-eventos-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            data: {
                labels: serie.labels,
                datasets: serie.datasets.map((d, i) => d.principal ? {
                    type: 'bar',
                    label: d.evento,
                    data: d.datos,
                    backgroundColor: 'rgba(212,160,23,0.5)',
                    yAxisID: 'y',
                } : {
                    type: 'line',
                    label: d.evento,
                    data: d.datos,
                    borderColor: colores[i % colores.length],
                    backgroundColor: colores[i % colores.length],
                    tension: 0.3,
                    pointRadius: 2,
                    yAxisID: 'y1',
                }),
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

    render(@js($this->serie()));
    $wire.on('fb-eventos-chart-update', ({ serie }) => render(serie));
</script>
@endscript
