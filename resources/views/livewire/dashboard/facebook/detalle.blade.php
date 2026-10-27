<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook Ads — Detalle{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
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

        {{-- 1. Inversión y Alcance --}}
        <div>
            <flux:heading size="lg">1. Inversión y Alcance</flux:heading>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Inversión Total</flux:text>
                    <flux:heading size="lg" class="text-amber-600">${{ number_format($this->resumen['inversion'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Alcance</flux:text>
                    <flux:heading size="lg">{{ number_format($this->resumen['alcance'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Impresiones</flux:text>
                    <flux:heading size="lg">{{ number_format($this->resumen['impresiones'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Inversión Total: lo gastado en pauta en el rango seleccionado. Alcance: personas distintas que vieron algún anuncio (suma diaria, puede incluir personas repetidas entre días). Impresiones: veces que se mostró un anuncio (una misma persona puede verlo varias veces).
            </flux:text>
        </div>

        {{-- 2. Interacción --}}
        <div>
            <flux:heading size="lg">2. Interacción</flux:heading>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                    <flux:text class="text-sm text-zinc-500">CPM Promedio</flux:text>
                    <flux:heading size="lg">${{ number_format($this->resumen['cpm'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Clics: veces que alguien tocó el anuncio. CTR: % de impresiones que terminaron en clic. CPC Promedio: costo de cada clic. CPM Promedio: costo de mostrar el anuncio 1.000 veces.
            </flux:text>
        </div>

        {{-- 3. Resultados y Costo --}}
        <div>
            <flux:heading size="lg">3. Resultados y Costo</flux:heading>
            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Resultados Totales</flux:text>
                    <flux:heading size="lg">{{ number_format($this->resumen['resultados'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Costo por Resultado</flux:text>
                    <flux:heading size="lg">${{ number_format($this->resumen['costo_por_resultado'] ?? 0, 0, ',', '.') }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Campañas Activas</flux:text>
                    <flux:heading size="lg">{{ number_format($campanasActivas, 0, ',', '.') }}</flux:heading>
                </div>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Resultados Totales: acciones logradas (mensajes, leads u otra meta de campaña) en el rango seleccionado. Costo por Resultado: cuánto costó en promedio cada uno. Campañas Activas: cuántas campañas siguen corriendo hoy (no depende del rango).
            </flux:text>
        </div>

        {{-- 4. Detalle por campaña --}}
        <div>
            <flux:heading size="lg">4. Detalle por campaña</flux:heading>
            <div class="mt-3">
                @include('livewire.dashboard.facebook.partials.tabla-ads-manager', ['tabla' => $this->tablaAds])
            </div>
        </div>

        {{-- 5. Tendencia y Crecimiento --}}
        <div>
            <flux:heading size="lg">5. Tendencia y Crecimiento</flux:heading>
            <div class="mt-3 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="md">Inversión mensual</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="fb-detalle-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cómo evolucionó la inversión mes a mes (histórico completo, no cambia con el filtro de fecha): una tendencia sostenida al alza suele acompañar más resultados, pero conviene revisar si el costo por resultado se mantiene estable.
                </flux:text>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (tendenciaMensual) => {
        const canvas = document.getElementById('fb-detalle-chart');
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
    $wire.on('fb-detalle-chart-update', ({ tendenciaMensual }) => render(tendenciaMensual));
</script>
@endscript
