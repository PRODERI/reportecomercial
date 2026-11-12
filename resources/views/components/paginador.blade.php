@props(['paginador'])

{{-- Pie de tabla paginada: "Mostrando 1–15 de 120" y botones Anterior/Siguiente. Se usa dentro de componentes Livewire con PaginatesArrays. --}}
@if ($paginador->total() > 0)
    @php
        $nombre = $paginador->getPageName();
        $boton = 'rounded-md border border-neutral-200 px-2.5 py-1 font-medium text-zinc-700 hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-neutral-700 dark:text-zinc-200 dark:hover:bg-zinc-800';
    @endphp
    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500">
        <span>Mostrando {{ $paginador->firstItem() }}–{{ $paginador->lastItem() }} de {{ number_format($paginador->total(), 0, ',', '.') }}</span>
        @if ($paginador->hasPages())
            <div class="flex items-center gap-2">
                <button type="button" wire:click="previousPage('{{ $nombre }}')" @disabled($paginador->onFirstPage()) class="{{ $boton }}">Anterior</button>
                <span>Página {{ $paginador->currentPage() }} de {{ $paginador->lastPage() }}</span>
                <button type="button" wire:click="nextPage('{{ $nombre }}')" @disabled(! $paginador->hasMorePages()) class="{{ $boton }}">Siguiente</button>
            </div>
        @endif
    </div>
@endif
