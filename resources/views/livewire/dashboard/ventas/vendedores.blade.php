<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Ventas — Rendimiento por Vendedor {{ $this->empresa }}</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }} ({{ $this->diasEnRango() }} días)
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para el CRM de ventas. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @elseif ($snapshot->status === 'error')
        <flux:callout icon="exclamation-triangle" color="red" heading="Error en la última actualización">
            {{ $snapshot->error_message }}
        </flux:callout>
    @elseif (! $this->tieneEmbudo())
        <flux:callout icon="information-circle" color="amber" heading="Falta el embudo completo del CRM">
            @if ($snapshot->status === 'partial')
                {{ $snapshot->error_message }}
            @else
                La última actualización solo trae negociaciones ganadas. Usa "Actualizar datos" para cargar todos los leads.
            @endif
        </flux:callout>
    @else
        @php
            $f = $this->seleccionado ?? $this->equipo;
            $etapas = $this->etapas;
            $maxEtapa = max(1, ...array_values($f['por_etapa'] ?: [1]));
            $dinero = fn (float $v) => '$'.number_format($v, 0, ',', '.');
            $pct = fn (?float $v) => $v === null ? '—' : number_format($v, 1).'%';
            $dias = fn (?float $v) => $v === null ? '—' : number_format($v, 1).' días';
            $meta = $this->metaRangoActual();
            $cumplimiento = $meta > 0 ? round($f['ingreso'] / $meta * 100, 1) : null;
            $puedeConfigurarMeta = $pestana !== 'equipo' && $pestana !== \App\Support\SellerPerformance::SIN_ASIGNAR;
        @endphp

        @if ($snapshot->status === 'partial')
            <flux:callout icon="exclamation-triangle" color="amber">{{ $snapshot->error_message }}</flux:callout>
        @endif

        {{-- Pestañas: "Equipo" + una por vendedor, armadas desde los datos del CRM. --}}
        <div class="flex flex-wrap gap-2 border-b border-neutral-200 pb-2 dark:border-neutral-700">
            <button type="button" wire:click="seleccionar('equipo')"
                class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $pestana === 'equipo' ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                Equipo
            </button>
            @foreach ($this->vendedores as $id => $nombre)
                <button type="button" wire:click="seleccionar('{{ $id }}')" wire:key="tab-{{ $id }}"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $pestana === (string) $id ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                    {{ $nombre }}
                </button>
            @endforeach
        </div>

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

        @if ($pestana !== 'equipo' && $this->seleccionado === null)
            <flux:callout icon="information-circle" color="zinc">
                Este vendedor no tiene leads ni ventas en el CRM. Elige otra pestaña.
            </flux:callout>
        @else
            <flux:heading size="lg">{{ $pestana === 'equipo' ? 'Todo el equipo' : ($this->vendedores[$pestana] ?? '') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                @foreach ([
                    ['Leads creados', number_format($f['creados'], 0, ',', '.')],
                    ['Conversión a ganado', $pct($f['conversion'])],
                    ['Leads abiertos hoy', number_format($f['abiertos'], 0, ',', '.')],
                    ['Sin gestionar', $pct($f['pct_sin_gestionar'])],
                    ['Ingreso ganado', $dinero($f['ingreso'])],
                    ['Valor en pipeline', $dinero($f['pipeline_valor'])],
                ] as [$etiqueta, $valor])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg">{{ $valor }}</flux:heading>
                    </div>
                @endforeach
            </div>
            <flux:text class="-mt-2 text-xs text-zinc-500">
                Leads creados: leads que entraron al CRM dentro del rango. Conversión a ganado: de esos leads, cuántos ya están en Cerrado Ganado.
                Leads abiertos hoy: cartera pendiente ahora mismo (no depende del rango). Sin gestionar: % de la cartera abierta que sigue en Bandeja de Entrada sin que nadie la haya movido.
                Ingreso ganado: ventas con fecha de venta dentro del rango. Valor en pipeline: suma del valor registrado en los leads abiertos.
            </flux:text>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Ventas en el rango</flux:text>
                    <flux:heading size="lg">{{ number_format($f['ventas'], 0, ',', '.') }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Ticket promedio</flux:text>
                    <flux:heading size="lg">{{ $dinero($f['ticket']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Tiempo promedio de cierre</flux:text>
                    <flux:heading size="lg">{{ $dias($f['tiempo_cierre']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Leads dormidos / antigüedad</flux:text>
                    <flux:heading size="lg">{{ number_format($f['dormidos'], 0, ',', '.') }} · {{ $dias($f['antiguedad_prom']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Perdidos</flux:text>
                    <flux:heading size="lg" class="{{ $f['perdidos'] > 0 ? 'text-red-600' : '' }}">
                        {{ number_format($f['perdidos'], 0, ',', '.') }}
                        <span class="text-sm font-normal text-zinc-500">· {{ $pct($f['tasa_perdida']) }}</span>
                    </flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <div class="flex items-start justify-between gap-2">
                        <flux:text class="text-sm text-zinc-500">Cumplimiento de meta</flux:text>
                        @if ($puedeConfigurarMeta)
                            <button type="button" wire:click="$toggle('mostrarConfigMeta')" class="flex items-center gap-1 text-xs font-medium text-amber-600 hover:text-amber-700">
                                <flux:icon name="cog-6-tooth" class="size-4" />
                                Configurar
                            </button>
                        @endif
                    </div>
                    <flux:heading size="lg">{{ $pct($cumplimiento) }}</flux:heading>
                    @if ($cumplimiento === null)
                        <flux:text class="text-xs text-amber-600">Sin meta configurada</flux:text>
                    @else
                        <flux:text class="text-xs text-zinc-500">Meta del rango: {{ $dinero($meta) }}</flux:text>
                    @endif
                </div>
            </div>
            <flux:text class="-mt-2 text-xs text-zinc-500">
                Tiempo promedio de cierre: días entre que se crea el lead y se cierra como ganado.
                Dormidos: leads abiertos sin ningún cambio en el CRM hace más de {{ config('embudo.dias_dormido') }} días.
                Antigüedad: días promedio que llevan abiertos los leads de la cartera.
                Perdidos: leads creados en el rango que ya están en Cerrado Perdido; el porcentaje es sobre los leads ya cerrados (ganados + perdidos).
                Cumplimiento de meta: ingreso del rango contra la meta del vendedor (prorrateada por día); en "Equipo" se compara contra la suma de las metas individuales.
            </flux:text>

            @if ($puedeConfigurarMeta && $mostrarConfigMeta)
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="lg">Meta mensual de {{ $this->vendedores[$pestana] ?? '' }}</flux:heading>
                    <form wire:submit="guardarMeta" class="mt-3 flex flex-wrap items-end gap-3">
                        <flux:field class="w-28">
                            <flux:label>Año</flux:label>
                            <flux:input type="number" wire:model="metaAno" />
                        </flux:field>
                        <flux:field class="w-28">
                            <flux:label>Mes</flux:label>
                            <flux:select wire:model="metaMes">
                                @foreach (['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'] as $i => $nombreMes)
                                    <option value="{{ $i + 1 }}">{{ $nombreMes }}</option>
                                @endforeach
                            </flux:select>
                        </flux:field>
                        <flux:field class="w-48">
                            <flux:label>Meta ($)</flux:label>
                            <flux:input type="number" step="0.01" wire:model="metaMonto" />
                        </flux:field>
                        <flux:button type="submit" variant="primary">Guardar</flux:button>
                    </form>
                    @error('metaMonto') <flux:text class="mt-2 text-sm text-red-600">{{ $message }}</flux:text> @enderror

                    @php $metasVendedor = $this->metasPorVendedor->get($pestana, collect()); @endphp
                    @if ($metasVendedor->isNotEmpty())
                        <div class="mt-4 max-h-48 overflow-y-auto text-sm">
                            <table class="w-full">
                                <thead class="text-left text-zinc-500">
                                    <tr><th class="py-1">Mes</th><th class="py-1">Meta</th><th></th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($metasVendedor as $m)
                                        <tr wire:key="meta-{{ $m->id }}" class="border-t border-neutral-100 dark:border-neutral-800">
                                            <td class="py-1">{{ sprintf('%04d-%02d', $m->year, $m->month) }}</td>
                                            <td class="py-1">{{ $dinero((float) $m->target_amount) }}</td>
                                            <td class="py-1 text-right">
                                                <button type="button" wire:click="eliminarMeta({{ $m->id }})" wire:confirm="¿Eliminar esta meta?" class="text-xs text-red-600 hover:underline">Eliminar</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <flux:text class="mt-3 text-xs text-zinc-500">
                        Una meta por mes para este vendedor. Si guardas un mes que ya tiene meta, se reemplaza. Los meses sin meta no cuentan en el cumplimiento.
                    </flux:text>
                </div>
            @endif

            {{-- Embudo: una fila por etapa presente en el CRM (dinámico). Re-Marketing y
                 Afiliación Gratuita van como etapas propias, no mezcladas con otras. --}}
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Embudo de leads creados en el rango</flux:heading>
                <div class="mt-3 flex flex-col gap-2">
                    @foreach ($etapas as $codigo => $nombre)
                        @php
                            $n = $f['por_etapa'][$codigo] ?? 0;
                            $color = $codigo === config('embudo.ganada') ? 'bg-green-500' : ($codigo === config('embudo.perdida') ? 'bg-red-500' : 'bg-amber-500');
                        @endphp
                        <div wire:key="etapa-{{ $codigo }}" class="grid grid-cols-[12rem_1fr_6rem] items-center gap-3 text-sm">
                            <span class="truncate text-zinc-600 dark:text-zinc-300">{{ $nombre }}</span>
                            <div class="h-3 overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                                <div class="h-full {{ $color }}" style="width: {{ $n / $maxEtapa * 100 }}%"></div>
                            </div>
                            <span class="text-right tabular-nums">{{ number_format($n, 0, ',', '.') }}
                                <span class="text-xs text-zinc-500">({{ $f['creados'] > 0 ? number_format($n / $f['creados'] * 100, 1) : '0.0' }}%)</span>
                            </span>
                        </div>
                    @endforeach
                </div>
                <flux:text class="mt-3 text-xs text-zinc-500">
                    Cada barra muestra en qué etapa está hoy cada lead que se creó dentro del rango. Las etapas salen del pipeline del CRM:
                    si se agrega o renombra una, aparece aquí sin cambios. El porcentaje es sobre el total de leads creados en el rango.
                </flux:text>
            </div>

            @if ($pestana === 'equipo')
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="lg">Comparativo por vendedor</flux:heading>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-left text-zinc-500">
                                <tr>
                                    <th class="py-1 pr-3">Vendedor</th>
                                    <th class="py-1 pr-3 text-right">Creados</th>
                                    <th class="py-1 pr-3 text-right">Conversión</th>
                                    <th class="py-1 pr-3 text-right">Abiertos</th>
                                    <th class="py-1 pr-3 text-right">Sin gestionar</th>
                                    <th class="py-1 pr-3 text-right">Dormidos</th>
                                    <th class="py-1 pr-3 text-right">Ventas</th>
                                    <th class="py-1 pr-3 text-right">Ingreso</th>
                                    <th class="py-1 pr-3 text-right">Ticket</th>
                                    <th class="py-1 pr-3 text-right">Perdidos</th>
                                    <th class="py-1 pr-3 text-right">Cumplimiento</th>
                                    <th class="py-1 text-right">% del ingreso</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->filas as $id => $fila)
                                    <tr wire:key="fila-{{ $id }}" class="border-t border-neutral-100 dark:border-neutral-800">
                                        <td class="py-1 pr-3">
                                            <button type="button" wire:click="seleccionar('{{ $id }}')" class="font-medium text-amber-600 hover:underline">
                                                {{ $this->vendedores[$id] }}
                                            </button>
                                        </td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($fila['creados'], 0, ',', '.') }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ $pct($fila['conversion']) }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($fila['abiertos'], 0, ',', '.') }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ $pct($fila['pct_sin_gestionar']) }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($fila['dormidos'], 0, ',', '.') }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($fila['ventas'], 0, ',', '.') }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ $dinero($fila['ingreso']) }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ $dinero($fila['ticket']) }}</td>
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($fila['perdidos'], 0, ',', '.') }}</td>
                                        @php $metaFila = $this->metaRangoPorVendedor[$id] ?? 0; @endphp
                                        <td class="py-1 pr-3 text-right tabular-nums">{{ $metaFila > 0 ? number_format($fila['ingreso'] / $metaFila * 100, 1).'%' : '—' }}</td>
                                        <td class="py-1 text-right tabular-nums">{{ $f['ingreso'] > 0 ? number_format($fila['ingreso'] / $f['ingreso'] * 100, 1).'%' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <flux:text class="mt-3 text-xs text-zinc-500">
                        Haz clic en un vendedor para ver su detalle. Ordenado por ingreso. "Sin gestionar" y "Dormidos" son alertas de cartera:
                        entre más altos, más leads esperando atención. Cumplimiento: ingreso contra la meta del vendedor en el rango (— si no tiene meta). % del ingreso: participación de cada vendedor en el ingreso total del rango.
                    </flux:text>
                </div>
            @endif

            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Conversión por origen</flux:heading>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-zinc-500">
                            <tr>
                                <th class="py-1 pr-3">Origen</th>
                                <th class="py-1 pr-3 text-right">Creados</th>
                                <th class="py-1 pr-3 text-right">Ganados</th>
                                <th class="py-1 text-right">Conversión</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($f['por_origen'] as $o)
                                <tr wire:key="origen-{{ $loop->index }}" class="border-t border-neutral-100 dark:border-neutral-800">
                                    <td class="py-1 pr-3">{{ $o['origen'] }}</td>
                                    <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($o['creados'], 0, ',', '.') }}</td>
                                    <td class="py-1 pr-3 text-right tabular-nums">{{ number_format($o['ganados'], 0, ',', '.') }}</td>
                                    <td class="py-1 text-right tabular-nums">{{ $pct($o['conversion']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-2 text-zinc-500">Sin leads creados en el rango.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <flux:text class="mt-3 text-xs text-zinc-500">
                    De los leads creados en el rango, cuántos llegaron por cada origen y cuántos terminaron ganados. Sirve para saber qué canales rinden mejor.
                </flux:text>
            </div>
        @endif
    @endif
</div>
