<div class="flex flex-col gap-6">
    {{-- Exportar a PDF vía impresión del navegador ("Guardar como PDF"): conserva los
         gráficos Chart.js tal como se ven en pantalla, sin generar imágenes en servidor. --}}
    <style>
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            [data-flux-sidebar], [data-flux-header], [data-flux-sidebar-backdrop] { display: none !important; }
            [data-flux-main] { padding: 0 !important; margin: 0 !important; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background: #fff !important; }
            .rounded-xl { break-inside: avoid; }
            .overflow-x-auto { overflow: visible !important; }
        }
    </style>

    @if ($source === 'crm_acoficum')
        <x-pestanas-acoficum />
    @endif

    <div class="flex items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">Ventas — {{ $this->titulo }}</flux:heading>
            <flux:text class="mt-1 text-zinc-500">
                Rango: {{ $desde }} — {{ $hasta }} ({{ $this->diasEnRango() }} días)
            </flux:text>
        </div>
        @if ($snapshot && $snapshot->status !== 'error')
            <flux:button icon="arrow-down-tray" size="sm" class="print:hidden" onclick="window.print()">Exportar PDF</flux:button>
        @endif
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para el CRM de ventas. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @elseif ($snapshot->status === 'error')
        <flux:callout icon="exclamation-triangle" color="red" heading="Error en la última actualización">
            {{ $snapshot->error_message }}
        </flux:callout>
    @else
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

        {{-- KPIs del mockup original (Ingreso Total, Negociaciones Ganadas, Ticket
             Promedio, Tiempo Promedio de Cierre, Crecimiento vs. Período Anterior)
             + Meta Comercial como sexta tarjeta (cambio acordado con el usuario:
             va en los KPIs porque es la primera comparativa que se ve, ver
             CLAUDE.md sección 6.1). --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Ingreso Total</flux:text>
                <flux:heading size="lg">${{ number_format($this->ingresoTotal, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Negociaciones Ganadas</flux:text>
                <flux:heading size="lg">{{ number_format($this->negociacionesFiltradas->count(), 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Ticket Promedio</flux:text>
                <flux:heading size="lg">${{ number_format($this->ticketPromedio, 0, ',', '.') }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Tiempo Promedio de Cierre</flux:text>
                <flux:heading size="lg">{{ $this->tiempoPromedioCierre === null ? '—' : number_format($this->tiempoPromedioCierre, 1).' días' }}</flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:text class="text-sm text-zinc-500">Crecimiento vs. Período Anterior</flux:text>
                <flux:heading size="lg" class="{{ $this->crecimientoPct === null ? '' : ($this->crecimientoPct >= 0 ? 'text-green-600' : 'text-red-600') }}">
                    {{ $this->crecimientoPct === null ? '—' : number_format($this->crecimientoPct, 1).'%' }}
                </flux:heading>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <div class="flex items-start justify-between">
                    <flux:text class="text-sm text-zinc-500">Meta Comercial</flux:text>
                    <button type="button" wire:click="$toggle('mostrarConfigMeta')" class="flex items-center gap-1 text-xs font-medium text-amber-600 hover:text-amber-700">
                        <flux:icon name="cog-6-tooth" class="size-4" />
                        Configurar meta
                    </button>
                </div>
                <flux:heading size="lg">
                    {{ $this->pctCumplimiento === null ? '—' : number_format($this->pctCumplimiento, 2).'%' }}
                </flux:heading>
                @if ($this->pctCumplimiento === null)
                    <flux:text class="text-xs text-amber-600">Sin meta configurada</flux:text>
                @endif
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Ticket Promedio: valor promedio de cada negociación ganada en el rango seleccionado.
            Tiempo Promedio de Cierre: cuántos días pasan en promedio desde que se crea la negociación hasta su fecha de venta.
            Crecimiento: cuánto subió o bajó el ingreso comparado contra un período anterior de la misma duración (ej. semana vs. semana pasada, mes vs. mes pasado).
            Meta Comercial: % de cumplimiento del ingreso del rango contra la meta configurada (prorrateada por día). Usa el botón "Configurar meta" de esa tarjeta para crear/editar metas mensuales.
        </flux:text>

        @if ($mostrarConfigMeta)
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Configurar meta mensual</flux:heading>
                <form wire:submit="guardarMeta" class="mt-3 flex flex-wrap items-end gap-3">
                    <flux:field class="w-28">
                        <flux:label>Año</flux:label>
                        <flux:input type="number" wire:model="metaAno" />
                    </flux:field>
                    <flux:field class="w-28">
                        <flux:label>Mes</flux:label>
                        <flux:select wire:model="metaMes">
                            @foreach (['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'] as $i => $nombre)
                                <option value="{{ $i + 1 }}">{{ $nombre }}</option>
                            @endforeach
                        </flux:select>
                    </flux:field>
                    <flux:field class="w-48">
                        <flux:label>Meta ($)</flux:label>
                        <flux:input type="number" step="0.01" wire:model="metaMonto" />
                    </flux:field>
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </form>

                @if ($this->metasConfiguradas->isNotEmpty())
                    <div class="mt-4 max-h-48 overflow-y-auto text-sm">
                        <table class="w-full">
                            <thead class="text-left text-zinc-500">
                                <tr><th class="py-1">Mes</th><th class="py-1">Meta</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($this->metasConfiguradas as $meta)
                                    <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                        <td class="py-1">{{ sprintf('%04d-%02d', $meta->year, $meta->month) }}</td>
                                        <td class="py-1">${{ number_format($meta->target_amount, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        {{-- Comparativa Meta vs. Ingreso: es lo primero que se compara al
             entrar a la página (a pedido explícito del usuario), por eso va
             inmediatamente después de los KPIs y no al final. --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Meta Comercial</flux:heading>
            <flux:text class="mt-2 text-sm text-zinc-500">Meta del rango ({{ number_format($this->diasEnRango() / 30.4, 1) }} meses)</flux:text>
            <flux:heading size="md">${{ number_format($this->metaRango, 0, ',', '.') }}</flux:heading>
            <flux:text class="mt-2 text-sm text-zinc-500">Ingreso del rango</flux:text>
            <flux:heading size="md">${{ number_format($this->ingresoTotal, 0, ',', '.') }}</flux:heading>
            <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                <div class="h-full bg-green-500" style="width: {{ min(100, $this->pctCumplimiento ?? 0) }}%"></div>
            </div>
            <flux:heading size="lg" class="mt-2">{{ $this->pctCumplimiento === null ? '—' : number_format($this->pctCumplimiento, 2).'%' }}</flux:heading>
            <flux:text class="mt-2 text-xs text-zinc-500">Meta Mensual: el objetivo de ingreso que definió la dirección comercial por mes. % Cumplimiento: qué tan cerca (o lejos) está el ingreso del rango seleccionado de la meta correspondiente a esos días.</flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Tendencia de ingresos mensuales</flux:heading>
            <div wire:ignore class="mt-4 h-80">
                <canvas id="ventas-mensual-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Compara el ingreso de cada mes del año en curso contra la meta mensual configurada, para detectar de un vistazo qué meses estuvieron por encima o por debajo de lo esperado. No cambia con el filtro Desde/Hasta.
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Ingreso por trimestre</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="ventas-trimestral-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Suma el ingreso de cada trimestre del año en curso y muestra si creció (verde ▲) o disminuyó (rojo ▼) frente al trimestre anterior. El T1 se compara contra el T4 del año pasado. El trimestre en curso aún está incompleto, así que su variación puede verse baja hasta que termine. No cambia con el filtro Desde/Hasta.
            </flux:text>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Ingreso por vendedor</flux:heading>
                <div wire:ignore class="mt-4 h-72"><canvas id="ventas-vendedor-ingreso-chart"></canvas></div>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Negociaciones por vendedor</flux:heading>
                <div wire:ignore class="mt-4 h-72"><canvas id="ventas-vendedor-negociaciones-chart"></canvas></div>
            </div>
        </div>
        <flux:text class="-mt-2 text-xs text-zinc-500">
            Compara quién genera más ingreso contra quién cierra más negociaciones — no siempre es la misma persona, y ambas cosas importan para decidir dónde reforzar el equipo.
        </flux:text>

        <div class="rounded-xl border border-neutral-200 dark:border-neutral-700">
            <div class="p-4">
                <flux:heading size="lg">Detalle por vendedor</flux:heading>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Vendedor</th>
                            <th class="px-4 py-2">Negociaciones Ganadas</th>
                            <th class="px-4 py-2">Ingreso Total Ganado</th>
                            <th class="px-4 py-2">Ticket Promedio</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->porVendedor as $fila)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="px-4 py-2">
                                    <a href="{{ route($source === 'crm_proderi' ? 'ventas.vendedores-proderi' : 'ventas.vendedores', ['vendedor' => $fila['vendedor_id']]) }}" wire:navigate class="font-medium text-amber-600 hover:underline">
                                        {{ $fila['vendedor'] }}
                                    </a>
                                </td>
                                <td class="px-4 py-2">{{ number_format($fila['negociaciones'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">${{ number_format($fila['ingreso'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">${{ number_format($fila['ticket_promedio'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr class="border-t border-neutral-200 font-semibold dark:border-neutral-700">
                            <td class="px-4 py-2">Total</td>
                            <td class="px-4 py-2">{{ number_format($this->negociacionesFiltradas->count(), 0, ',', '.') }}</td>
                            <td class="px-4 py-2">${{ number_format($this->ingresoTotal, 0, ',', '.') }}</td>
                            <td class="px-4 py-2">${{ number_format($this->ticketPromedio, 0, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="p-4 pt-0">
                <flux:text class="text-xs text-zinc-500">Detalle exacto por vendedor, con el ticket promedio de cada uno, para auditar los números detrás de los gráficos.</flux:text>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Tendencia diaria de ingreso</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="ventas-diaria-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">Muestra si las ventas del rango seleccionado se concentran en ciertos días o se distribuyen parejo.</flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Ingreso por día de la semana</flux:heading>
                <div wire:ignore class="mt-4 h-64"><canvas id="ventas-semana-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">Suma el ingreso del rango seleccionado por día de la semana, para saber qué días concentran más cierres.</flux:text>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Ventas por origen</flux:heading>
                <div wire:ignore id="ventas-origen-chart-wrap" class="mt-4"><canvas id="ventas-origen-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">Útil para saber en qué canal de captación invertir más, según de dónde vienen las ventas que sí se cierran.</flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Productos más vendidos</flux:heading>
                <div wire:ignore id="ventas-productos-chart-wrap" class="mt-4"><canvas id="ventas-productos-chart"></canvas></div>
                <flux:text class="mt-2 text-xs text-zinc-500">Qué productos o servicios se vendieron más en el rango seleccionado, por cantidad de unidades.</flux:text>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Proyección de ventas a cierre de año</flux:heading>
            <flux:text class="text-sm text-blue-600">Proyección de cierre de año: ${{ number_format($this->proyeccionCierreAno['cierre_ano'], 0, ',', '.') }}</flux:text>
            <div wire:ignore class="mt-4 h-64"><canvas id="ventas-proyeccion-chart"></canvas></div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Línea sólida = ingreso real ya cerrado en lo que va del año. Línea punteada = proyección hasta diciembre, extendiendo esa tendencia (regresión lineal simple). La banda alrededor de la proyección es el margen de error esperado — se ensancha entre más lejos proyecta, porque hay más incertidumbre. No considera estacionalidad ni campañas puntuales — úsala como referencia de hacia dónde va el año, no como cifra exacta. No cambia con el filtro Desde/Hasta.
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

    // Al imprimir/exportar PDF la página es más angosta que la pantalla y los canvas
    // conservan su ancho en píxeles (salían cortados). Se fuerza un ancho que quepa
    // en A4 con márgenes de 10 mm (~718px menos el padding de la tarjeta) y se
    // restaura al terminar. Los listeners viven en window: se reemplazan si el
    // componente se vuelve a montar (wire:navigate) para no acumularlos.
    const anchoImpresion = 660;
    window.__ventasPrint?.forEach(([evento, fn]) => window.removeEventListener(evento, fn));
    const antesDeImprimir = () => Object.values(charts).forEach(c => c.resize(anchoImpresion, c.height));
    const despuesDeImprimir = () => Object.values(charts).forEach(c => c.resize());
    window.addEventListener('beforeprint', antesDeImprimir);
    window.addEventListener('afterprint', despuesDeImprimir);
    window.__ventasPrint = [['beforeprint', antesDeImprimir], ['afterprint', despuesDeImprimir]];

    const renderAll = (d) => {
        upsert('ventas-mensual-chart', {
            data: {
                labels: d.tendenciaMensual.map(m => m.mes_label),
                datasets: [
                    {
                        type: 'bar',
                        label: 'Ingreso',
                        data: d.tendenciaMensual.map(m => m.ingreso),
                        backgroundColor: '#1e3a5f',
                        datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda),
                    },
                    { type: 'line', label: 'Meta mensual', data: d.tendenciaMensual.map(m => m.meta), borderColor: '#d4a017', borderDash: [6, 4], pointBackgroundColor: '#d4a017', datalabels: { display: false } },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });

        upsert('ventas-trimestral-chart', {
            type: 'bar',
            data: {
                labels: d.tendenciaTrimestral.map(t => t.label),
                datasets: [{
                    label: 'Ingreso',
                    data: d.tendenciaTrimestral.map(t => t.ingreso),
                    backgroundColor: d.tendenciaTrimestral.map(t => t.variacion === null ? '#1e3a5f' : (t.variacion >= 0 ? '#16a34a' : '#dc2626')),
                    datalabels: {
                        display: true, anchor: 'end', align: 'end', font: { size: 10 },
                        formatter: (valor, ctx) => {
                            const v = d.tendenciaTrimestral[ctx.dataIndex].variacion;
                            const linea = window.chartLabels.moneda(valor);
                            if (v === null) return linea;
                            return [linea, (v >= 0 ? '▲ +' : '▼ ') + v.toLocaleString('es-CO') + '% vs. anterior'];
                        },
                    },
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, layout: { padding: { top: 30 } } },
        });

        upsert('ventas-vendedor-ingreso-chart', {
            type: 'bar',
            data: {
                labels: d.porVendedor.map(v => v.vendedor),
                datasets: [{
                    label: 'Ingreso',
                    data: d.porVendedor.map(v => v.ingreso),
                    backgroundColor: '#1e3a5f',
                    datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda),
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });

        upsert('ventas-vendedor-negociaciones-chart', {
            type: 'bar',
            data: {
                labels: d.porVendedor.map(v => v.vendedor),
                datasets: [{
                    label: 'Negociaciones',
                    data: d.porVendedor.map(v => v.negociaciones),
                    backgroundColor: '#d4a017',
                    datalabels: window.chartLabels.barraVertical(window.chartLabels.numero),
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });

        upsert('ventas-diaria-chart', {
            type: 'line',
            data: { labels: d.tendenciaDiaria.map(x => x.fecha), datasets: [{ label: 'Ingreso', data: d.tendenciaDiaria.map(x => x.ingreso), borderColor: '#1e3a5f', backgroundColor: 'rgba(30,58,95,0.08)', fill: true, tension: 0.3, pointRadius: 0 }] },
            options: { responsive: true, maintainAspectRatio: false },
        });

        upsert('ventas-semana-chart', {
            type: 'bar',
            data: {
                labels: d.porDiaSemana.map(x => x.dia),
                datasets: [{
                    label: 'Ingreso',
                    data: d.porDiaSemana.map(x => x.ingreso),
                    backgroundColor: '#1e3a5f',
                    datalabels: window.chartLabels.barraVertical(window.chartLabels.moneda),
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });

        // Barras horizontales con muchas categorías necesitan alto dinámico
        // (si no, las barras quedan muy delgadas y las etiquetas se
        // superponen entre filas) y margen extra a la derecha (si no, la
        // etiqueta de la barra más larga se corta contra el borde del canvas).
        const horizontalBarOptions = (maxValor) => ({
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: { right: 60 } },
            scales: { x: { suggestedMax: maxValor * 1.15 } },
        });

        const setWrapHeight = (wrapId, cantidadCategorias) => {
            const wrap = document.getElementById(wrapId);
            if (wrap) wrap.style.height = Math.max(288, cantidadCategorias * 34) + 'px';
        };

        setWrapHeight('ventas-origen-chart-wrap', d.porOrigen.length);
        upsert('ventas-origen-chart', {
            type: 'bar',
            data: {
                labels: d.porOrigen.map(x => x.origen),
                datasets: [{
                    label: 'Ingreso',
                    data: d.porOrigen.map(x => x.ingreso),
                    backgroundColor: '#1e3a5f',
                    datalabels: window.chartLabels.barraHorizontal(window.chartLabels.moneda),
                }],
            },
            options: horizontalBarOptions(Math.max(1, ...d.porOrigen.map(x => x.ingreso))),
        });

        setWrapHeight('ventas-productos-chart-wrap', d.productos.length);
        upsert('ventas-productos-chart', {
            type: 'bar',
            data: {
                labels: d.productos.map(x => x.producto),
                datasets: [{
                    label: 'Cantidad',
                    data: d.productos.map(x => x.cantidad),
                    backgroundColor: '#d4a017',
                    datalabels: window.chartLabels.barraHorizontal(window.chartLabels.numero),
                }],
            },
            options: horizontalBarOptions(Math.max(1, ...d.productos.map(x => x.cantidad))),
        });

        const mesesReales = d.tendenciaMensual.map(m => m.mes_label);
        const mesesProyectados = d.proyeccion.map(p => p.mes_label);
        const labels = [...mesesReales, ...mesesProyectados];
        const real = [...d.tendenciaMensual.map(m => m.ingreso), ...mesesProyectados.map(() => null)];
        const proyectado = [...mesesReales.map(() => null), d.tendenciaMensual.length ? d.tendenciaMensual[d.tendenciaMensual.length - 1].ingreso : null, ...d.proyeccion.slice(1).map(p => p.valor)];
        const bandaMin = [...mesesReales.map(() => null), ...d.proyeccion.map(p => p.min)];
        const bandaMax = [...mesesReales.map(() => null), ...d.proyeccion.map(p => p.max)];

        upsert('ventas-proyeccion-chart', {
            data: {
                labels,
                datasets: [
                    { type: 'line', label: 'Real', data: real, borderColor: '#1e3a5f', spanGaps: false },
                    { type: 'line', label: 'Proyectado', data: proyectado, borderColor: '#d4a017', borderDash: [6, 4], spanGaps: true },
                    { type: 'line', label: 'Máx. esperado', data: bandaMax, borderColor: 'transparent', backgroundColor: 'rgba(212,160,23,0.15)', fill: '+1', pointRadius: 0 },
                    { type: 'line', label: 'Mín. esperado', data: bandaMin, borderColor: 'transparent', pointRadius: 0 },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    };

    renderAll({
        tendenciaMensual: @js($this->tendenciaMensual),
        porVendedor: @js($this->porVendedor),
        porOrigen: @js($this->porOrigen),
        porDiaSemana: @js($this->porDiaSemana),
        tendenciaDiaria: @js($this->tendenciaDiaria),
        productos: @js($this->productosMasVendidos),
        proyeccion: @js($this->proyeccionCierreAno['meses']),
        tendenciaTrimestral: @js($this->tendenciaTrimestral),
    });

    $wire.on('ventas-chart-update', (payload) => renderAll({
        tendenciaMensual: payload.tendenciaMensual,
        porVendedor: payload.porVendedor,
        porOrigen: payload.porOrigen,
        porDiaSemana: payload.porDiaSemana,
        tendenciaDiaria: payload.tendenciaDiaria,
        productos: payload.productos,
        proyeccion: payload.proyeccion,
        tendenciaTrimestral: payload.tendenciaTrimestral,
    }));
</script>
@endscript
