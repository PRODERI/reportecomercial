<div>
    <button
        type="button"
        wire:click="refresh"
        wire:loading.attr="disabled"
        wire:target="refresh"
        @disabled($refreshing)
        class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-70"
    >
        @if ($refreshing)
            <span>Actualizando…</span>
        @else
            <span>Actualizar datos</span>
        @endif
    </button>

    {{-- Este elemento solo existe en el DOM mientras $refreshing es true:
         al desaparecer, Livewire deja de hacer polling automáticamente. --}}
    @if ($refreshing)
        <div wire:poll.2s="checkStatus" class="hidden" aria-hidden="true"></div>
    @endif

    @if ($throttleMessage !== '')
        <p class="mt-1 text-xs text-amber-700">{{ $throttleMessage }}</p>
    @endif
</div>
