<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook Ads — Resumen{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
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

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Inversión Total</flux:text>
                <flux:heading size="lg" class="text-amber-600">${{ number_format($this->resumen['inversion'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Impresiones</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['impresiones'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Clics</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['clics'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">CTR</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['ctr'] ?? 0, 2) }}%</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">CPC Promedio</flux:text>
                <flux:heading size="lg">${{ number_format($this->resumen['cpc'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Alcance</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['alcance'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Resultados Totales</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['resultados'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Costo por Resultado</flux:text>
                <flux:heading size="lg">${{ number_format($this->resumen['costo_por_resultado'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Inversión: lo gastado en pauta. CTR: de cada 100 personas que vieron el anuncio, cuántas hicieron clic. CPC: costo promedio de cada clic. Alcance: personas distintas que vieron un anuncio (suma diaria, puede incluir personas repetidas entre días). Resultados: acciones logradas (mensajes, leads u otra meta de la campaña). Costo por Resultado: cuánto costó en promedio cada uno.
        </flux:text>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Tendencia de inversión mensual</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="fb-resumen-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Muestra si el gasto en pauta sube o baja mes a mes (histórico completo, no cambia con el filtro de fecha).
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 dark:border-neutral-700">
            <div class="p-4">
                <flux:heading size="lg">Comparativa por campaña</flux:heading>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Campaña</th>
                            <th class="px-4 py-2">Inversión</th>
                            <th class="px-4 py-2">Clics</th>
                            <th class="px-4 py-2">CTR</th>
                            <th class="px-4 py-2">Resultados</th>
                            <th class="px-4 py-2">Costo/Resultado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->porCampanaAgrupado() as $campana)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="px-4 py-2">{{ $campana['campana'] }}</td>
                                <td class="px-4 py-2">${{ number_format($campana['gasto'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($campana['clics'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($campana['ctr'], 2) }}%</td>
                                <td class="px-4 py-2">{{ number_format($campana['resultados'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">${{ number_format($campana['costo_por_resultado'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-zinc-500">Sin campañas en el rango seleccionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 pt-0">
                <flux:text class="text-xs text-zinc-500">
                    Compara inversión, clics, CTR, resultados y costo por resultado entre campañas en el rango seleccionado, para decidir dónde redirigir presupuesto.
                </flux:text>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (tendenciaMensual) => {
        const canvas = document.getElementById('fb-resumen-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: tendenciaMensual.map(m => m.mes),
                datasets: [{
                    label: 'Inversión',
                    data: tendenciaMensual.map(m => m.gasto),
                    borderColor: '#d4a017',
                    backgroundColor: 'rgba(212,160,23,0.2)',
                    fill: true,
                    tension: 0.4,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    };

    render(@js($this->tendenciaMensual()));
    $wire.on('fb-resumen-chart-update', ({ tendenciaMensual }) => render(tendenciaMensual));
</script>
@endscript
