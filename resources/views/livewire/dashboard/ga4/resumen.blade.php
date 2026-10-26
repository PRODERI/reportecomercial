<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Google Analytics — Resumen{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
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

        @php
            $duracion = (int) round($this->resumen['averageSessionDuration'] ?? 0);
            $duracionFormateada = sprintf('%d:%02d', intdiv($duracion, 60), $duracion % 60);
        @endphp

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Sesiones</flux:text>
                <flux:heading size="lg" class="text-red-600">{{ number_format($this->resumen['sessions'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Usuarios Activos</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['activeUsers'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Usuarios Nuevos</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['newUsers'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Tasa de Engagement</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['engagementRate'] ?? 0, 1) }}%</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Duración Promedio</flux:text>
                <flux:heading size="lg">{{ $duracionFormateada }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Vistas de Página</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['screenPageViews'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Eventos Clave</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['keyEvents'] ?? 0, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Tasa de Conversión</flux:text>
                <flux:heading size="lg">{{ number_format($this->resumen['conversionRate'] ?? 0, 1) }}%</flux:heading>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Sesiones: visitas al sitio. Usuarios Activos: personas distintas que entraron. Usuarios Nuevos: cuántos de esos nunca habían visitado antes. Tasa de Engagement: % de sesiones donde la persona realmente interactuó (no se fue de inmediato). Duración Promedio: cuánto tiempo se quedó cada sesión. Vistas de Página: páginas totales vistas. Eventos Clave: acciones importantes registradas (ej. envío de formulario). Tasa de Conversión: % de sesiones que terminaron en un evento clave.
        </flux:text>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Tendencia de sesiones</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="ga4-resumen-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Muestra si el tráfico del sitio sube o baja día a día en el rango seleccionado.
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 dark:border-neutral-700">
            <div class="p-4">
                <flux:heading size="lg">Comparativa por canal de adquisición</flux:heading>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Canal</th>
                            <th class="px-4 py-2">Sesiones</th>
                            <th class="px-4 py-2">Eventos Clave</th>
                            <th class="px-4 py-2">Tasa de Conversión</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->porCanalAgrupado() as $canal)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="px-4 py-2">{{ $canal['canal'] }}</td>
                                <td class="px-4 py-2">{{ number_format($canal['sessions'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($canal['keyEvents'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($canal['conversionRate'], 1) }}%</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango seleccionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 pt-0">
                <flux:text class="text-xs text-zinc-500">
                    Compara de dónde llega el tráfico y qué tan bien convierte cada canal, en el rango seleccionado.
                </flux:text>
            </div>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (porDia) => {
        const canvas = document.getElementById('ga4-resumen-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: porDia.map(d => d.fecha),
                datasets: [{
                    label: 'Sesiones',
                    data: porDia.map(d => d.sessions),
                    borderColor: '#c62828',
                    backgroundColor: 'rgba(198,40,40,0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    };

    render(@js($this->porDiaFiltrado()));
    $wire.on('ga4-resumen-chart-update', ({ porDia }) => render(porDia));
</script>
@endscript
