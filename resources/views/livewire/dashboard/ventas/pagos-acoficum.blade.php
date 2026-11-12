<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Ventas — Pagos Acoficum</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Lo que realmente se cobró en el Portal de Pagos y qué se pagó. Rango: {{ $desde ?: '—' }} — {{ $hasta ?: '—' }} ({{ $this->diasEnRango() }} días)
            @if ($this->ultimaSincronizacion())
                · Sincronizado {{ $this->ultimaSincronizacion()->diffForHumans() }}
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
        @endphp

        @if ($snapshot && $snapshot->status !== 'ok')
            <flux:callout icon="exclamation-triangle" :color="$snapshot->status === 'error' ? 'red' : 'amber'" heading="La última actualización no terminó bien">
                {{ $snapshot->error_message }}
            </flux:callout>
        @endif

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
            Los montos de monedas distintas nunca se suman: toda la pantalla se calcula para la moneda elegida.
        </flux:text>

        {{-- KPIs --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Ingreso cobrado</flux:text>
                <flux:heading size="lg">{{ $dinero($k['ingreso']) }}</flux:heading>
                @if ($k['crecimiento'] !== null)
                    <flux:text class="text-xs {{ $k['crecimiento'] >= 0 ? 'text-green-600' : 'text-red-600' }}">
                        {{ $k['crecimiento'] >= 0 ? '▲ +' : '▼ ' }}{{ number_format($k['crecimiento'], 1) }}% vs. período anterior ({{ $dinero($k['anterior']) }})
                    </flux:text>
                @else
                    <flux:text class="text-xs text-zinc-500">Sin período anterior comparable</flux:text>
                @endif
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Pagos aprobados</flux:text>
                <flux:heading size="lg">{{ $num($k['pagos']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Ticket promedio</flux:text>
                <flux:heading size="lg">{{ $dinero($k['ticket']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Tasa de aprobación</flux:text>
                <flux:heading size="lg">{{ $pct($k['aprobacion']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Clientes que pagaron</flux:text>
                <flux:heading size="lg">{{ $num($k['clientes']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Clientes nuevos</flux:text>
                <flux:heading size="lg">{{ $num($k['nuevos']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Clientes que ya habían comprado</flux:text>
                <flux:heading size="lg">{{ $num($k['recurrentes']) }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Descuentos otorgados</flux:text>
                <flux:heading size="lg">{{ $dinero($k['descuentos']) }}</flux:heading>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Ingreso cobrado: suma de los pagos aprobados con fecha de pago dentro del rango, comparada contra un período anterior de la misma duración.
            Tasa de aprobación: de los intentos de pago del rango, cuántos terminaron aprobados frente a fallidos. Clientes nuevos: su primer pago aprobado de toda la historia cae dentro del rango.
            Descuentos otorgados: valor descontado por cupones en los pagos aprobados.
        </flux:text>

        {{-- Tendencia --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Ingreso cobrado por mes</flux:heading>
            <div wire:ignore class="mt-4 h-72"><canvas id="pagos-mensual-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Muestra cuánto dinero entró cada mes y cuántos pagos lo componen. Sirve para ver estacionalidad (por ejemplo, picos por congresos o campañas) y decidir cuándo reforzar la promoción.
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Ingreso cobrado por día</flux:heading>
            <div wire:ignore class="mt-4 h-64"><canvas id="pagos-diaria-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Cada punto es el ingreso de un día. Los saltos suelen coincidir con campañas, correos o cierres de inscripción: úsalo para medir qué acción movió realmente el cobro.
            </flux:text>
        </div>

        {{-- Productos --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Qué se está pagando: ingreso por producto</flux:heading>
            <div wire:ignore id="pagos-productos-chart-wrap" class="mt-4"><canvas id="pagos-productos-chart"></canvas></div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500">
                        <tr><th class="py-2 pr-4">Producto</th><th class="pr-4 text-right">Pagos</th><th class="pr-4 text-right">Clientes</th><th class="pr-4 text-right">Ticket</th><th class="pr-4 text-right">Ingreso</th><th class="text-right">% del total</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($this->porProducto as $f)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="prod-{{ $loop->index }}">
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
            <flux:text class="mt-2 text-xs text-zinc-500">
                Qué productos generan el dinero y cuáles solo aportan volumen. Un producto con muchos pagos pero ticket bajo pide revisar precio; uno con pocos pagos y ticket alto es candidato a más promoción. Complementa "Productos más vendidos" del CRM con lo efectivamente cobrado.
            </flux:text>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Pago único vs. suscripción</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porTipo, 'titulo' => 'Modalidad'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cuánto del ingreso es de una sola vez y cuánto se repite. El ingreso por suscripción es más predecible; el único depende de captar clientes nuevos cada vez.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Cómo pagan</flux:heading>
                <div wire:ignore class="mt-4 h-56"><canvas id="pagos-metodos-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Medios de pago y franquicia de tarjeta. Si un medio concentra casi todo el ingreso, un fallo en él afecta las ventas; si uno sub-utilizado tiene buena aprobación, vale la pena promoverlo.
                </flux:text>
            </div>
        </div>

        {{-- Estados y fallos --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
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
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Todos los intentos de pago del rango. El monto de los fallidos es dinero que se quiso cobrar y no entró; los reembolsos restan del ingreso cobrado.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Por qué fallan los pagos</flux:heading>
                @if ($this->fallos === [])
                    <flux:text class="mt-3 text-sm text-zinc-500">No hubo pagos fallidos en el rango.</flux:text>
                @else
                    <table class="mt-3 w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500"><tr><th class="py-2">Motivo</th><th class="text-right">Pagos</th><th class="text-right">Monto no cobrado</th></tr></thead>
                        <tbody>
                            @foreach ($this->fallos as $f)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="fal-{{ $loop->index }}">
                                    <td class="py-2">{{ $f['motivo'] }}</td><td class="text-right">{{ $num($f['pagos']) }}</td><td class="text-right">{{ $dinero($f['monto']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Los motivos más frecuentes indican dónde se pierde dinero que el cliente sí quería pagar (fondos, rechazo del banco, errores del medio de pago) y qué acción de recuperación priorizar.
                </flux:text>
            </div>
        </div>

        {{-- Dónde están los clientes --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Ingreso por país</flux:heading>
                <div wire:ignore class="mt-4 h-56"><canvas id="pagos-paises-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    De dónde viene el dinero. Un país distinto a Colombia con ingreso relevante puede justificar pauta o contenido propio para ese mercado.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Ciudades principales</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porCiudad, 'titulo' => 'Ciudad'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las 10 ciudades con más ingreso. Sirve para dirigir la segmentación geográfica de la pauta y los eventos presenciales.
                </flux:text>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Sectores económicos</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porSector, 'titulo' => 'Sector'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    A qué sectores pertenecen quienes pagan. Marca dónde ya hay tracción y qué sectores están sin atender para orientar mensajes y alianzas.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Persona natural vs. jurídica</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->porPersona, 'titulo' => 'Tipo'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Si compran más personas o empresas. Cambia el tipo de mensaje, el precio y la forma de venta (individual frente a corporativa).
                </flux:text>
            </div>
        </div>

        {{-- Clientes: concentración y recurrencia --}}
        @php $c = $this->clientes; @endphp
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Concentración y recompra de clientes</flux:heading>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <div><flux:text class="text-sm text-zinc-500">Peso de los 10 mayores clientes</flux:text><flux:heading size="lg">{{ $pct($c['pctTop10']) }}</flux:heading></div>
                <div><flux:text class="text-sm text-zinc-500">Clientes con más de un pago</flux:text><flux:heading size="lg">{{ $num($c['conVariasCompras']) }}</flux:heading></div>
                <div><flux:text class="text-sm text-zinc-500">Clientes que pagaron</flux:text><flux:heading size="lg">{{ $num($k['clientes']) }}</flux:heading></div>
            </div>
            @if ($c['top'] !== [])
                <table class="mt-4 w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500"><tr><th class="py-2">Cliente</th><th class="text-right">Pagos</th><th class="text-right">Ingreso</th><th class="text-right">% del total</th></tr></thead>
                    <tbody>
                        @foreach ($c['top'] as $f)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="cli-{{ $loop->index }}">
                                <td class="py-2">{{ $f['nombre'] }}</td><td class="text-right">{{ $num($f['pagos']) }}</td><td class="text-right">{{ $dinero($f['ingreso']) }}</td><td class="text-right">{{ $pct($f['pct']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <flux:text class="mt-2 text-xs text-zinc-500">
                Si pocos clientes aportan gran parte del ingreso, perder uno pesa mucho. Los clientes con más de un pago son la base para programas de fidelización. Los clientes se numeran de forma anónima: esta pantalla no muestra datos personales.
            </flux:text>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Cupones usados</flux:heading>
                @if ($this->cupones === [])
                    <flux:text class="mt-3 text-sm text-zinc-500">No se usaron cupones en el rango.</flux:text>
                @else
                    <table class="mt-3 w-full text-left text-sm">
                        <thead class="text-xs text-zinc-500"><tr><th class="py-2">Cupón</th><th class="text-right">Usos</th><th class="text-right">Ingreso</th><th class="text-right">Descuento</th></tr></thead>
                        <tbody>
                            @foreach ($this->cupones as $f)
                                <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="cup-{{ $loop->index }}">
                                    <td class="py-2">{{ $f['nombre'] }}</td><td class="text-right">{{ $num($f['pagos']) }}</td><td class="text-right">{{ $dinero($f['ingreso']) }}</td><td class="text-right">{{ $dinero($f['descuento']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Qué cupones realmente generan ventas y cuánto cuesta cada uno en descuento. Ayuda a decidir cuáles repetir y cuáles retirar.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Facturación electrónica</flux:heading>
                @include('livewire.dashboard.ventas.partials.pagos-tabla', ['filas' => $this->facturacion, 'titulo' => 'Estado ante la DIAN'])
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Estado de la factura electrónica de los pagos aprobados. Los pagos que siguen pendientes son ingreso ya cobrado cuya factura aún no se confirmó: conviene revisarlos con contabilidad.
                </flux:text>
            </div>
        </div>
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

    const altoWrap = (id, n) => {
        const wrap = document.getElementById(id);
        if (wrap) wrap.style.height = Math.max(200, n * 34) + 'px';
    };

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

        altoWrap('pagos-productos-chart-wrap', d.productos.length);
        upsert('pagos-productos-chart', {
            type: 'bar',
            data: { labels: d.productos.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.productos.map(x => x.ingreso), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraHorizontal(window.chartLabels.moneda) }] },
            options: horizontal(Math.max(1, ...d.productos.map(x => x.ingreso))),
        });

        upsert('pagos-metodos-chart', {
            type: 'bar',
            data: { labels: d.metodos.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.metodos.map(x => x.ingreso), backgroundColor: '#d4a017', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, layout: { padding: { top: 20 } } },
        });

        upsert('pagos-paises-chart', {
            type: 'bar',
            data: { labels: d.paises.map(x => x.nombre), datasets: [{ label: 'Ingreso', data: d.paises.map(x => x.ingreso), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, layout: { padding: { top: 20 } } },
        });
    };

    renderAll(@js($this->datosGraficos()));

    $wire.on('pagos-chart-update', (payload) => renderAll(payload));
</script>
@endscript
