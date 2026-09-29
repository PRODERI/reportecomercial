<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Google Analytics — Top Páginas{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }}
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Google Analytics. Usa "Actualizar datos" en el menú lateral.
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

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Páginas con más tráfico</flux:heading>
            <div wire:ignore id="ga4-top-paginas-chart-wrap" class="mt-4">
                <canvas id="ga4-top-paginas-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Identifica qué páginas reciben más tráfico, para priorizar contenido, revisar SEO o enfocar campañas.
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 dark:border-neutral-700">
            <div class="p-4">
                <flux:heading size="lg">Detalle por página</flux:heading>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Página</th>
                            <th class="px-4 py-2">Vistas</th>
                            <th class="px-4 py-2">Usuarios</th>
                            <th class="px-4 py-2">% del Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->paginaTablaItems() as $pagina)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="px-4 py-2 font-mono text-xs">{{ $pagina['pagePath'] }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['screenPageViews'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['totalUsers'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['porcentaje'], 1) }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between p-4 pt-0">
                <flux:text class="text-xs text-zinc-500">
                    Página {{ $paginaTabla }} de {{ $this->totalPaginasTabla() }} ({{ $this->porPaginaAgrupado()->count() }} páginas en el rango seleccionado).
                </flux:text>
                <div class="flex gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="paginaTablaAnterior" :disabled="$paginaTabla <= 1">Anterior</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="paginaTablaSiguiente" :disabled="$paginaTabla >= $this->totalPaginasTabla()">Siguiente</flux:button>
                </div>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (porPagina) => {
        const canvas = document.getElementById('ga4-top-paginas-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        // Alto dinámico + margen derecho: con hasta 20 categorías, un alto
        // fijo deja las barras muy delgadas y las etiquetas se superponen o
        // se cortan contra el borde (mismo fix que en Ventas/RendimientoComercial).
        const wrap = document.getElementById('ga4-top-paginas-chart-wrap');
        if (wrap) wrap.style.height = Math.max(288, porPagina.length * 34) + 'px';

        const maxValor = Math.max(1, ...porPagina.map(p => p.screenPageViews));

        chart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: porPagina.map(p => p.pagePath),
                datasets: [{
                    label: 'Vistas',
                    data: porPagina.map(p => p.screenPageViews),
                    backgroundColor: '#c62828',
                    datalabels: window.chartLabels.barraHorizontal(window.chartLabels.numero),
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { right: 60 } },
                scales: { x: { suggestedMax: maxValor * 1.15 } },
            },
        });
    };

    render(@js($this->topPaginasGrafico()));
    $wire.on('ga4-top-paginas-chart-update', ({ porPagina }) => render(porPagina));
</script>
@endscript
