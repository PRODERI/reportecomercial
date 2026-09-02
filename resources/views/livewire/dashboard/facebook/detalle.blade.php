<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook — Detalle por campaña</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Métricas completas de cada campaña pagada en el período cacheado en el último refresh.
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
        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-sm">
                <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                    <tr>
                        <th class="px-4 py-2">Campaña</th>
                        <th class="px-4 py-2">Gasto</th>
                        <th class="px-4 py-2">Impresiones</th>
                        <th class="px-4 py-2">Clics</th>
                        <th class="px-4 py-2">CTR</th>
                        <th class="px-4 py-2">CPC</th>
                        <th class="px-4 py-2">Conversiones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($porCampana as $campana)
                        <tr class="border-t border-neutral-100 dark:border-neutral-800">
                            <td class="px-4 py-2">{{ $campana['campana'] }}</td>
                            <td class="px-4 py-2">${{ number_format($campana['gasto'], 0, ',', '.') }}</td>
                            <td class="px-4 py-2">{{ number_format($campana['impresiones'], 0, ',', '.') }}</td>
                            <td class="px-4 py-2">{{ number_format($campana['clics'], 0, ',', '.') }}</td>
                            <td class="px-4 py-2">{{ number_format($campana['ctr'], 2) }}%</td>
                            <td class="px-4 py-2">${{ number_format($campana['cpc'], 2) }}</td>
                            <td class="px-4 py-2">{{ number_format($campana['conversiones'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-zinc-500">Sin campañas en el período.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <flux:text class="text-xs text-zinc-500">
            CTR: porcentaje de impresiones que resultaron en un clic. CPC: costo promedio por clic.
        </flux:text>
    @endif
</div>
