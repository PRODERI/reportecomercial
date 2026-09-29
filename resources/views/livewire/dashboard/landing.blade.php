<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Panel de Reportes</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Estado de cada fuente de datos. Usa "Actualizar datos" en el menú lateral para refrescar manualmente.
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($fuentes as $fuente)
            <a
                href="{{ route($fuente['route']) }}"
                wire:navigate
                class="rounded-xl border border-neutral-200 p-4 transition hover:border-neutral-300 dark:border-neutral-700 dark:hover:border-neutral-600"
            >
                <flux:heading size="lg">{{ $fuente['label'] }}</flux:heading>

                @php $snapshot = $fuente['snapshot']; @endphp

                @if ($fuente['sin_configurar'] && ! $snapshot)
                    <flux:badge color="zinc" class="mt-2">Sin configurar</flux:badge>
                    <flux:text class="mt-2 text-sm text-zinc-500">
                        Faltan las credenciales de esta fuente (Administración → Credenciales).
                    </flux:text>
                @elseif (! $snapshot)
                    <flux:badge color="zinc" class="mt-2">Sin datos aún</flux:badge>
                    <flux:text class="mt-2 text-sm text-zinc-500">
                        Todavía no se ha ejecutado un refresh para esta fuente.
                    </flux:text>
                @elseif ($snapshot->status === 'ok')
                    <flux:badge color="green" class="mt-2">Actualizado</flux:badge>
                    <flux:text class="mt-2 text-sm text-zinc-500">
                        Última actualización: {{ $snapshot->extracted_at->diffForHumans() }}
                    </flux:text>
                @else
                    <flux:badge color="red" class="mt-2">Error en la última actualización</flux:badge>
                    <flux:text class="mt-2 text-sm text-red-600">
                        {{ $snapshot->error_message }}
                    </flux:text>
                @endif
            </a>
        @empty
            <flux:text class="text-zinc-500">No hay fuentes de datos activas en config/sources.php.</flux:text>
        @endforelse
    </div>
</div>
