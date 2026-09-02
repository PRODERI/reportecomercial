<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook — Resumen (pauta)</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rendimiento de las campañas pagadas de la cuenta publicitaria en el período cacheado en el último refresh.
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
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Gasto Total</flux:text>
                <flux:heading size="lg">${{ number_format($resumen['gasto'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Impresiones</flux:text>
                <flux:heading size="lg">{{ number_format($resumen['impresiones'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Clics</flux:text>
                <flux:heading size="lg">{{ number_format($resumen['clics'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Conversiones</flux:text>
                <flux:heading size="lg">{{ number_format($resumen['conversiones'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Gasto Total: inversión pautada en el período. Conversiones: acciones atribuidas por Facebook (leads, compras, etc.) a las campañas.
        </flux:text>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Gasto por campaña</flux:heading>
            <div wire:ignore class="mt-4 h-80">
                <canvas id="fb-resumen-chart" data-campanas="{{ json_encode($porCampana) }}"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Compara cuánto invirtió cada campaña en el período, para identificar dónde se concentra el presupuesto.
            </flux:text>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = () => {
        const canvas = document.getElementById('fb-resumen-chart');
        if (! canvas) return;

        const campanas = JSON.parse(canvas.dataset.campanas || '[]');

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: campanas.map(c => c.campana),
                datasets: [{ label: 'Gasto', data: campanas.map(c => c.gasto), backgroundColor: '#1e3a5f' }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    };

    render();
    $wire.$on('data-refreshed', () => render());
</script>
@endscript
