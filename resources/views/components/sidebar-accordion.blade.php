@props([
    // Clave para recordar en localStorage si el acordeón estaba abierto.
    'key',
    'label',
    // true si la página actual pertenece a este acordeón: lo abre aunque estuviera cerrado.
    'active' => false,
    // true para los acordeones internos (subgrupos), con tipografía más discreta.
    'inner' => false,
])

<div
    x-data="{
        open: (() => { try { const v = localStorage.getItem('sidebar-{{ $key }}'); return v === null ? true : v === '1'; } catch (e) { return true; } })() || {{ $active ? 'true' : 'false' }},
        toggle() { this.open = ! this.open; try { localStorage.setItem('sidebar-{{ $key }}', this.open ? '1' : '0'); } catch (e) {} },
    }"
    {{ $attributes->class(['mt-2' => ! $inner]) }}
>
    <button
        type="button"
        x-on:click="toggle()"
        x-bind:aria-expanded="open"
        @class([
            'flex w-full items-center justify-between rounded-lg px-3 py-2 hover:bg-zinc-800/5 dark:hover:bg-white/[7%]',
            'text-sm font-semibold text-zinc-700 dark:text-white' => ! $inner,
            'text-xs font-medium text-zinc-400' => $inner,
        ])
    >
        <span>{{ $label }}</span>
        <flux:icon.chevron-down class="{{ $inner ? 'size-3.5' : 'size-4' }} transition-transform" x-bind:class="open ? '' : '-rotate-90'" />
    </button>

    <div x-show="open" x-cloak class="ps-2">
        {{ $slot }}
    </div>
</div>
