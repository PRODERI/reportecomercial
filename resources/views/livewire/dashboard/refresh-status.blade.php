<div>
    @if ($inicio !== null)
        <div wire:poll.3s="verificar" class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
            <svg class="size-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25" />
                <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
            </svg>
            <span class="font-medium">Actualizando datos: {{ $listas }} de {{ $total }} fuentes listas</span>
            @if ($enProceso->isNotEmpty())
                <span class="text-amber-800/80 dark:text-amber-300/80">· En proceso: {{ $enProceso->implode(', ') }}</span>
            @endif
            <div class="h-1.5 min-w-24 flex-1 overflow-hidden rounded-full bg-amber-200 dark:bg-amber-900">
                <div class="h-full bg-amber-500 transition-all" style="width: {{ $total > 0 ? round($listas / $total * 100) : 0 }}%"></div>
            </div>
            <span class="text-xs text-amber-800/80 dark:text-amber-300/80">Puedes seguir usando el panel; los reportes se recargan solos al terminar.</span>
            @can('admin')
                <a href="{{ route('queue.index') }}" wire:navigate class="text-xs font-medium underline">Ver cola</a>
            @endcan
        </div>
    @endif
</div>
