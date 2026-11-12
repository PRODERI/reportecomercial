{{-- Pestañas de la sección "Rendimiento Acoficum": cada una es una pantalla propia (con su URL) y se navega sin recargar. --}}
@php
    $pestanas = collect([
        ['ruta' => 'ventas.rendimiento-comercial', 'etiqueta' => 'Rendimiento', 'activa' => config('sources.crm_acoficum.enabled')],
        ['ruta' => 'ventas.pagos-acoficum', 'etiqueta' => 'Pagos reales', 'activa' => config('sources.pagos_acoficum.enabled')],
        ['ruta' => 'ventas.cruce-pagos', 'etiqueta' => 'CRM vs. pagos', 'activa' => config('sources.crm_acoficum.enabled') && config('sources.pagos_acoficum.enabled')],
    ])->where('activa', true);
@endphp

@if ($pestanas->count() > 1)
    <nav class="flex flex-wrap gap-2 border-b border-neutral-200 pb-2 print:hidden dark:border-neutral-700" aria-label="Secciones de ventas Acoficum">
        @foreach ($pestanas as $p)
            <a href="{{ route($p['ruta']) }}" wire:navigate
                class="rounded-lg px-3 py-1.5 text-sm font-medium {{ request()->routeIs($p['ruta']) ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                {{ $p['etiqueta'] }}
            </a>
        @endforeach
    </nav>
@endif
