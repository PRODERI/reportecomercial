<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook — Página (orgánico)</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }} ({{ $this->diasEnRango() }} días)
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Facebook. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @elseif ($snapshot->status === 'error')
        <flux:callout icon="exclamation-triangle" color="red" heading="Error en la última actualización">
            {{ $snapshot->error_message }}
        </flux:callout>
    @else
        <div class="flex flex-wrap items-end gap-3">
            <flux:button size="sm" variant="ghost" wire:click="verTodoElPeriodoPagina">Todo el período</flux:button>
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
                <flux:text class="text-sm text-zinc-500">Seguidores Actuales</flux:text>
                <flux:heading size="lg">{{ number_format($seguidoresActuales, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Crecimiento % (rango)</flux:text>
                <flux:heading size="lg" class="{{ ($this->crecimientoPct ?? 0) >= 0 ? 'text-green-600' : 'text-red-600' }}">
                    {{ $this->crecimientoPct === null ? '—' : number_format($this->crecimientoPct, 1).'%' }}
                </flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Vistas de Contenido</flux:text>
                <flux:heading size="lg">{{ number_format($this->serieFiltrada->sum('vistas'), 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Interacciones</flux:text>
                <flux:heading size="lg">{{ number_format($this->serieFiltrada->sum('interacciones'), 0, ',', '.') }}</flux:heading>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Seguidores Actuales: personas que siguen la página hoy (no incluye pauta, solo orgánico, no cambia con el filtro de fecha).
            Crecimiento %: cuánto creció (o bajó) el número de seguidores entre el inicio y el final del rango seleccionado.
            Interacciones: likes, comentarios y compartidos que recibió la página en el rango, sin contar pauta.
        </flux:text>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Tendencia de seguidores</flux:heading>
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="fb-pagina-seguidores-chart" data-serie="{{ json_encode($this->serieFiltrada->values()) }}"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Una línea plana o descendente indica que la página no está atrayendo audiencia nueva por sí sola.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Vistas vs. interacciones</flux:heading>
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="fb-pagina-vistas-chart" data-serie="{{ json_encode($this->serieFiltrada->values()) }}"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Compara cuánta gente vio el contenido contra cuánta interactuó con él, para saber si lo que se publica realmente conecta.
                </flux:text>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Detalle mensual</flux:heading>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-zinc-500">
                        <tr><th class="py-1">Mes</th><th class="py-1">Vistas</th><th class="py-1">Interacciones</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($this->detalleMensual as $fila)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="py-1">{{ $fila['mes'] }}</td>
                                <td class="py-1">{{ number_format($fila['vistas'], 0, ',', '.') }}</td>
                                <td class="py-1">{{ number_format($fila['interacciones'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Detalle mes a mes de vistas e interacciones orgánicas de la página (histórico completo, no cambia con el filtro).
            </flux:text>
        </div>
    @endif
</div>

@script
<script>
    let seguidoresChart = null;
    let vistasChart = null;

    const render = () => {
        const seguidoresCanvas = document.getElementById('fb-pagina-seguidores-chart');
        const vistasCanvas = document.getElementById('fb-pagina-vistas-chart');
        if (! seguidoresCanvas || ! vistasCanvas) return;

        const serie = JSON.parse(seguidoresCanvas.dataset.serie || '[]');

        if (seguidoresChart) seguidoresChart.destroy();
        if (vistasChart) vistasChart.destroy();

        seguidoresChart = new window.Chart(seguidoresCanvas, {
            type: 'line',
            data: {
                labels: serie.map(d => d.fecha),
                datasets: [{ label: 'Seguidores', data: serie.map(d => d.seguidores), borderColor: '#d4a017', backgroundColor: '#f5e6b8', fill: true }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });

        vistasChart = new window.Chart(vistasCanvas, {
            type: 'bar',
            data: {
                labels: serie.map(d => d.fecha),
                datasets: [
                    { type: 'line', label: 'Interacciones', data: serie.map(d => d.interacciones), borderColor: '#1e3a5f', yAxisID: 'y' },
                    { type: 'bar', label: 'Vistas', data: serie.map(d => d.vistas), backgroundColor: '#d4a017', yAxisID: 'y1' },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { type: 'linear', position: 'left' },
                    y1: { type: 'linear', position: 'right', grid: { drawOnChartArea: false } },
                },
            },
        });
    };

    render();
    Livewire.hook('morph.updated', ({ component }) => {
        if (component.id === $wire.__instance.id) render();
    });
</script>
@endscript
