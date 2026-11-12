{{-- Tabla simple paginada. Recibe `$filas` (array), `$titulo` y `$nombre` (nombre único del paginador). --}}
@php
    $dineroP = fn (float $v) => '$'.number_format($v, 0, ',', '.');
    $pagina = $this->paginar($filas, $nombre);
@endphp
@if ($pagina->total() === 0)
    <flux:text class="mt-3 text-sm text-zinc-500">Sin datos en el rango.</flux:text>
@else
    <table class="mt-3 w-full text-left text-sm">
        <thead class="text-xs text-zinc-500">
            <tr><th class="py-2 pr-4">{{ $titulo }}</th><th class="pr-4 text-right">Pagos</th><th class="pr-4 text-right">Ingreso</th><th class="text-right">% del total</th></tr>
        </thead>
        <tbody>
            @foreach ($pagina as $f)
                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="{{ $nombre }}-{{ $pagina->currentPage() }}-{{ $loop->index }}">
                    <td class="py-2 pr-4">{{ $f['nombre'] }}</td>
                    <td class="pr-4 text-right">{{ number_format($f['pagos'], 0, ',', '.') }}</td>
                    <td class="pr-4 text-right">{{ $dineroP($f['ingreso']) }}</td>
                    <td class="text-right">{{ number_format($f['pct'], 1) }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <x-paginador :paginador="$pagina" />
@endif
