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
            <flux:field class="w-64">
                <flux:label>Origen de la venta</flux:label>
                <flux:select wire:model.live="origen">
                    <option value="nuevas">Nuevas (registradas en Krayin)</option>
                    <option value="migradas">Migradas de Bitrix</option>
                    <option value="todas">Todas</option>
                </flux:select>
            </flux:field>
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
            El cruce se hace primero por la referencia de pago de ePayco, que es exacta, y si la venta no la tiene o no aparece, por el correo, teléfono o documento del cliente (comparados como huellas, sin guardar esos datos en claro).
            Cobrada: ese contacto tiene un pago aprobado. Sin pago: existe en el portal pero no ha pagado. No está en el portal: ningún cliente coincide, o pagó con otros datos. Sin contacto en el CRM ({{ $num($r['sin_contacto']) }}): el lead no tiene datos para cruzar.
        </flux:text>

        {{-- Nuevas vs. migradas --}}
        @php $cmp = $this->comparativo; @endphp
        <div class="{{ $tarjeta }}">
            <flux:heading size="lg">Ventas nuevas vs. migradas de Bitrix</flux:heading>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-zinc-500">
                        <tr><th class="py-2 pr-4">Origen</th><th class="pr-4 text-right">Ganadas</th><th class="pr-4 text-right">Cobradas</th><th class="pr-4 text-right">% cobrado</th><th class="pr-4 text-right">Por revisar</th><th class="pr-4 text-right">Valor en el CRM</th><th class="text-right">Cobrado en el portal</th></tr>
                    </thead>
                    <tbody>
                        @foreach (['nuevas' => 'Nuevas (registradas en Krayin)', 'migradas' => 'Migradas de Bitrix'] as $clave => $etiqueta)
                            @php $x = $cmp[$clave]; $revisar = $x['sin_pago'] + $x['no_registrado']; @endphp
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="cmp-{{ $clave }}">
                                <td class="py-2 pr-4 font-medium">{{ $etiqueta }}</td>
                                <td class="pr-4 text-right">{{ $num($x['ganadas']) }}</td>
                                <td class="pr-4 text-right">{{ $num($x['cobradas']) }}</td>
                                <td class="pr-4 text-right">{{ $x['ganadas'] > 0 ? number_format($x['cobradas'] / $x['ganadas'] * 100, 1).'%' : '—' }}</td>
                                <td class="pr-4 text-right {{ $revisar > 0 && $clave === 'nuevas' ? 'text-amber-600' : '' }}">{{ $num($revisar) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($x['valor_crm']) }}</td>
                                <td class="text-right">{{ $dinero($x['cobrado']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div wire:ignore class="mt-4 h-48"><canvas id="cruce-origenes-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Las ventas migradas vienen del CRM anterior (Bitrix) y se hicieron en gran parte cuando el portal no operaba
                @if ($this->portalDesde()) (su primer pago aprobado es del {{ $this->portalDesde() }}) @endif
                , así que no se espera que todas estén en él: solo las nuevas deberían tener siempre su pago. Las migradas que sí aparecen cobradas se enlazan por la referencia de ePayco.
                La pantalla muestra por defecto solo las nuevas; cambia el filtro «Origen de la venta» para ver las demás.
            </flux:text>
        </div>

        {{-- Gráficos --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">¿Qué pasó con las ventas ganadas?</flux:heading>
                <div wire:ignore class="mx-auto mt-4 h-64 max-w-sm"><canvas id="cruce-estados-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cuántas ventas ganadas en el CRM ya tienen su pago (verde), cuáles esperan pago (ámbar), cuáles no aparecen en el portal (rojo) y cuáles no se pueden cruzar por falta de datos del contacto (gris).
                </flux:text>
            </div>
            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Dinero en juego por estado</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="cruce-valor-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Valor registrado en el CRM para cada estado. Las barras ámbar y roja son el dinero vendido que todavía no se ve cobrado en el portal: es lo que más urge perseguir.
                </flux:text>
            </div>
        </div>

        <div class="{{ $tarjeta }}">
            <flux:heading size="lg">Lo vendido en el CRM vs. lo cobrado, por mes</flux:heading>
            <div wire:ignore class="mt-4 h-72"><canvas id="cruce-mensual-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Para cada mes de venta, el valor que registró el CRM frente a lo que se cobró de esas ventas. Si la barra dorada queda muy por debajo de la azul, ese mes se vendió mucho más de lo que ha entrado.
            </flux:text>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Cobradas vs. por revisar, por vendedor</flux:heading>
                <div wire:ignore id="cruce-vendedores-chart-wrap" class="mt-4"><canvas id="cruce-vendedores-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cuántas de las ventas de cada vendedor ya están cobradas y cuántas hay que revisar. Muestra dónde se concentra el seguimiento pendiente.
                </flux:text>
            </div>
            <div class="{{ $tarjeta }}">
                <flux:heading size="lg">Antigüedad de lo que no se ha cobrado</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="cruce-antiguedad-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Días transcurridos desde la venta para las ventas «por revisar». Entre más antiguas, menos probable que se cobren: prioriza las del extremo derecho.
                </flux:text>
            </div>
        </div>

        <div class="{{ $tarjeta }}">
            <flux:heading size="lg">Cobros sin venta en el CRM, por producto</flux:heading>
            <div wire:ignore id="cruce-sincrm-chart-wrap" class="mt-4"><canvas id="cruce-sincrm-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Qué productos se están cobrando sin que haya una venta ganada asociada en el CRM (cantidad de pagos, los 10 principales). Indica qué se vende solo por la web y qué ventas nadie está registrando.
            </flux:text>
        </div>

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
                        <tr><th class="py-2 pr-4">Fecha</th><th class="pr-4">Negociación</th><th class="pr-4">Cliente</th><th class="pr-4">Identificación</th><th class="pr-4">Vendedor</th><th class="pr-4 text-right">Valor CRM</th><th class="pr-4 text-right">Cobrado</th><th class="pr-4">Estado</th><th>Cruce</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($pagVentas as $l)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="venta-{{ $l['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $l['fecha'] }}</td>
                                <td class="pr-4">{{ $l['titulo'] }}</td>
                                <td class="pr-4">
                                    <div class="font-medium">{{ $l['cliente']['nombre'] ?? '—' }}</div>
                                    @if (! empty($l['cliente']['empresa']))<div class="text-xs text-zinc-500">{{ $l['cliente']['empresa'] }}</div>@endif
                                </td>
                                <td class="pr-4 whitespace-nowrap">{{ $l['cliente']['documento'] ?? '—' }}</td>
                                <td class="pr-4">{{ $this->nombreVendedor($l['vendedor_id']) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($l['valor']) }}</td>
                                <td class="pr-4 text-right">{{ $dinero($l['cobrado']) }}</td>
                                <td class="pr-4 font-medium {{ $colores[$l['estado']] }}">{{ $etiquetas[$l['estado']] }}@if ($l['migrada'])<span class="ml-1 rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] font-normal text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Bitrix</span>@endif</td>
                                <td class="whitespace-nowrap text-xs text-zinc-500">{{ ['referencia' => 'Por referencia', 'contacto' => 'Por contacto'][$l['metodo']] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="py-4 text-center text-zinc-500">No hay ventas con ese estado en el rango.</td></tr>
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
                        <tr><th class="py-2 pr-4">Fecha de pago</th><th class="pr-4">Cliente</th><th class="pr-4">Identificación</th><th class="pr-4">Producto</th><th class="pr-4">País</th><th class="text-right">Monto</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($pagSinCrm as $p)
                            <tr class="border-t border-neutral-200 dark:border-neutral-700" wire:key="sc-{{ $p['id'] }}">
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $p['fecha'] }}</td>
                                <td class="pr-4">
                                    <div class="font-medium">{{ $p['cliente'] ?: '—' }}</div>
                                    @if (! empty($p['empresa']))<div class="text-xs text-zinc-500">{{ $p['empresa'] }}</div>@endif
                                </td>
                                <td class="pr-4 whitespace-nowrap">{{ $p['identificacion'] ?: '—' }}</td>
                                <td class="pr-4">{{ $p['producto'] }}</td>
                                <td class="pr-4">{{ $p['pais'] ?: '—' }}</td>
                                <td class="text-right">{{ $dinero((float) $p['monto']) }} {{ $p['moneda'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-zinc-500">Todos los pagos del rango corresponden a una venta del CRM.</td></tr>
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

@script
<script>
    const charts = {};

    const upsert = (id, config) => {
        const canvas = document.getElementById(id);
        if (! canvas) return;
        if (charts[id]) charts[id].destroy();
        charts[id] = new window.Chart(canvas, config);
    };

    const colores = { cobrada: '#16a34a', sin_pago: '#d97706', no_registrado: '#dc2626', sin_contacto: '#a1a1aa' };
    const alto = (id, n) => { const w = document.getElementById(id); if (w) w.style.height = Math.max(200, n * 34) + 'px'; };
    const barras = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, layout: { padding: { top: 20 } } };

    const renderAll = (d) => {
        if (! d) return;

        upsert('cruce-estados-chart', {
            type: 'doughnut',
            data: { labels: d.estados.map(e => e.etiqueta), datasets: [{ data: d.estados.map(e => e.ventas), backgroundColor: d.estados.map(e => colores[e.estado]), datalabels: { display: true, color: '#fff', font: { size: 11, weight: 'bold' }, formatter: (v) => v > 0 ? v : '' } }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        });

        upsert('cruce-valor-chart', {
            type: 'bar',
            data: { labels: d.estados.map(e => e.etiqueta), datasets: [{ label: 'Valor en el CRM', data: d.estados.map(e => e.valor), backgroundColor: d.estados.map(e => colores[e.estado]), datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) }] },
            options: barras,
        });

        upsert('cruce-mensual-chart', {
            type: 'bar',
            data: { labels: d.mensual.map(m => m.label), datasets: [
                { label: 'Vendido en el CRM', data: d.mensual.map(m => m.crm), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) },
                { label: 'Cobrado en el portal', data: d.mensual.map(m => m.cobrado), backgroundColor: '#d4a017', datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda) },
            ] },
            options: { responsive: true, maintainAspectRatio: false, layout: { padding: { top: 20 } } },
        });

        upsert('cruce-origenes-chart', {
            type: 'bar',
            data: { labels: d.origenes.map(o => o.origen), datasets: [
                { label: 'Cobrada', data: d.origenes.map(o => o.cobrada), backgroundColor: colores.cobrada, datalabels: { display: false } },
                { label: 'Sin pago', data: d.origenes.map(o => o.sin_pago), backgroundColor: colores.sin_pago, datalabels: { display: false } },
                { label: 'No está en el portal', data: d.origenes.map(o => o.no_registrado), backgroundColor: colores.no_registrado, datalabels: { display: false } },
                { label: 'Sin contacto', data: d.origenes.map(o => o.sin_contacto), backgroundColor: colores.sin_contacto, datalabels: { display: false } },
            ] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: { x: { stacked: true }, y: { stacked: true } }, plugins: { legend: { position: 'bottom' } } },
        });

        alto('cruce-vendedores-chart-wrap', d.vendedores.length + 3);
        upsert('cruce-vendedores-chart', {
            type: 'bar',
            data: { labels: d.vendedores.map(v => v.nombre), datasets: [
                { label: 'Cobradas', data: d.vendedores.map(v => v.cobradas), backgroundColor: colores.cobrada, datalabels: { display: false } },
                { label: 'Por revisar', data: d.vendedores.map(v => v.revisar), backgroundColor: colores.sin_pago, datalabels: { display: false } },
                { label: 'Sin contacto', data: d.vendedores.map(v => v.otras), backgroundColor: colores.sin_contacto, datalabels: { display: false } },
            ] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: { x: { stacked: true }, y: { stacked: true } }, plugins: { legend: { position: 'bottom' } } },
        });

        upsert('cruce-antiguedad-chart', {
            type: 'bar',
            data: { labels: d.antiguedad.map(a => a.etiqueta), datasets: [{ label: 'Ventas por revisar', data: d.antiguedad.map(a => a.ventas), backgroundColor: ['#16a34a', '#d4a017', '#d97706', '#dc2626'], datalabels: window.chartLabels.barraVertical(window.chartLabels.numero) }] },
            options: barras,
        });

        alto('cruce-sincrm-chart-wrap', d.sinCrm.length);
        upsert('cruce-sincrm-chart', {
            type: 'bar',
            data: { labels: d.sinCrm.map(x => x.producto), datasets: [{ label: 'Pagos', data: d.sinCrm.map(x => x.pagos), backgroundColor: '#1e3a5f', datalabels: window.chartLabels.barraHorizontal(window.chartLabels.numero) }] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { max: Math.max(1, ...d.sinCrm.map(x => x.pagos)) * 1.25 } } },
        });
    };

    renderAll(@js($this->tieneContactos() && $this->hayPagos() ? $this->graficos : null));

    $wire.on('cruce-chart-update', (payload) => requestAnimationFrame(() => requestAnimationFrame(() => renderAll(payload))));
</script>
@endscript
