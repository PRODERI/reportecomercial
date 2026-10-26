<div class="flex flex-col gap-6" x-data="{ vista: 'vistas' }">
    <div>
        <flux:heading size="xl">Google Analytics — Top Páginas{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }}
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Google Analytics. Usa "Actualizar datos" en el menú lateral.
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

        <div class="flex gap-1 border-b border-neutral-200 dark:border-neutral-700">
            <button type="button" x-on:click="vista = 'vistas'"
                x-bind:class="vista === 'vistas' ? 'border-b-2 border-red-600 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                class="px-4 py-2 text-sm">Más vistas</button>
            <button type="button" x-on:click="vista = 'calidad'"
                x-bind:class="vista === 'calidad' ? 'border-b-2 border-red-600 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                class="px-4 py-2 text-sm">Calidad por página</button>
            <button type="button" x-on:click="vista = 'ubicacion'; $nextTick(() => $dispatch('ga4-ubicacion-shown'))"
                x-bind:class="vista === 'ubicacion' ? 'border-b-2 border-red-600 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                class="px-4 py-2 text-sm">Ubicación</button>
        </div>

        <div x-show="vista === 'vistas'" class="flex flex-col gap-6">
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Páginas con más tráfico</flux:heading>
            <div wire:ignore id="ga4-top-paginas-chart-wrap" class="mt-4">
                <canvas id="ga4-top-paginas-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Identifica qué páginas reciben más tráfico, para priorizar contenido, revisar SEO o enfocar campañas.
            </flux:text>
        </div>

        <div class="rounded-xl border border-neutral-200 dark:border-neutral-700">
            <div class="p-4">
                <flux:heading size="lg">Detalle por página</flux:heading>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Página</th>
                            <th class="px-4 py-2">Vistas</th>
                            <th class="px-4 py-2">Usuarios</th>
                            <th class="px-4 py-2">% del Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->paginaTablaItems() as $pagina)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                <td class="px-4 py-2 font-mono text-xs">{{ $pagina['pagePath'] }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['screenPageViews'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['totalUsers'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2">{{ number_format($pagina['porcentaje'], 1) }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between p-4 pt-0">
                <flux:text class="text-xs text-zinc-500">
                    Página {{ $paginaTabla }} de {{ $this->totalPaginasTabla() }} ({{ $this->porPaginaAgrupado()->count() }} páginas en el rango seleccionado).
                </flux:text>
                <div class="flex gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="paginaTablaAnterior" :disabled="$paginaTabla <= 1">Anterior</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="paginaTablaSiguiente" :disabled="$paginaTabla >= $this->totalPaginasTabla()">Siguiente</flux:button>
                </div>
            </div>
        </div>
        </div>

        {{-- Calidad por página --}}
        <div x-show="vista === 'calidad'" x-cloak class="flex flex-col gap-3">
            @if (! $this->hayCalidad)
                <flux:callout icon="information-circle" color="zinc">
                    Las métricas de calidad por página (tiempo, eventos clave y entradas) aparecerán tras el próximo refresh de datos. Pulsa "Actualizar datos" en el menú lateral.
                    @if ($this->avisoCalidad)
                        <br><span class="text-sm">Google rechazó pedir estas métricas junto con las páginas en el último refresh: <em>{{ $this->avisoCalidad }}</em></span>
                    @endif
                </flux:callout>
            @elseif ($this->avisoCalidad)
                <flux:callout icon="information-circle" color="amber">
                    Algunas métricas de calidad no están disponibles: Google rechazó pedirlas junto con las páginas (<em>{{ $this->avisoCalidad }}</em>). Se muestran las que sí llegaron; las demás salen en 0.
                </flux:callout>
            @else
                <flux:field class="w-full sm:w-72">
                    <flux:label>Ordenar por</flux:label>
                    <flux:select wire:model.live="ordenCalidad">
                        <option value="tiempo">Tiempo por usuario</option>
                        <option value="eventos">Eventos clave</option>
                        <option value="entradas">Entradas (primera página de la visita)</option>
                        <option value="vistas">Vistas</option>
                    </flux:select>
                </flux:field>

                <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                    <table class="w-full text-sm">
                        <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                            <tr>
                                <th class="px-4 py-2">Página</th>
                                <th class="px-4 py-2 text-right">Vistas</th>
                                <th class="px-4 py-2 text-right">Tiempo por usuario</th>
                                <th class="px-4 py-2 text-right">Eventos clave</th>
                                <th class="px-4 py-2 text-right">Entradas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->calidadPaginas as $p)
                                <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="cal-{{ $loop->index }}-{{ $p['pagePath'] }}">
                                    <td class="px-4 py-2 font-mono text-xs">{{ $p['pagePath'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ number_format($p['screenPageViews'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2 text-right">{{ sprintf('%d:%02d', intdiv((int) $p['tiempoUsuario'], 60), ((int) $p['tiempoUsuario']) % 60) }}</td>
                                    <td class="px-4 py-2 text-right">{{ number_format($p['keyEvents'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2 text-right">{{ number_format($p['entrances'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-zinc-500">Ninguna página llegó a 20 vistas en el rango seleccionado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
            <flux:text class="text-xs text-zinc-500">
                Qué páginas atraen y retienen, no solo cuáles reciben más visitas. Tiempo por usuario: cuánto permanece activa cada persona en la página; si una página muy visitada tiene un tiempo muy bajo, la gente llega pero se va. Eventos clave: acciones importantes registradas en esa página. Entradas: cuántas visitas empezaron en ella, es decir, qué páginas funcionan como puerta de entrada al sitio. Solo se listan páginas con 20 vistas o más.
            </flux:text>
        </div>

        {{-- Ubicación --}}
        <div x-show="vista === 'ubicacion'" x-cloak class="flex flex-col gap-3">
            @if ($this->paises->isEmpty())
                <flux:callout icon="information-circle" color="zinc">
                    Sin datos de ubicación en el rango seleccionado. Si es un snapshot anterior a esta función, pulsa "Actualizar datos" en el menú lateral.
                    @if (isset($this->snapshot->payload['avisos']['por_pais']))
                        <br><span class="text-sm">Google respondió: <em>{{ $this->snapshot->payload['avisos']['por_pais'] }}</em></span>
                    @endif
                </flux:callout>
            @else
                <div class="flex flex-wrap items-end justify-between gap-3">
                    @if ($this->paisPrincipal)
                        <flux:text class="text-sm text-zinc-500">
                            <span class="font-medium text-zinc-900 dark:text-white">{{ $this->paisPrincipal['pais'] }}</span>
                            concentra el {{ number_format($this->paisPrincipal['pct'], 1, ',', '.') }}% de los usuarios.
                        </flux:text>
                    @endif
                    <flux:field class="w-56">
                        <flux:label>Colorear el mapa por</flux:label>
                        <flux:select wire:model.live="metricaMapa">
                            <option value="usuarios">Usuarios</option>
                            <option value="sesiones">Sesiones</option>
                            <option value="eventos">Eventos clave</option>
                        </flux:select>
                    </flux:field>
                </div>

                <div class="grid items-start gap-4 lg:grid-cols-3">
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700 lg:col-span-2">
                        {{-- Proporción del mapa (proyección Natural Earth sin la Antártida ≈ 2,3:1): así llena el cuadro sin franjas vacías. --}}
                        <div wire:ignore class="aspect-[2.3/1] w-full">
                            <canvas id="ga4-mapa"></canvas>
                        </div>
                        <flux:text class="mt-2 text-xs text-zinc-500">
                            Cuanto más oscuro el rojo, más usuarios (o sesiones, o eventos clave) vienen de ese país; la escala de la leyenda no es lineal para que se distingan también los países pequeños, y los que no tienen datos quedan en gris. Pasa el cursor sobre un país para ver su cifra.
                        </flux:text>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                                <tr>
                                    <th class="px-3 py-2">País</th>
                                    <th class="px-3 py-2 text-right">Usuarios</th>
                                    <th class="px-3 py-2 text-right">%</th>
                                    <th class="px-3 py-2 text-right">Eventos clave</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->paises->take(12) as $pais)
                                    <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="pais-{{ $loop->index }}-{{ $pais['id'] }}">
                                        <td class="px-3 py-2 font-medium">{{ $pais['pais'] }}</td>
                                        <td class="px-3 py-2 text-right">{{ number_format($pais['activeUsers'], 0, ',', '.') }}</td>
                                        <td class="px-3 py-2 text-right">{{ number_format($pais['participacion'], 1, ',', '.') }}%</td>
                                        <td class="px-3 py-2 text-right">{{ number_format($pais['keyEvents'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            <flux:text class="text-xs text-zinc-500">
                Desde qué países llegan los visitantes. Los usuarios son la suma de los usuarios activos de cada día del rango, así que una persona que vuelve otro día cuenta otra vez. Sirve para ver si el tráfico viene de donde está tu público (por ejemplo, Colombia) o si hay mucho de otros países, que suele ser tráfico automático o curiosidad sin intención de compra.
            </flux:text>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (porPagina) => {
        const canvas = document.getElementById('ga4-top-paginas-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        // Alto dinámico + margen derecho: con hasta 20 categorías, un alto
        // fijo deja las barras muy delgadas y las etiquetas se superponen o
        // se cortan contra el borde (mismo fix que en Ventas/RendimientoComercial).
        const wrap = document.getElementById('ga4-top-paginas-chart-wrap');
        if (wrap) wrap.style.height = Math.max(288, porPagina.length * 34) + 'px';

        const maxValor = Math.max(1, ...porPagina.map(p => p.screenPageViews));

        chart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: porPagina.map(p => p.pagePath),
                datasets: [{
                    label: 'Vistas',
                    data: porPagina.map(p => p.screenPageViews),
                    backgroundColor: '#c62828',
                    datalabels: window.chartLabels.barraHorizontal(window.chartLabels.numero),
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { right: 60 } },
                scales: { x: { suggestedMax: maxValor * 1.15 } },
            },
        });
    };

    // Mapa de "Ubicación": se crea bajo demanda (librería aparte) y solo cuando su pestaña es visible,
    // porque un canvas oculto mide 0 px y el mapa nacería sin tamaño.
    let mapa = null;
    let datosMapa = @js($this->datosMapa());
    let etiquetaMapa = @js($this->etiquetaMapa());

    const pintarMapa = async () => {
        const canvas = document.getElementById('ga4-mapa');
        if (! canvas || canvas.offsetParent === null) return;

        const { crearMapaMundial } = await window.cargarMapaMundial();

        if (mapa) mapa.destroy();
        mapa = crearMapaMundial(canvas, datosMapa, etiquetaMapa);
    };

    $wire.on('ga4-mapa-update', ({ datos, etiqueta }) => { datosMapa = datos; etiquetaMapa = etiqueta; pintarMapa(); });
    $wire.el.addEventListener('ga4-ubicacion-shown', pintarMapa);

    render(@js($this->topPaginasGrafico()));
    $wire.on('ga4-top-paginas-chart-update', ({ porPagina }) => render(porPagina));
</script>
@endscript
