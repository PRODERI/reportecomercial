<div class="flex flex-col gap-6">
    <x-pestanas-acoficum />

    <div>
        <flux:heading size="xl">Ventas — CRM vs. pagos reales</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            De lo que el equipo comercial marcó como ganado en el CRM, qué se cobró de verdad en el Portal de Pagos. Rango: {{ $desde ?: '—' }} — {{ $hasta ?: '—' }} ({{ $this->diasEnRango() }} días)
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">Todavía no hay datos del CRM. Usa "Actualizar datos" en el menú lateral.</flux:callout>
    @elseif (! $this->tieneContactos())
        <flux:callout icon="information-circle" color="amber" heading="Falta actualizar el CRM">
            Los datos del CRM guardados todavía no incluyen los contactos necesarios para el cruce. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @elseif (! $this->hayPagos())
        <flux:callout icon="information-circle" color="amber" heading="Faltan los pagos">
            Todavía no hay pagos cargados del Portal de Pagos. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @else
        @php
            $c = $this->cruce;
            $r = $c['resumen'];
            $dinero = fn (float $v) => '$'.number_format($v, 0, ',', '.');
            $num = fn ($v) => number_format((float) $v, 0, ',', '.');
            $tarjeta = 'rounded-xl border border-neutral-200 p-4 dark:border-neutral-700';
            $etiquetas = ['cobrada' => 'Cobrada', 'sin_pago' => 'Sin pago', 'no_registrado' => 'No está en el portal', 'sin_contacto' => 'Sin contacto en el CRM'];
            $colores = ['cobrada' => 'text-green-600', 'sin_pago' => 'text-amber-600', 'no_registrado' => 'text-red-600', 'sin_contacto' => 'text-zinc-500'];
        @endphp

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
            <flux:field class="w-40"><flux:label>Desde</flux:label><flux:input type="date" wire:model.live="desde" /></flux:field>
            <flux:field class="w-40"><flux:label>Hasta</flux:label><flux:input type="date" wire:model.live="hasta" /></flux:field>
            <flux:field class="w-36">
                <flux:label>Filas por tabla</flux:label>
                <flux:select wire:model.live="porPagina">
                    @foreach (\App\Livewire\Dashboard\Ventas\CrucePagos::FILAS_POR_PAGINA as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
        <flux:text class="-mt-3 text-xs text-zinc-500">
            Las ventas se ubican por su fecha de venta en el CRM. Un pago hecho hasta 30 días antes de esa fecha todavía cuenta como cobro de la venta.
        </flux:text>

        @if ($this->lecturas !== [])
            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Lectura rápida</flux:heading>
                <ul class="mt-3 flex flex-col gap-2">
                    @foreach ($this->lecturas as $l)
                        <li class="flex gap-2 text-sm" wire:key="lec-{{ $loop->index }}">
                            <span class="mt-0.5 shrink-0">{{ $l['tono'] === 'alerta' ? '⚠️' : ($l['tono'] === 'bien' ? '✅' : 'ℹ️') }}</span>
                            <span class="{{ $l['tono'] === 'alerta' ? 'text-amber-700 dark:text-amber-400' : '' }}">{{ $l['texto'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Ventas ganadas (CRM)</flux:text><flux:heading size="lg">{{ $num($r['ganadas']) }}</flux:heading><flux:text class="text-xs text-zinc-500">{{ $dinero($r['valor_crm']) }}</flux:text></div>
            <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Cobradas</flux:text><flux:heading size="lg" class="text-green-600">{{ $num($r['cobradas']) }}</flux:heading><flux:text class="text-xs text-zinc-500">{{ $dinero($r['cobrado']) }} cobrados</flux:text></div>
            <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Sin pago</flux:text><flux:heading size="lg" class="text-amber-600">{{ $num($r['sin_pago']) }}</flux:heading></div>
            <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">No están en el portal</flux:text><flux:heading size="lg" class="text-red-600">{{ $num($r['no_registrado']) }}</flux:heading></div>
            <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Cobros sin venta en el CRM</flux:text><flux:heading size="lg">{{ $num($c['pagosSinCrm']['total']) }}</flux:heading></div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            El cruce es por contacto: se compara el correo, el teléfono o el documento del cliente del CRM con los del portal (sin guardar esos datos en claro).
            Cobrada: ese contacto tiene un pago aprobado. Sin pago: existe en el portal pero no ha pagado. No está en el portal: ningún cliente coincide, o pagó con otros datos. Sin contacto en el CRM ({{ $num($r['sin_contacto']) }}): el lead no tiene datos para cruzar.
        </flux:text>

        {{-- Por vendedor --}}
        <div class="{{ $tarjeta }}">
            <flux:heading size="lg">Por vendedor</flux:heading>
            @php $pagVendedores = $this->paginar($this->porVendedor, 'vendedores'); @endphp
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500">
                        <tr><th class="py-2 pr-4">Vendedor</th><th class="pr-4 text-right">Ganadas</th><th class="pr-4 text-right">Cobradas</th><th class="pr-4 text-right">% cobrado</th><th class="pr-4 text-right">Por revisar</th><th class="pr-4 text-right">Valor en el CRM</th><th class="text-right">Cobrado en el portal</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($pagVendedores as $v)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="vend-{{ $pagVendedores->currentPage() }}-{{ $loop->index }}">
                                <td class="py-2 pr-4">{{ $v['nombre'] }}</td>
                                <td class="pr-4 text-right">{{ $num($v['ganadas']) }}</td>
                                <td class="pr-4 text-right">{{ $num($v['cobradas']) }}</td>
                                <td class="pr-4 text-right">{{ number_format($v['pct'], 1) }}%</td>
                                <td class="pr-4 text-right {{ $v['sin_cobrar'] > 0 ? 'text-amber-600' : '' }}">{{ $num($v['sin_cobrar']) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($v['valor']) }}</td>
                                <td class="text-right">{{ $dinero($v['cobrado']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$pagVendedores" />
            <flux:text class="mt-2 text-xs text-zinc-500">
                Qué parte de lo que cierra cada vendedor llega realmente como pago. Un % cobrado bajo con muchas ventas por revisar indica seguimiento de cobro pendiente o ventas registradas sin soporte de pago.
            </flux:text>
        </div>

        {{-- Ventas del CRM --}}
        <div class="{{ $tarjeta }}">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <flux:heading size="lg">Ventas del CRM</flux:heading>
                <flux:field class="w-64">
                    <flux:select wire:model.live="estado">
                        <option value="revisar">Por revisar (sin pago y no están en el portal)</option>
                        <option value="sin_pago">Solo sin pago</option>
                        <option value="no_registrado">Solo no están en el portal</option>
                        <option value="cobrada">Cobradas</option>
                        <option value="sin_contacto">Sin contacto en el CRM</option>
                        <option value="todas">Todas</option>
                    </flux:select>
                </flux:field>
            </div>
            @php $pagVentas = $this->paginar($this->ventasFiltradas, 'ventas'); @endphp
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500">
                        <tr><th class="py-2 pr-4">Fecha</th><th class="pr-4">Negociación</th><th class="pr-4">Vendedor</th><th class="pr-4 text-right">Valor CRM</th><th class="pr-4 text-right">Cobrado</th><th>Estado</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($pagVentas as $l)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="venta-{{ $l['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $l['fecha'] }}</td>
                                <td class="pr-4">{{ $l['titulo'] }}</td>
                                <td class="pr-4">{{ $this->nombreVendedor($l['vendedor_id']) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($l['valor']) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($l['cobrado']) }}</td>
                                <td class="font-medium {{ $colores[$l['estado']] }}">{{ $etiquetas[$l['estado']] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-zinc-500">No hay ventas con ese estado en el rango.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$pagVentas" />
            <flux:text class="mt-2 text-xs text-zinc-500">
                Las más recientes primero. Las «por revisar» son la lista de trabajo: seguimiento de cobro o verificación de que el cliente sí pagó con otros datos.
            </flux:text>
        </div>

        {{-- Pagos sin venta en el CRM --}}
        <div class="{{ $tarjeta }}">
            <flux:heading size="lg">Cobros sin venta en el CRM</flux:heading>
            @php $pagSinCrm = $this->paginar($c['pagosSinCrm']['filas'], 'sincrm'); @endphp
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500">
                        <tr><th class="py-2 pr-4">Fecha de pago</th><th class="pr-4">Producto</th><th class="pr-4">País</th><th class="text-right">Monto</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($pagSinCrm as $p)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="sc-{{ $p['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $p['fecha'] }}</td>
                                <td class="pr-4">{{ $p['producto'] }}</td>
                                <td class="pr-4">{{ $p['pais'] ?: '—' }}</td>
                                <td class="text-right">{{ $dinero((float) $p['monto']) }} {{ $p['moneda'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-zinc-500">Todos los pagos del rango corresponden a una venta del CRM.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$pagSinCrm" />
            <flux:text class="mt-2 text-xs text-zinc-500">
                Pagos aprobados del rango cuyo cliente no coincide con ninguna venta ganada del CRM. Suelen ser compras directas por la web (autoservicio) o ventas que nadie registró: ayudan a medir cuánto vende el sitio sin intervención comercial.
            </flux:text>
        </div>
    @endif
</div>
