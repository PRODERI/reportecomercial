@php
    $nombre = fn (string $source) => $fuentes[$source] ?? $source;
    $duracion = function (?int $s) {
        if ($s === null) {
            return '—';
        }

        return $s < 60 ? "{$s}s" : intdiv($s, 60).'m '.($s % 60).'s';
    };
    $estado = function (\App\Models\SourceRefresh $r) {
        if ($r->estaColgada()) {
            return ['Sin respuesta', 'zinc'];
        }

        return match ($r->status) {
            'pendiente' => ['En cola', 'amber'],
            'en_proceso' => ['En proceso', 'blue'],
            'ok' => ['Listo', 'green'],
            default => ['Error', 'red'],
        };
    };
    $origen = fn (\App\Models\SourceRefresh $r) => $r->origen === 'programado' ? 'Programado (06:00)' : 'Manual'.($r->user ? ' · '.$r->user->name : '');
    $cola = $this->colaLaravel;
@endphp

<div class="flex flex-col gap-6" wire:poll.5s.visible>
    <div>
        <flux:heading size="xl">Cola de actualización</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Qué fuentes se están actualizando, cómo terminaron las últimas actualizaciones y qué trabajos fallaron. Se refresca sola cada 5 segundos.
        </flux:text>
    </div>

    @if ($this->workerDetenido)
        <flux:callout icon="exclamation-triangle" color="red" heading="La cola no está avanzando">
            Hay fuentes esperando hace más de 2 minutos y ninguna se está procesando. Lo más probable es que el worker de la cola no esté corriendo en el servidor: revisa Supervisor (<code>php artisan queue:work</code>) o reinícialo con <code>php artisan queue:restart</code>.
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:text class="text-sm text-zinc-500">Trabajos esperando</flux:text>
            <flux:heading size="lg">{{ $cola['pendientes'] }}</flux:heading>
        </div>
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:text class="text-sm text-zinc-500">Trabajos en ejecución</flux:text>
            <flux:heading size="lg">{{ $cola['reservados'] }}</flux:heading>
        </div>
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:text class="text-sm text-zinc-500">Trabajos fallidos</flux:text>
            <flux:heading size="lg" class="{{ $cola['fallidos'] > 0 ? 'text-red-600' : '' }}">{{ $cola['fallidos'] }}</flux:heading>
        </div>
    </div>
    <flux:text class="-mt-3 text-xs text-zinc-500">
        Conteo directo de la cola del servidor. "Esperando" debería bajar a 0 en pocos minutos después de pulsar "Actualizar datos"; si se queda quieto, el worker no está corriendo.
    </flux:text>

    {{-- En curso --}}
    <div class="flex flex-col gap-2">
        <flux:heading size="lg">En curso ahora</flux:heading>
        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-sm">
                <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                    <tr>
                        <th class="px-4 py-2">Fuente</th>
                        <th class="px-4 py-2">Estado</th>
                        <th class="px-4 py-2">Origen</th>
                        <th class="px-4 py-2">En cola desde</th>
                        <th class="px-4 py-2 text-right">Tiempo en proceso</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->activas as $r)
                        @php [$etiqueta, $color] = $estado($r); @endphp
                        <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="activa-{{ $r->id }}">
                            <td class="px-4 py-2 font-medium">{{ $nombre($r->source) }}</td>
                            <td class="px-4 py-2"><flux:badge size="sm" :color="$color">{{ $etiqueta }}</flux:badge></td>
                            <td class="px-4 py-2">{{ $origen($r) }}</td>
                            <td class="px-4 py-2">{{ $r->queued_at->timezone('America/Bogota')->format('Y-m-d H:i:s') }} ({{ $r->queued_at->diffForHumans() }})</td>
                            <td class="px-4 py-2 text-right">{{ $duracion($r->duracionSegundos()) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-zinc-500">No hay actualizaciones en curso.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <flux:text class="text-xs text-zinc-500">
            Las fuentes se procesan una tras otra. "En cola" espera su turno y "En proceso" se está consultando en este momento a la API externa.
        </flux:text>
    </div>

    {{-- Historial --}}
    <div class="flex flex-col gap-2">
        <flux:heading size="lg">Historial</flux:heading>
        <div class="flex flex-wrap items-end gap-3">
            <flux:field class="w-64">
                <flux:label>Fuente</flux:label>
                <flux:select wire:model.live="filtroFuente">
                    <option value="">Todas</option>
                    @foreach ($fuentes as $clave => $label)
                        <option value="{{ $clave }}">{{ $label }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field class="w-44">
                <flux:label>Estado</flux:label>
                <flux:select wire:model.live="filtroEstado">
                    <option value="">Todos</option>
                    <option value="ok">Listo</option>
                    <option value="error">Error</option>
                    <option value="en_proceso">En proceso</option>
                    <option value="pendiente">En cola</option>
                </flux:select>
            </flux:field>
            <flux:field class="w-36">
                <flux:label>Filas por página</flux:label>
                <flux:select wire:model.live="porPagina">
                    @foreach (\App\Livewire\Dashboard\Cola\Index::FILAS_POR_PAGINA as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-sm">
                <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                    <tr>
                        <th class="px-4 py-2">Fuente</th>
                        <th class="px-4 py-2">Estado</th>
                        <th class="px-4 py-2">Origen</th>
                        <th class="px-4 py-2">Encolado</th>
                        <th class="px-4 py-2 text-right">Duración</th>
                        <th class="px-4 py-2">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($historialPagina as $r)
                        @php [$etiqueta, $color] = $estado($r); @endphp
                        <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="historial-{{ $r->id }}">
                            <td class="px-4 py-2 font-medium">{{ $nombre($r->source) }}</td>
                            <td class="px-4 py-2"><flux:badge size="sm" :color="$color">{{ $etiqueta }}</flux:badge></td>
                            <td class="px-4 py-2">{{ $origen($r) }}</td>
                            <td class="whitespace-nowrap px-4 py-2">{{ $r->queued_at->timezone('America/Bogota')->format('Y-m-d H:i:s') }}</td>
                            <td class="px-4 py-2 text-right">{{ $duracion($r->duracionSegundos()) }}</td>
                            <td class="max-w-md truncate px-4 py-2 text-xs text-red-600" title="{{ $r->error_message }}">{{ $r->error_message }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-zinc-500">Todavía no hay actualizaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginador :paginador="$historialPagina" />
        <flux:text class="text-xs text-zinc-500">
            Una fila por fuente en cada actualización, manual o programada, con su duración y el motivo si falló. "Sin respuesta" significa que el trabajo quedó a medias (el worker se reinició o se cayó) y conviene volver a actualizar. Horas en hora de Bogotá.
        </flux:text>
    </div>

    {{-- Fallidos --}}
    <div class="flex flex-col gap-2">
        <flux:heading size="lg">Trabajos fallidos</flux:heading>
        <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
            <table class="w-full text-sm">
                <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                    <tr>
                        <th class="px-4 py-2">Fecha</th>
                        <th class="px-4 py-2">Trabajo</th>
                        <th class="px-4 py-2">Error</th>
                        <th class="px-4 py-2 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($fallidosPagina as $f)
                        <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="fallido-{{ $f->uuid }}">
                            <td class="whitespace-nowrap px-4 py-2">{{ \Illuminate\Support\Carbon::parse($f->failed_at)->timezone('America/Bogota')->format('Y-m-d H:i:s') }}</td>
                            <td class="px-4 py-2">{{ $f->fuente ?? $f->trabajo }}</td>
                            <td class="max-w-lg px-4 py-2 text-xs text-red-600">{{ $f->error }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                <flux:button size="xs" wire:click="reintentar('{{ $f->uuid }}')">Reintentar</flux:button>
                                <flux:button size="xs" variant="ghost" wire:click="descartar('{{ $f->uuid }}')">Descartar</flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-zinc-500">No hay trabajos fallidos.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginador :paginador="$fallidosPagina" />
        <flux:text class="text-xs text-zinc-500">
            Trabajos que el servidor no pudo terminar (por ejemplo, porque superaron el tiempo límite). Un error de una API externa normalmente no aparece aquí sino en el historial, como "Error". "Reintentar" los devuelve a la cola; "Descartar" los borra de esta lista.
        </flux:text>
    </div>
</div>
