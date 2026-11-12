<div class="flex flex-col gap-6">
    <x-pestanas-acoficum />

    <div>
        <flux:heading size="xl">Ventas — Pagos reales Acoficum</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Lo que efectivamente se cobró en el Portal de Pagos. Rango: {{ $desde ?: '—' }} — {{ $hasta ?: '—' }} ({{ $this->diasEnRango() }} días)
            @if ($this->ultimaSincronizacion())
                · Datos sincronizados {{ $this->ultimaSincronizacion()->diffForHumans() }}
            @endif
        </flux:text>
    </div>

    @if (! $this->haySincronizacion())
        <flux:callout icon="information-circle" color="zinc">
            Todavía no hay pagos cargados. Usa "Actualizar datos" en el menú lateral para traerlos del Portal de Pagos.
        </flux:callout>
    @else
        @php
            $k = $this->kpis;
            $dinero = fn (float $v) => '$'.number_format($v, 0, ',', '.');
            $num = fn ($v) => number_format((float) $v, 0, ',', '.');
            $pct = fn (?float $v) => $v === null ? '—' : number_format($v, 1).'%';
            $tarjeta = 'rounded-xl border border-neutral-200 p-4 dark:border-neutral-700';
        @endphp

        @if ($snapshot && $snapshot->status !== 'ok')
            <flux:callout icon="exclamation-triangle" :color="$snapshot->status === 'error' ? 'red' : 'amber'" heading="La última actualización no terminó bien">
                {{ $snapshot->error_message }}
            </flux:callout>
        @endif

        {{-- Filtros: aplican a todas las pestañas --}}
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
            <flux:field class="w-36">
                <flux:label>Filas por tabla</flux:label>
                <flux:select wire:model.live="porPagina">
                    @foreach (\App\Livewire\Dashboard\Ventas\PagosAcoficum::FILAS_POR_PAGINA as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field class="w-32">
                <flux:label>Moneda</flux:label>
                <flux:select wire:model.live="moneda">
                    @foreach ($this->monedas as $m)
                        <option value="{{ $m }}">{{ $m }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
        <flux:text class="-mt-3 text-xs text-zinc-500">
            Los filtros aplican a todas las pestañas. Los montos de monedas distintas nunca se suman: todo se calcula para la moneda elegida.
        </flux:text>

        {{-- Pestañas --}}
        <div class="flex flex-wrap gap-2 border-b border-neutral-200 pb-2 dark:border-neutral-700">
            @foreach (\App\Livewire\Dashboard\Ventas\PagosAcoficum::PESTANAS as $clave => $etiqueta)
                <button type="button" wire:click="seleccionar('{{ $clave }}')" wire:key="tab-{{ $clave }}"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $pestana === $clave ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                    {{ $etiqueta }}
                </button>
            @endforeach
        </div>

        @if ($k['pagos'] === 0 && $pestana !== 'cobro')
            <flux:callout icon="information-circle" color="zinc">No hay pagos aprobados en {{ $moneda }} dentro del rango elegido. Prueba con otro rango o moneda.</flux:callout>
        @endif

        {{-- ============ RESUMEN ============ --}}
        @if ($pestana === 'resumen')
            <flux:text class="-mt-2 text-sm text-zinc-500">¿Cómo nos fue y qué requiere atención?</flux:text>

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

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Ingreso cobrado</flux:text>
                    <flux:heading size="lg">{{ $dinero($k['ingreso']) }}</flux:heading>
                    @if ($k['crecimiento'] !== null)
                        <flux:text class="text-xs {{ $k['crecimiento'] >= 0 ? 'text-green-600' : 'text-red-600' }}">
                            {{ $k['crecimiento'] >= 0 ? '▲ +' : '▼ ' }}{{ number_format($k['crecimiento'], 1) }}% vs. período anterior
                        </flux:text>
                    @endif
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Pagos aprobados</flux:text>
                    <flux:heading size="lg">{{ $num($k['pagos']) }}</flux:heading>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Ticket promedio</flux:text>
                    <flux:heading size="lg">{{ $dinero($k['ticket']) }}</flux:heading>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Clientes que pagaron</flux:text>
                    <flux:heading size="lg">{{ $num($k['clientes']) }}</flux:heading>
                </div>
            </div>
            <flux:text class="-mt-2 text-xs text-zinc-500">
                Ingreso cobrado: suma de los pagos aprobados dentro del rango; se compara contra el período inmediatamente anterior de la misma duración. Ticket promedio: ingreso dividido entre pagos aprobados.
            </flux:text>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Ingreso cobrado por mes</flux:heading>
                <div wire:ignore class="mt-4 h-72"><canvas id="pagos-mensual-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las barras son el dinero que entró cada mes y la línea dorada, la cantidad de pagos. Sirve para ver temporadas altas y bajas y decidir cuándo reforzar la promoción.
                </flux:text>
            </div>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Ingreso cobrado por día</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="pagos-diaria-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cada punto es un día. Los picos suelen coincidir con campañas, correos o cierres de inscripción: úsalo para medir qué acción realmente movió el cobro.
                </flux:text>
            </div>
        @endif

        {{-- ============ QUÉ SE PAGA ============ --}}
        @if ($pestana === 'productos')
            <flux:text class="-mt-2 text-sm text-zinc-500">¿Qué productos generan el dinero y cómo se compran?</flux:text>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Ingreso por producto</flux:heading>
                <div wire:ignore id="pagos-productos-chart-wrap" class="mt-4"><canvas id="pagos-productos-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Los productos están ordenados del que más dinero aporta al que menos.
                </flux:text>
            </div>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Detalle por producto</flux:heading>
                @php $pagProductos = $this->paginar($this->porProducto, 'productos'); @endphp
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500">
                            <tr><th class="py-2 pr-4">Producto</th><th class="pr-4 text-right">Pagos</th><th class="pr-4 text-right">Clientes</th><th class="pr-4 text-right">Ticket</th><th class="pr-4 text-right">Ingreso</th><th class="text-right">% del total</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($pagProductos as $f)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="prod-{{ $pagProductos->currentPage() }}-{{ $loop->index }}">
                                    <td class="py-2 pr-4">{{ $f['nombre'] }}</td>
                                    <td class="pr-4 text-right">{{ $num($f['pagos']) }}</td>
                                    <td class="pr-4 text-right">{{ $num($f['clientes']) }}</td>
                                    <td class="pr-4 text-right">{{ $dinero($f['ticket']) }}</td>
                                    <td class="pr-4 text-right">{{ $dinero($f['ingreso']) }}</td>
                                    <td class="text-right">{{ $pct($f['pct']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-paginador :paginador="$pagProductos" />
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Muchos pagos con ticket bajo piden revisar el precio; pocos pagos con ticket alto son candidatos a más promoción. Complementa «Productos más vendidos» del CRM con lo efectivamente cobrado.
                </flux:text>
            </div>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Pago único vs. suscripción</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porTipo, 'nombre' => 'tipos', 'titulo' => 'Modalidad'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cuánto del ingreso se paga una sola vez y cuánto se repite. La suscripción es más predecible; el pago único depende de conseguir clientes nuevos cada vez.
                </flux:text>
            </div>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Cupones usados</flux:heading>
                @if ($this->cupones === [])
                    <flux:text class="mt-3 text-sm text-zinc-500">No se usaron cupones en el rango.</flux:text>
                @else
                    @php $pagCupones = $this->paginar($this->cupones, 'cupones'); @endphp
                    <table class="mt-3 w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500"><tr><th class="py-2">Cupón</th><th class="text-right">Usos</th><th class="text-right">Ingreso</th><th class="text-right">Descuento dado</th></tr></thead>
                        <tbody>
                            @foreach ($pagCupones as $f)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="cup-{{ $pagCupones->currentPage() }}-{{ $loop->index }}">
                                    <td class="py-2">{{ $f['nombre'] }}</td><td class="text-right">{{ $num($f['pagos']) }}</td><td class="text-right">{{ $dinero($f['ingreso']) }}</td><td class="text-right">{{ $dinero($f['descuento']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <x-paginador :paginador="$pagCupones" />
                @endif
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Qué cupones realmente generan ventas y cuánto cuesta cada uno en descuento. Descuento total del rango: {{ $dinero($k['descuentos']) }}.
                </flux:text>
            </div>
        @endif

        {{-- ============ QUIÉN PAGA ============ --}}
        @if ($pestana === 'clientes')
            @php $c = $this->clientes; $pagClientes = $this->paginar($c['lista'], 'clientes'); @endphp
            <flux:text class="-mt-2 text-sm text-zinc-500">¿Quiénes son los clientes, cuántos son nuevos y de quién dependemos?</flux:text>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Clientes que pagaron</flux:text><flux:heading size="lg">{{ $num($k['clientes']) }}</flux:heading></div>
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Compraron por primera vez</flux:text><flux:heading size="lg">{{ $num($k['nuevos']) }}</flux:heading></div>
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Ya habían comprado antes</flux:text><flux:heading size="lg">{{ $num($k['recurrentes']) }}</flux:heading></div>
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Peso de los 10 mayores</flux:text><flux:heading size="lg">{{ $pct($c['pctTop10']) }}</flux:heading></div>
            </div>
            <flux:text class="-mt-2 text-xs text-zinc-500">
                Primera vez: su primer pago aprobado de toda la historia cae dentro del rango. Peso de los 10 mayores: qué parte del ingreso aportan los 10 clientes que más pagaron; si es alto, perder uno afecta bastante.
                {{ $num($c['conVariasCompras']) }} clientes pagaron más de una vez en el rango: son la base natural para fidelización.
            </flux:text>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Mayores clientes del rango</flux:heading>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500">
                            <tr><th class="py-2 pr-4">#</th><th class="pr-4">Cliente</th><th class="pr-4">Identificación</th><th class="pr-4">Empresa</th><th class="pr-4">Ciudad</th><th class="pr-4 text-right">Pagos</th><th class="pr-4 text-right">Ingreso</th><th class="text-right">% del total</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($pagClientes as $f)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="cli-{{ $pagClientes->currentPage() }}-{{ $loop->index }}">
                                    <td class="py-2 pr-4 text-zinc-500">{{ $pagClientes->firstItem() + $loop->index }}</td>
                                    <td class="pr-4 font-medium">{{ $f['nombre'] }}</td>
                                    <td class="pr-4 whitespace-nowrap">{{ $f['identificacion'] ?: '—' }}</td>
                                    <td class="pr-4">{{ $f['empresa'] ?: '—' }}</td>
                                    <td class="pr-4">{{ $f['ciudad'] ?: '—' }}</td>
                                    <td class="pr-4 text-right">{{ $num($f['pagos']) }}</td>
                                    <td class="pr-4 text-right">{{ $dinero($f['ingreso']) }}</td>
                                    <td class="text-right">{{ $pct($f['pct']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-paginador :paginador="$pagClientes" />
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Todos los clientes que pagaron en el rango, del que más dinero aportó al que menos. Útil para atención personalizada y para detectar compras corporativas. Si ves «Sin nombre», ejecuta la recarga completa de pagos para traer los nombres.
                </flux:text>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Sector económico</flux:heading>
                    @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porSector, 'nombre' => 'sectores', 'titulo' => 'Sector'])
                    <flux:text class="mt-2 text-xs text-zinc-500">A qué sectores pertenecen quienes pagan: dónde ya hay tracción y qué sectores faltan por atender.</flux:text>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Persona natural vs. jurídica</flux:heading>
                    @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porPersona, 'nombre' => 'personas', 'titulo' => 'Tipo'])
                    <flux:text class="mt-2 text-xs text-zinc-500">Si compran más personas o empresas. Cambia el mensaje, el precio y la forma de venta (individual frente a corporativa).</flux:text>
                </div>
            </div>
        @endif

        {{-- ============ COBRO Y PAGOS ============ --}}
        @if ($pestana === 'cobro')
            <flux:text class="-mt-2 text-sm text-zinc-500">¿Estamos cobrando bien? ¿Dónde se pierde dinero?</flux:text>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Tasa de aprobación</flux:text><flux:heading size="lg">{{ $pct($k['aprobacion']) }}</flux:heading></div>
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Dinero no cobrado (fallidos)</flux:text>
                    <flux:heading size="lg">{{ $dinero((float) ($this->estados['failed']['monto'] ?? 0)) }}</flux:heading>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:text class="text-sm text-zinc-500">Reembolsado</flux:text>
                    <flux:heading size="lg">{{ $dinero((float) ($this->estados['refunded']['monto'] ?? 0)) }}</flux:heading>
                </div>
                <div class="{{ $tarjeta }}"><flux:text class="text-sm text-zinc-500">Descuentos otorgados</flux:text><flux:heading size="lg">{{ $dinero($k['descuentos']) }}</flux:heading></div>
            </div>
            <flux:text class="-mt-2 text-xs text-zinc-500">
                Tasa de aprobación: de los intentos de pago del rango, cuántos terminaron aprobados frente a fallidos. Dinero no cobrado: monto de los intentos que fallaron; es dinero que el cliente quiso pagar y no entró.
            </flux:text>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Estado de los pagos</flux:heading>
                    <table class="mt-3 w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500"><tr><th class="py-2">Estado</th><th class="text-right">Pagos</th><th class="text-right">Monto</th></tr></thead>
                        <tbody>
                            @foreach ($this->estados as $e)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="est-{{ $loop->index }}">
                                    <td class="py-2">{{ $e['etiqueta'] }}</td><td class="text-right">{{ $num($e['pagos']) }}</td><td class="text-right">{{ $dinero($e['monto']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <flux:text class="mt-2 text-xs text-zinc-500">Todos los intentos de pago del rango. Los reembolsos restan del ingreso cobrado.</flux:text>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Por qué fallan los pagos</flux:heading>
                    @if ($this->fallos === [])
                        <flux:text class="mt-3 text-sm text-zinc-500">No hubo pagos fallidos en el rango.</flux:text>
                    @else
                        @php $pagFallos = $this->paginar($this->fallos, 'fallos'); @endphp
                        <table class="mt-3 w-full text-left text-sm">
                            <thead class="text-xs text-zinc-500"><tr><th class="py-2">Motivo</th><th class="text-right">Pagos</th><th class="text-right">Monto no cobrado</th></tr></thead>
                            <tbody>
                                @foreach ($pagFallos as $f)
                                    <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="fal-{{ $pagFallos->currentPage() }}-{{ $loop->index }}">
                                        <td class="py-2">{{ $f['motivo'] }}</td><td class="text-right">{{ $num($f['pagos']) }}</td><td class="text-right">{{ $dinero($f['monto']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <x-paginador :paginador="$pagFallos" />
                    @endif
                    <flux:text class="mt-2 text-xs text-zinc-500">Los motivos más frecuentes indican qué acción de recuperación priorizar (fondos, rechazo del banco, errores del medio de pago).</flux:text>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Cómo pagan</flux:heading>
                    <div wire:ignore class="mt-4 h-56"><canvas id="pagos-metodos-chart"></canvas></div>
                    <flux:text class="mt-2 text-xs text-zinc-500">Ingreso por medio de pago y franquicia de tarjeta. Si un medio concentra casi todo, una falla ahí frena las ventas.</flux:text>
                </div>
                <div class="{{ $tarjeta }}">
                    <flux:heading size="lg">Facturación electrónica</flux:heading>
                    @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->facturacion, 'nombre' => 'facturacion', 'titulo' => 'Estado ante la DIAN'])
                    <flux:text class="mt-2 text-xs text-zinc-500">Estado de la factura de los pagos aprobados. Los pendientes son ingreso ya cobrado cuya factura aún no se confirmó: revisar con contabilidad.</flux:text>
                </div>
            </div>
        @endif

        {{-- ============ UBICACIÓN ============ --}}
        @if ($pestana === 'ubicacion')
            <flux:text class="-mt-2 text-sm text-zinc-500">¿De dónde viene el dinero?</flux:text>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Ingreso por país</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="pagos-paises-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">Un país distinto a Colombia con ingreso relevante puede justificar pauta o contenido propio para ese mercado.</flux:text>
            </div>

            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Ciudades principales</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porCiudad, 'nombre' => 'ciudades', 'titulo' => 'Ciudad'])
                <flux:text class="mt-2 text-xs text-zinc-500">Las 10 ciudades con más ingreso: sirve para segmentar la pauta y elegir sedes de eventos presenciales.</flux:text>
            </div>
        @endif
    @endif
</div>

@script
<script>
    const charts = {};

    const upsert = (id, config) => {
        const canvas = document.getElementById(id);
        if (! canvas) return;
        if (charts[id]) charts[id].destroy();
        charts[id] = new window.Chart(canvas, config);
    };

    const horizontal = (max) => ({
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { x: { max: max * 1.25 } },
    });

    const barras = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, layout: { padding: { top: 20 } } };

    const renderAll = (d) => {
        upsert('pagos-mensual-chart', {
            data: {
                labels: d.mensual.map(m => m.label),
                datasets: [
                    { type: 'bar', label: 'Ingreso', data: d.mensual.map(m => m.ingreso), backgroundColor: '#1e3a5f', yAxisID: 'y', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) },
                    { type: 'line', label: 'Pagos', data: d.mensual.map(m => m.pagos), borderColor: '#d4a017', pointBackgroundColor: '#d4a017', yAxisID: 'y1', datalabels: { display: false } },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y1: { position: 'right', grid: { drawOnChartArea: false }, beginAtZero: true } }, layout: { padding: { top: 20 } } },
        });

        upsert('pagos-diaria-chart', {
            type: 'line',
            data: { labels: d.diaria.map(x => x.label), datasets: [{ label: 'Ingreso', data: d.diaria.map(x => x.ingreso), borderColor: '#1e3a5f', backgroundColor: 'rgba(30,58,95,0.1)', fill: true, tension: 0.2, pointRadius: 2, datalabels: { display: false } }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } },
        });

        const wrap = document.getElementById('pagos-productos-chart-wrap');
        if (wrap) wrap.style.height = Math.max(200, d.productos.length * 34) + 'px';
        upsert('pagos-productos-chart', {
            type: 'bar',
            data: { labels: d.productos.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.productos.map(x => x.ingreso), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraHorizontal(window.chartLabels.moneda) }] },
            options: horizontal(Math.max(1, ...d.productos.map(x => x.ingreso))),
        });

        upsert('pagos-metodos-chart', {
            type: 'bar',
            data: { labels: d.metodos.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.metodos.map(x => x.ingreso), backgroundColor: '#d4a017', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) }] },
            options: barras,
        });

        upsert('pagos-paises-chart', {
            type: 'bar',
            data: { labels: d.paises.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.paises.map(x => x.ingreso), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) }] },
            options: barras,
        });
    };

    renderAll(@js($this->datosGraficos()));

    // Cada pestaña trae sus propios canvas: se espera a que Livewire termine de pintar el DOM.
    $wire.on('pagos-chart-update', (payload) => requestAnimationFrame(() => requestAnimationFrame(() => renderAll(payload))));
</script>
@endscript
