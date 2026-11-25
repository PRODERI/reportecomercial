@php
    $num = fn ($v, $d = 0) => number_format($v, $d, ',', '.');
    $pct = fn ($v) => number_format($v, 1, ',', '.').'%';
    $r = $this->resumen;

    $kpiCards = [
        ['Campañas enviadas', $num($r['campanas']), 'En el rango, por fecha de envío.'],
        ['Correos enviados', $num($r['procesados']), $num($r['entregados']).' entregados ('.$pct($r['tasa_entrega']).').'],
        ['Tasa de apertura', $pct($r['tasa_apertura']), $num($r['abiertos']).' personas abrieron el correo.'],
        ['Clics / aperturas', $pct($r['ctor']), 'De quienes abrieron, cuántos hicieron clic.'],
        ['CTR', $pct($r['ctr']), $num($r['clics']).' personas hicieron clic, sobre los entregados.'],
        ['Tasa de rebote', $pct($r['tasa_rebote']), $num($r['rebotes_duros']).' duros · '.$num($r['rebotes_suaves']).' suaves.'],
        ['Bajas', $num($r['bajas']), $pct($r['tasa_bajas']).' de los entregados se dieron de baja.'],
        ['Quejas de spam', $num($r['spam']), $pct($r['tasa_spam']).' de los entregados lo marcaron como spam.'],
    ];

    $columnas = [
        'fecha_envio' => 'Envío',
        'procesados' => 'Enviados',
        'tasa_apertura' => 'Apertura',
        'ctor' => 'Clics / apert.',
        'ctr' => 'CTR',
        'tasa_rebote' => 'Rebote',
        'bajas' => 'Bajas',
    ];
    $flecha = fn ($col) => $orden === $col ? ($direccion === 'desc' ? ' ▼' : ' ▲') : '';
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Mailjet — Campañas de correo</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }}
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Mailjet. Usa "Actualizar datos" en el menú lateral.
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
            <flux:field class="w-36">
                <flux:label>Filas por tabla</flux:label>
                <flux:select wire:model.live="porPagina">
                    @foreach (\App\Livewire\Dashboard\Mailjet\Campanas::FILAS_POR_PAGINA as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>

        @if ($this->avisos !== [])
            <flux:callout icon="exclamation-triangle" color="amber" heading="Datos incompletos en la última actualización">
                <ul class="list-disc pl-5">
                    @foreach ($this->avisos as $aviso)
                        <li>{{ $aviso }}</li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        {{-- KPIs --}}
        <div class="flex flex-col gap-2">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($kpiCards as [$etiqueta, $valor, $detalle])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="kpi-{{ $loop->index }}">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg" class="{{ $loop->index === 2 ? 'text-teal-700 dark:text-teal-400' : '' }}">{{ $valor }}</flux:heading>
                        <flux:text class="text-xs text-zinc-500">{{ $detalle }}</flux:text>
                    </div>
                @endforeach
            </div>
            <flux:text class="text-xs text-zinc-500">
                Resumen de todas las campañas enviadas en el rango. Las tasas se calculan sobre el total de correos, no promediando campaña por campaña, así que un envío de 5.000 correos pesa más que uno de 20. "Clics / aperturas" es la misma columna "Clics" que muestra Mailjet en "Mis campañas".
            </flux:text>
            <details class="text-xs text-zinc-500">
                <summary class="cursor-pointer">¿Qué significa cada métrica?</summary>
                <p class="mt-2">
                    Enviados: correos que Mailjet procesó. Entregados: los que llegaron al servidor del destinatario. Tasa de apertura: % de entregados que se abrieron (cada persona cuenta una vez aunque lo abra varias veces; algunos programas de correo ocultan las aperturas, así que el número real suele ser mayor). Clics / aperturas: de quienes abrieron, qué % hizo clic en algún enlace; mide qué tan convincente fue el contenido. CTR: % de entregados que hizo clic; mide el resultado de toda la campaña. Rebote duro: dirección inexistente o bloqueada para siempre (conviene sacarla de la lista). Rebote suave: buzón lleno o servidor caído temporalmente. Bajas y quejas de spam: señales de cansancio de la audiencia; si suben, se envía demasiado o a quien no corresponde.
                </p>
            </details>
        </div>

        {{-- Tendencia mensual --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Tendencia mensual</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="mailjet-mes-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Las barras son los correos entregados cada mes y las líneas, la tasa de apertura y de clics sobre aperturas (eje derecho). Si se envía más pero la apertura cae, la audiencia se está saturando o las listas tienen muchos contactos inactivos.
            </flux:text>
        </div>

        {{-- Campañas --}}
        <div class="flex flex-col gap-2">
            <flux:heading size="lg">Campañas</flux:heading>
            @php $pagCampanas = $this->paginar($this->campanasOrdenadas->all(), 'campanas'); @endphp
            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Campaña</th>
                            @foreach ($columnas as $col => $titulo)
                                <th class="px-4 py-2 {{ $col === 'fecha_envio' ? '' : 'text-right' }}">
                                    <button type="button" wire:click="ordenarPor('{{ $col }}')" class="whitespace-nowrap hover:text-zinc-800 dark:hover:text-white">{{ $titulo }}{{ $flecha($col) }}</button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pagCampanas as $c)
                            <tr class="cursor-pointer border-t border-neutral-100 hover:bg-neutral-50 dark:border-neutral-800 dark:hover:bg-neutral-800/60" wire:key="campana-{{ $c['id'] }}"
                                x-on:click="Livewire.navigate('{{ route('mailjet.campana', $c['id']) }}')">
                                <td class="px-4 py-2">
                                    <a href="{{ route('mailjet.campana', $c['id']) }}" wire:navigate class="font-medium text-teal-700 hover:underline dark:text-teal-400" x-on:click.stop>{{ $c['titulo'] }}</a>
                                    <div class="max-w-md text-xs text-zinc-500">{{ $c['asunto'] }}</div>
                                    @if ($c['lista'])
                                        <div class="text-xs text-zinc-400">Lista: {{ $c['lista'] }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-2">{{ $c['fecha_envio'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($c['procesados']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($c['tasa_apertura']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($c['ctor']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($c['ctr']) }}</td>
                                <td class="px-4 py-2 text-right {{ $c['tasa_rebote'] >= 5 ? 'text-red-600' : '' }}">{{ $pct($c['tasa_rebote']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($c['bajas']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-6 text-center text-zinc-500">Sin campañas enviadas en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$pagCampanas" />
            <flux:text class="text-xs text-zinc-500">
                Cada campaña con su nombre en Mailjet, su asunto y la lista a la que se envió. Haz clic en una campaña para ver su detalle: embudo, respuesta hora a hora, clics por enlace y vista previa del correo. Haz clic en el título de una columna para ordenar; por ejemplo, ordena por "Apertura" para ver qué asuntos funcionaron mejor. Un rebote de 5% o más aparece en rojo: indica una lista con muchas direcciones malas que conviene depurar. Ojo con las campañas pequeñas (pocas decenas de correos): sus porcentajes cambian mucho con una sola persona.
            </flux:text>
        </div>

        {{-- Por lista --}}
        <div class="flex flex-col gap-2">
            <flux:heading size="lg">Rendimiento por lista de contactos</flux:heading>
            @php $pagListas = $this->paginar($this->porLista->all(), 'listas'); @endphp
            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Lista</th>
                            <th class="px-4 py-2 text-right">Campañas</th>
                            <th class="px-4 py-2 text-right">Enviados</th>
                            <th class="px-4 py-2 text-right">Apertura</th>
                            <th class="px-4 py-2 text-right">Clics / apert.</th>
                            <th class="px-4 py-2 text-right">Rebote</th>
                            <th class="px-4 py-2 text-right">Bajas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pagListas as $l)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="lista-{{ $loop->index }}">
                                <td class="px-4 py-2 font-medium">{{ $l['lista'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($l['campanas']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($l['procesados']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($l['tasa_apertura']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($l['ctor']) }}</td>
                                <td class="px-4 py-2 text-right {{ $l['tasa_rebote'] >= 5 ? 'text-red-600' : '' }}">{{ $pct($l['tasa_rebote']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($l['bajas']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$pagListas" />
            <flux:text class="text-xs text-zinc-500">
                Suma todas las campañas enviadas a cada lista. Sirve para ver qué audiencia responde mejor y cuál acumula rebotes o bajas: una lista con apertura baja y rebote alto suele ser una base vieja o comprada que perjudica la reputación de todos los envíos.
            </flux:text>
        </div>

        {{-- Enlaces --}}
        <div class="flex flex-col gap-2">
            <flux:heading size="lg">Enlaces con más clics</flux:heading>
            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Enlace</th>
                            <th class="px-4 py-2 text-right">Personas que hicieron clic</th>
                            <th class="px-4 py-2 text-right">Clics totales</th>
                            <th class="px-4 py-2 text-right">Campañas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->enlacesTop as $e)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="enlace-{{ $loop->index }}">
                                <td class="max-w-xl truncate px-4 py-2" title="{{ $e['url'] }}">{{ $e['url'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($e['clics_unicos']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($e['clics_totales']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($e['campanas']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-zinc-500">Sin clics registrados en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="text-xs text-zinc-500">
                A qué páginas llevaron los correos y cuánta gente entró. El mismo destino usado en varias campañas suma en una sola fila (se ignoran los parámetros del enlace, como los utm). Muestra qué ofertas o contenidos despiertan interés.
                @if ($this->enlacesParciales)
                    Solo incluye campañas de los últimos 90 días antes de la actualización: para las más antiguas Mailjet no se consulta enlace por enlace.
                @endif
            </flux:text>
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (porMes) => {
        const canvas = document.getElementById('mailjet-mes-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            data: {
                labels: porMes.map(m => m.etiqueta),
                datasets: [
                    {
                        type: 'bar',
                        label: 'Entregados',
                        data: porMes.map(m => m.entregados),
                        backgroundColor: 'rgba(15,118,110,0.35)',
                        borderColor: '#0f766e',
                        borderWidth: 1,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Tasa de apertura (%)',
                        data: porMes.map(m => m.tasa_apertura),
                        borderColor: '#1e3a5f',
                        backgroundColor: '#1e3a5f',
                        tension: 0.3,
                        yAxisID: 'y1',
                    },
                    {
                        type: 'line',
                        label: 'Clics / aperturas (%)',
                        data: porMes.map(m => m.ctor),
                        borderColor: '#d4a017',
                        backgroundColor: '#d4a017',
                        tension: 0.3,
                        yAxisID: 'y1',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { beginAtZero: true, position: 'left', title: { display: true, text: 'Correos entregados' } },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: v => v + '%' } },
                },
            },
        });
    };

    render(@js($this->porMes()));
    $wire.on('mailjet-chart-update', ({ porMes }) => render(porMes));
</script>
@endscript
