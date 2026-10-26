@php
    $esProderi = str_ends_with($source, '_proderi');
    $columnas = [
        'campana' => 'Campaña',
        'inversion' => 'Inversión',
        'alcance' => 'Alcance',
        'impresiones' => 'Impresiones',
        'clics' => 'Clics',
        'ctr' => 'CTR',
        'cpc' => 'CPC',
        'cpm' => 'CPM',
        'frecuencia' => 'Frecuencia',
        'resultados' => 'Resultados',
        'costo_por_resultado' => 'Costo/Resultado',
        'mensajes' => 'Mensajes WhatsApp',
        'costo_por_mensaje' => 'Costo/Mensaje',
    ];
    $s = $this->seleccion;
    $estados = ['ACTIVE' => ['Activa', 'text-emerald-600'], 'PAUSED' => ['Pausada', 'text-amber-600'], 'CAMPAIGN_PAUSED' => ['Pausada', 'text-amber-600'], 'ADSET_PAUSED' => ['Pausada', 'text-amber-600'], 'ARCHIVED' => ['Archivada', 'text-zinc-500'], 'DELETED' => ['Eliminada', 'text-zinc-500'], 'WITH_ISSUES' => ['Con problemas', 'text-red-600'], 'IN_PROCESS' => ['En revisión', 'text-zinc-500']];
    $objetivos = [
        'OUTCOME_AWARENESS' => ['Reconocimiento', 'Mostrar el anuncio a la mayor cantidad de personas posible. Se mide en alcance e impresiones, no en acciones.'],
        'OUTCOME_TRAFFIC' => ['Tráfico', 'Llevar personas a un enlace (sitio web, WhatsApp, etc.). Se mide en clics de enlace y visitas a la página.'],
        'OUTCOME_ENGAGEMENT' => ['Interacción', 'Conseguir que la gente interactúe: mensajes, reacciones, comentarios o reproducciones de video. Aquí suelen contarse los mensajes de WhatsApp.'],
        'OUTCOME_LEADS' => ['Clientes potenciales', 'Obtener datos de contacto de interesados (formularios, llamadas, mensajes). Se mide en costo por lead.'],
        'OUTCOME_SALES' => ['Ventas', 'Lograr compras o conversiones en el sitio. Se mide en conversiones y su costo.'],
        'OUTCOME_APP_PROMOTION' => ['Promoción de app', 'Conseguir instalaciones o uso de una aplicación.'],
    ];
    $dinero = fn ($v) => $v === null ? '—' : '$'.number_format($v, 0, ',', '.');
    $info = $this->infoSeleccion;
    $fatiga = $this->fatiga;
    $trafico = [
        ['Clics de enlace', number_format($s['clics_enlace'], 0, ',', '.')],
        ['CTR de enlace', number_format($s['ctr_enlace'], 2).'%'],
        ['Visitas a la página', number_format($s['visitas_pagina'], 0, ',', '.')],
        ['Visitas ÷ clics de enlace', number_format($s['tasa_visita'], 1).'%'],
        ['Costo por visita', '$'.number_format($s['costo_por_visita'], 0, ',', '.')],
    ];
    $video = [
        ['Reproducciones 3 s', number_format($s['video_3s'], 0, ',', '.')],
        ['ThruPlay', number_format($s['thruplay'], 0, ',', '.')],
        ['Retención 25%', number_format($s['ret_25'], 1).'%'],
        ['Retención 50%', number_format($s['ret_50'], 1).'%'],
        ['Retención 75%', number_format($s['ret_75'], 1).'%'],
        ['Retención 100%', number_format($s['ret_100'], 1).'%'],
        ['Costo por reproducción 3 s', '$'.number_format($s['costo_por_video_3s'], 1, ',', '.')],
        ['Costo por ThruPlay', '$'.number_format($s['costo_por_thruplay'], 0, ',', '.')],
    ];
    $kpiCards = [
        ['Inversión', '$'.number_format($s['inversion'], 0, ',', '.'), 'text-amber-600'],
        ['Alcance', number_format($s['alcance'], 0, ',', '.'), ''],
        ['Impresiones', number_format($s['impresiones'], 0, ',', '.'), ''],
        ['Frecuencia', number_format($s['frecuencia'], 2, ',', '.'), ''],
        ['Clics', number_format($s['clics'], 0, ',', '.'), ''],
        ['CTR', number_format($s['ctr'], 2).'%', ''],
        ['CPC', '$'.number_format($s['cpc'], 0, ',', '.'), ''],
        ['CPM', '$'.number_format($s['cpm'], 0, ',', '.'), ''],
        ['Resultados', number_format($s['resultados'], 0, ',', '.'), ''],
        ['Costo por Resultado', '$'.number_format($s['costo_por_resultado'], 0, ',', '.'), ''],
        ['Mensajes WhatsApp', number_format($s['mensajes'], 0, ',', '.'), 'text-emerald-600'],
        ['Costo por Mensaje', '$'.number_format($s['costo_por_mensaje'], 0, ',', '.'), 'text-emerald-600'],
    ];
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Facebook Ads — Campañas{{ $esProderi ? ' · Proderi' : '' }}</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Rango: {{ $desde }} — {{ $hasta }}
        </flux:text>
    </div>

    @if (! $snapshot)
        <flux:callout icon="information-circle" color="zinc">
            Todavía no se ha ejecutado un refresh para Facebook Ads. Usa "Actualizar datos" en el menú lateral.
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

        {{-- 1. Ranking de campañas --}}
        <div>
            <flux:heading size="lg">1. Todas las campañas</flux:heading>
            <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            @foreach ($columnas as $clave => $etiqueta)
                                <th class="whitespace-nowrap px-3 py-2 {{ $clave === 'campana' ? '' : 'text-right' }}">
                                    <button type="button" wire:click="ordenarPor('{{ $clave }}')" class="font-medium hover:text-zinc-900 dark:hover:text-white">
                                        {{ $etiqueta }}@if ($orden === $clave) {{ $direccion === 'asc' ? '▲' : '▼' }}@endif
                                    </button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->ranking as $fila)
                            <tr wire:key="camp-{{ $loop->index }}-{{ $fila['campana'] }}"
                                class="cursor-pointer border-t border-neutral-200 hover:bg-neutral-50 dark:border-neutral-700 dark:hover:bg-neutral-800 {{ $campana === $fila['campana'] ? 'bg-amber-50 dark:bg-amber-950/30' : '' }}"
                                wire:click="verCampana(@js($fila['campana']))">
                                <td class="px-3 py-2 font-medium">{{ $fila['campana'] !== '' ? $fila['campana'] : '(sin nombre)' }}</td>
                                <td class="px-3 py-2 text-right text-amber-600">${{ number_format($fila['inversion'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['alcance'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['impresiones'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['clics'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['ctr'], 2) }}%</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['cpc'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['cpm'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['frecuencia'], 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['resultados'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['costo_por_resultado'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['mensajes'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">${{ number_format($fila['costo_por_mensaje'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columnas) }}" class="px-3 py-6 text-center text-zinc-500">Sin campañas con actividad en el rango seleccionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Una fila por campaña con actividad en el rango. Haz clic en un encabezado para ordenar y en una fila para ver esa campaña en detalle abajo. CTR: % de impresiones que terminaron en clic. CPC: costo por clic. CPM: costo por 1.000 impresiones. Frecuencia: veces promedio que cada persona vio el anuncio (impresiones ÷ alcance). Resultados: todas las acciones que Meta registra (reproducciones, reacciones, clics, mensajes...), útil como referencia general pero no comparable entre campañas de distinto objetivo. Mensajes WhatsApp: conversaciones de mensajes iniciadas desde el anuncio (no incluye reproducciones ni reacciones). Costo/Mensaje: inversión ÷ mensajes; es el valor para comparar campañas, y "$0" significa que esa campaña no generó mensajes (por ejemplo, una campaña de video o de tráfico).
            </flux:text>
        </div>

        {{-- 2. Eficiencia de la inversión --}}
        <div>
            <flux:heading size="lg">2. Eficiencia de la inversión</flux:heading>
            <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-3 py-2">Campaña</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2">Objetivo</th>
                            <th class="px-3 py-2 text-right">% de la inversión</th>
                            <th class="px-3 py-2 text-right">% de los mensajes</th>
                            <th class="px-3 py-2 text-right">Índice</th>
                            <th class="px-3 py-2 text-right">Frecuencia</th>
                            <th class="px-3 py-2 text-right">Presupuesto diario</th>
                            <th class="px-3 py-2 text-right">Presupuesto total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->eficiencia as $fila)
                            @php [$estadoTxt, $estadoClase] = $estados[$fila['estado']] ?? [$fila['estado'] ?? '—', 'text-zinc-500']; @endphp
                            <tr wire:key="efic-{{ $loop->index }}-{{ $fila['campana'] }}" class="border-t border-neutral-200 dark:border-neutral-700">
                                <td class="px-3 py-2 font-medium">{{ $fila['campana'] !== '' ? $fila['campana'] : '(sin nombre)' }}</td>
                                <td class="px-3 py-2 {{ $estadoClase }}">{{ $estadoTxt }}</td>
                                <td class="px-3 py-2" title="{{ $objetivos[$fila['objetivo']][1] ?? '' }}">
                                    <div class="text-sm">{{ $objetivos[$fila['objetivo']][0] ?? ($fila['objetivo'] ?? '—') }}</div>
                                    @if (isset($objetivos[$fila['objetivo']]))
                                        <div class="max-w-xs text-xs text-zinc-500">{{ $objetivos[$fila['objetivo']][1] }}</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['pct_inversion'], 1, ',', '.') }}%</td>
                                <td class="px-3 py-2 text-right">{{ number_format($fila['pct_mensajes'], 1, ',', '.') }}%</td>
                                <td class="px-3 py-2 text-right font-medium {{ $fila['indice'] === null ? 'text-zinc-400' : ($fila['indice'] >= 1 ? 'text-emerald-600' : ($fila['indice'] < 0.7 ? 'text-red-600' : 'text-amber-600')) }}">{{ $fila['indice'] === null ? '—' : number_format($fila['indice'], 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right {{ $fila['frecuencia'] >= 3 ? 'font-medium text-red-600' : '' }}">{{ number_format($fila['frecuencia'], 2, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right">{{ $dinero($fila['presupuesto_diario']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $dinero($fila['presupuesto_total']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-3 py-6 text-center text-zinc-500">Sin campañas con actividad en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Qué parte de la inversión se lleva cada campaña frente a qué parte de los mensajes de WhatsApp trae. Índice = % de mensajes ÷ % de inversión: 1,00 o más rinde igual o mejor de lo que cuesta (verde); por debajo de 0,70 se lleva mucha inversión para los mensajes que trae (rojo); "—" significa que no hay mensajes en el rango, por ejemplo en campañas de video o de tráfico, donde el índice no aplica. Una frecuencia de 3 o más (en rojo) indica que cada persona ya vio el anuncio varias veces. El objetivo es lo que la campaña le pidió a Meta optimizar: por eso el índice de mensajes solo es justo para campañas de Interacción, y una campaña de Tráfico o de Reconocimiento se evalúa por clics, visitas o alcance. Estado, objetivo y presupuesto son los valores actuales en Meta, no dependen del rango; un presupuesto "—" significa que se define a nivel de conjunto de anuncios. Los presupuestos se muestran en pesos (Meta los entrega en centavos): verifícalos una vez contra Ads Manager.
            </flux:text>
        </div>

        {{-- 3. Detalle individual --}}
        <div>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <flux:heading size="lg">3. Detalle {{ $campana === '' ? 'del total de campañas' : 'de la campaña' }}</flux:heading>
                <flux:field class="w-full sm:w-96">
                    <flux:label>Campaña</flux:label>
                    <flux:select wire:model.live="campana">
                        <option value="">Todas (total)</option>
                        @foreach ($this->campanasDisponibles as $nombre)
                            <option value="{{ $nombre }}">{{ $nombre }}</option>
                        @endforeach
                    </flux:select>
                </flux:field>
            </div>

            @if ($info)
                @php [$eTxt, $eClase] = $estados[$info['estado']] ?? [$info['estado'] ?? '—', 'text-zinc-500']; @endphp
                <flux:text class="mt-2 text-sm text-zinc-500">
                    Estado: <span class="font-medium {{ $eClase }}">{{ $eTxt }}</span>
                    · Objetivo: <span class="font-medium">{{ $objetivos[$info['objetivo']][0] ?? ($info['objetivo'] ?? '—') }}</span>@if (isset($objetivos[$info['objetivo']])) ({{ $objetivos[$info['objetivo']][1] }})@endif
                    · Presupuesto diario: {{ $dinero($info['presupuesto_diario']) }}
                    · Presupuesto total: {{ $dinero($info['presupuesto_total']) }}
                </flux:text>
            @endif

            <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                @foreach ($kpiCards as [$etiqueta, $valor, $clase])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg" class="{{ $clase }}">{{ $valor }}</flux:heading>
                    </div>
                @endforeach
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Métricas de la campaña elegida (o del total de la cuenta) dentro del rango. Se calculan desde los totales, no promediando días, así que son comparables con la tabla de arriba.
            </flux:text>

            <div class="mt-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="md">Inversión, resultados y mensajes por día</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="fb-campanas-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las barras son lo invertido cada día y las líneas los resultados (azul, punteada) y los mensajes de WhatsApp (verde). Si la inversión sube y los mensajes no, el costo por mensaje se está encareciendo.
                </flux:text>
            </div>

            {{-- Señales de fatiga --}}
            <div class="mt-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="md">Señales de fatiga</flux:heading>
                @if ($fatiga === null)
                    <flux:text class="mt-2 text-sm text-zinc-500">No hay dos semanas de datos para comparar en el rango seleccionado.</flux:text>
                @else
                    <flux:callout class="mt-3" :color="$fatiga['nivel'] === 'alerta' ? 'red' : ($fatiga['nivel'] === 'atencion' ? 'amber' : 'green')" :icon="$fatiga['nivel'] === 'ok' ? 'check-circle' : 'exclamation-triangle'"
                        :heading="$fatiga['nivel'] === 'alerta' ? 'Posible fatiga del anuncio' : ($fatiga['nivel'] === 'atencion' ? 'Conviene vigilarla' : 'Sin señales de fatiga')">
                        @if ($fatiga['motivos'])
                            <ul class="list-disc pl-5">
                                @foreach ($fatiga['motivos'] as $motivo)
                                    <li>{{ $motivo }}</li>
                                @endforeach
                            </ul>
                        @else
                            El CTR y el costo por mil impresiones se mantienen estables frente a la semana anterior.
                        @endif
                    </flux:callout>
                    <flux:text class="mt-2 text-sm text-zinc-500">
                        Últimos 7 días vs. los 7 anteriores: CTR {{ $fatiga['ctr'] > 0 ? '+' : '' }}{{ number_format($fatiga['ctr'], 1, ',', '.') }}%
                        · CPM {{ $fatiga['cpm'] > 0 ? '+' : '' }}{{ number_format($fatiga['cpm'], 1, ',', '.') }}%
                        @if ($fatiga['costo_mensaje'] !== null)
                            · Costo por mensaje {{ $fatiga['costo_mensaje'] > 0 ? '+' : '' }}{{ number_format($fatiga['costo_mensaje'], 1, ',', '.') }}%
                        @endif
                    </flux:text>
                @endif
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="fb-campanas-fatiga-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Se compara la última semana con datos contra la anterior. Hay fatiga cuando el CTR (línea azul) cae mientras el CPM (barras doradas) sube: el público ya vio el anuncio y cada impresión rinde menos. Es una señal para renovar el creativo o el público, no una orden: una caída puntual tras un fin de semana o una promoción no cuenta como fatiga. Si la campaña dura menos de dos semanas no hay con qué comparar.
                </flux:text>
            </div>

            @if ($s['clics_enlace'] > 0)
                <div class="mt-4">
                    <flux:heading size="md">Calidad del tráfico</flux:heading>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        @foreach ($trafico as [$etiqueta, $valor])
                            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                                <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                                <flux:heading size="lg">{{ $valor }}</flux:heading>
                            </div>
                        @endforeach
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        CTR de enlace: % de impresiones que terminaron en un clic hacia tu enlace (el CTR general cuenta cualquier clic, incluso reacciones). Visitas ÷ clics de enlace: cuántos de quienes hicieron clic llegaron a cargar la página; si es bajo (por ejemplo, menos de 70%) hay clics accidentales o un sitio lento. Las visitas solo se registran si el destino tiene el píxel de Meta instalado; "0" puede significar que no está instalado.
                    </flux:text>
                </div>
            @endif

            @if ($s['video_3s'] > 0)
                <div class="mt-4">
                    <flux:heading size="md">Rendimiento del video</flux:heading>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($video as [$etiqueta, $valor])
                            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                                <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                                <flux:heading size="lg">{{ $valor }}</flux:heading>
                            </div>
                        @endforeach
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Retención: de quienes vieron al menos 3 segundos, qué porcentaje llegó al 25%, 50%, 75% y 100% del video. Una caída fuerte entre 25% y 50% indica que el video pierde a la gente en esa parte. ThruPlay: reproducciones de 15 segundos o del video completo si dura menos. Costo por reproducción de 3 s y por ThruPlay: lo que cuesta cada una; sirven para comparar videos entre sí.
                    </flux:text>
                </div>
            @endif
        </div>
    @endif
</div>

@script
<script>
    let chart = null;

    const render = (serie) => {
        const canvas = document.getElementById('fb-campanas-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            data: {
                labels: serie.map(d => d.fecha),
                datasets: [
                    {
                        type: 'bar',
                        label: 'Inversión',
                        data: serie.map(d => d.gasto),
                        backgroundColor: 'rgba(212,160,23,0.5)',
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Resultados',
                        data: serie.map(d => d.resultados),
                        borderColor: '#1e3a5f',
                        backgroundColor: '#1e3a5f',
                        tension: 0.3,
                        pointRadius: 2,
                        borderDash: [4, 3],
                        yAxisID: 'y1',
                    },
                    {
                        type: 'line',
                        label: 'Mensajes WhatsApp',
                        data: serie.map(d => d.mensajes),
                        borderColor: '#059669',
                        backgroundColor: '#059669',
                        tension: 0.3,
                        pointRadius: 2,
                        yAxisID: 'y1',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { position: 'left', beginAtZero: true },
                    y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
                },
            },
        });
    };

    let chartFatiga = null;

    const renderFatiga = (serie) => {
        const canvas = document.getElementById('fb-campanas-fatiga-chart');
        if (! canvas) return;

        if (chartFatiga) chartFatiga.destroy();

        chartFatiga = new window.Chart(canvas, {
            data: {
                labels: serie.map(d => d.fecha),
                datasets: [
                    {
                        type: 'bar',
                        label: 'CPM',
                        data: serie.map(d => d.cpm),
                        backgroundColor: 'rgba(212,160,23,0.5)',
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'CTR (%)',
                        data: serie.map(d => d.ctr),
                        borderColor: '#1e3a5f',
                        backgroundColor: '#1e3a5f',
                        tension: 0.3,
                        pointRadius: 2,
                        yAxisID: 'y1',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { position: 'left', beginAtZero: true },
                    y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
                },
            },
        });
    };

    render(@js($this->serieDiaria()));
    renderFatiga(@js($this->serieDiaria()));
    $wire.on('fb-campanas-chart-update', ({ serie }) => { render(serie); renderFatiga(serie); });
</script>
@endscript
