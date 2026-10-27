@php
    $esProderi = str_ends_with($source, '_proderi');
    $t = $this->totales;
    $s = $this->seleccion;
    $info = $this->infoSeleccion;
    $fatiga = $this->fatiga;
    $alertas = $this->alertas;
    $granularidad = $this->granularidad;
    $dinero = fn ($v) => $v === null ? '—' : '$'.number_format($v, 0, ',', '.');
    $num = fn ($v, $d = 0) => number_format($v, $d, ',', '.');

    // [etiqueta, color, explicación]
    $estados = [
        'ACTIVE' => ['Activa', 'text-emerald-600'],
        'PAUSED' => ['Pausada', 'text-amber-600'],
        'CAMPAIGN_PAUSED' => ['Pausada', 'text-amber-600'],
        'ADSET_PAUSED' => ['Pausada', 'text-amber-600'],
        'ARCHIVED' => ['Archivada', 'text-zinc-500'],
        'DELETED' => ['Eliminada', 'text-zinc-500'],
        'WITH_ISSUES' => ['Con problemas', 'text-red-600'],
        'IN_PROCESS' => ['En revisión', 'text-zinc-500'],
    ];
    $objetivos = [
        'OUTCOME_AWARENESS' => ['Reconocimiento', 'Mostrar el anuncio a la mayor cantidad de personas posible. Se mide en alcance e impresiones, no en acciones.'],
        'OUTCOME_TRAFFIC' => ['Tráfico', 'Llevar personas a un enlace (sitio web, WhatsApp, etc.). Se mide en clics de enlace y visitas a la página.'],
        'OUTCOME_ENGAGEMENT' => ['Interacción', 'Conseguir que la gente interactúe: mensajes, reacciones, comentarios o reproducciones de video. Aquí suelen contarse los mensajes de WhatsApp.'],
        'OUTCOME_LEADS' => ['Clientes potenciales', 'Obtener datos de contacto de interesados (formularios, llamadas, mensajes). Se mide en costo por lead.'],
        'OUTCOME_SALES' => ['Ventas', 'Lograr compras o conversiones en el sitio. Se mide en conversiones y su costo.'],
        'OUTCOME_APP_PROMOTION' => ['Promoción de app', 'Conseguir instalaciones o uso de una aplicación.'],
    ];

    // Columnas siempre visibles / extras de la tabla: clave => [etiqueta, alineación]
    $colsBase = ['estado' => 'Estado', 'inversion' => 'Inversión', 'mensajes' => 'Mensajes', 'costo_por_mensaje' => 'Costo/Mensaje', 'ctr' => 'CTR', 'frecuencia' => 'Frecuencia', 'indice' => 'Índice'];
    $colsExtra = ['alcance' => 'Alcance', 'impresiones' => 'Impresiones', 'clics' => 'Clics', 'cpc' => 'CPC', 'cpm' => 'CPM', 'resultados' => 'Resultados', 'costo_por_resultado' => 'Costo/Resultado', 'pct_inversion' => '% inversión', 'pct_mensajes' => '% mensajes', 'presupuesto_diario' => 'Presup. diario', 'presupuesto_total' => 'Presup. total'];

    $kpisPrincipales = [
        ['Inversión', $dinero($s['inversion']), 'text-amber-600'],
        ['Mensajes WhatsApp', $num($s['mensajes']), 'text-emerald-600'],
        ['Costo por mensaje', $dinero($s['costo_por_mensaje']), 'text-emerald-600'],
        ['CTR', $num($s['ctr'], 2).'%', ''],
        ['Frecuencia', $num($s['frecuencia'], 2), ''],
        ['Alcance', $num($s['alcance']), ''],
    ];
    $kpisSecundarios = [
        ['Impresiones', $num($s['impresiones'])],
        ['Clics', $num($s['clics'])],
        ['CPC', $dinero($s['cpc'])],
        ['CPM', $dinero($s['cpm'])],
        ['Resultados', $num($s['resultados'])],
        ['Costo por resultado', $dinero($s['costo_por_resultado'])],
    ];
    $trafico = [
        ['Clics de enlace', $num($s['clics_enlace'])],
        ['CTR de enlace', $num($s['ctr_enlace'], 2).'%'],
        ['Visitas a la página', $num($s['visitas_pagina'])],
        ['Visitas ÷ clics de enlace', $num($s['tasa_visita'], 1).'%'],
        ['Costo por visita', $dinero($s['costo_por_visita'])],
    ];
    $video = [
        ['Reproducciones 3 s', $num($s['video_3s'])],
        ['ThruPlay', $num($s['thruplay'])],
        ['Retención 25%', $num($s['ret_25'], 1).'%'],
        ['Retención 50%', $num($s['ret_50'], 1).'%'],
        ['Retención 75%', $num($s['ret_75'], 1).'%'],
        ['Retención 100%', $num($s['ret_100'], 1).'%'],
        ['Costo por reproducción 3 s', '$'.number_format($s['costo_por_video_3s'], 1, ',', '.')],
        ['Costo por ThruPlay', $dinero($s['costo_por_thruplay'])],
    ];
    $hayTrafico = $s['clics_enlace'] > 0;
    $hayVideo = $s['video_3s'] > 0;
    $textoGranularidad = ['dia' => 'por día', 'semana' => 'por semana', 'mes' => 'por mes'][$granularidad];
@endphp

<div class="flex flex-col gap-6" x-data="{ tab: 'campanas', sub: 'rendimiento', mas: false, vista: 'compacta' }">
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

        {{-- Cabecera: 4 números de toda la cuenta en el rango --}}
        <div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Inversión</flux:text>
                    <flux:heading size="lg" class="text-amber-600">{{ $dinero($t['inversion']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Mensajes de WhatsApp</flux:text>
                    <flux:heading size="lg" class="text-emerald-600">{{ $num($t['mensajes']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Costo por mensaje</flux:text>
                    <flux:heading size="lg" class="text-emerald-600">{{ $dinero($t['costo_por_mensaje']) }}</flux:heading>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:text class="text-sm text-zinc-500">Campañas activas hoy</flux:text>
                    <flux:heading size="lg">{{ $this->campanasActivas }}</flux:heading>
                </div>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Toda la cuenta dentro del rango. "Campañas activas hoy" es el estado actual en Meta y no cambia con el rango.
            </flux:text>
        </div>

        {{-- Alertas de campañas activas --}}
        @if ($alertas->isNotEmpty())
            <flux:callout icon="exclamation-triangle" color="amber"
                :heading="$alertas->count() === 1 ? '1 campaña activa requiere atención' : $alertas->count().' campañas activas requieren atención'">
                <ul class="mt-1 flex flex-col gap-1">
                    @foreach ($alertas as $a)
                        <li wire:key="alerta-{{ $loop->index }}">
                            <button type="button" class="text-left underline decoration-dotted hover:decoration-solid"
                                x-on:click="tab = 'detalle'; sub = 'fatiga'; $wire.verCampana(@js($a['campana']))">
                                {{ $a['campana'] }}
                            </button>
                            <span class="text-sm">— {{ implode(' ', $a['motivos']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        {{-- Pestañas principales --}}
        <div class="flex gap-1 border-b border-neutral-200 dark:border-neutral-700">
            <button type="button" x-on:click="tab = 'campanas'"
                x-bind:class="tab === 'campanas' ? 'border-b-2 border-amber-500 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                class="px-4 py-2 text-sm">Campañas</button>
            <button type="button" x-on:click="tab = 'detalle'; $nextTick(() => $dispatch('fb-tab-shown'))"
                x-bind:class="tab === 'detalle' ? 'border-b-2 border-amber-500 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                class="px-4 py-2 text-sm">Detalle de campaña</button>
        </div>

        {{-- ================= PESTAÑA: CAMPAÑAS ================= --}}
        <div x-show="tab === 'campanas'" class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-lg border border-neutral-200 p-0.5 text-sm dark:border-neutral-700">
                    <button type="button" wire:click="$set('filtro', 'activas')"
                        class="rounded-md px-3 py-1 {{ $filtro === 'activas' ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-500' }}">Activas</button>
                    <button type="button" wire:click="$set('filtro', 'todas')"
                        class="rounded-md px-3 py-1 {{ $filtro === 'todas' ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-500' }}">Todas</button>
                </div>
                <div class="flex items-center gap-4">
                    <div class="inline-flex rounded-lg border border-neutral-200 p-0.5 text-sm dark:border-neutral-700">
                        <button type="button" x-on:click="vista = 'compacta'"
                            x-bind:class="vista === 'compacta' ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-500'"
                            class="rounded-md px-3 py-1">Compacta</button>
                        <button type="button" x-on:click="vista = 'ads'"
                            x-bind:class="vista === 'ads' ? 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-500'"
                            class="rounded-md px-3 py-1">Administrador de anuncios</button>
                    </div>
                    <button type="button" x-show="vista === 'compacta'" class="text-sm text-zinc-500 underline decoration-dotted hover:text-zinc-800 dark:hover:text-white" x-on:click="mas = ! mas">
                        <span x-text="mas ? 'Menos columnas' : 'Más columnas'"></span>
                    </button>
                </div>
            </div>

            <div x-show="vista === 'ads'" x-cloak>
                @include('livewire.dashboard.facebook.partials.tabla-ads-manager', ['tabla' => $this->tablaAds])
            </div>

            <div x-show="vista === 'compacta'" class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="whitespace-nowrap px-3 py-2">
                                <button type="button" wire:click="ordenarPor('campana')" class="font-medium hover:text-zinc-900 dark:hover:text-white">
                                    Campaña @if ($orden === 'campana') {{ $direccion === 'asc' ? '▲' : '▼' }} @endif
                                </button>
                            </th>
                            @foreach ($colsBase as $clave => $etiqueta)
                                <th class="whitespace-nowrap px-3 py-2 {{ $clave === 'estado' ? '' : 'text-right' }}">
                                    <button type="button" wire:click="ordenarPor('{{ $clave }}')" class="font-medium hover:text-zinc-900 dark:hover:text-white">
                                        {{ $etiqueta }} @if ($orden === $clave) {{ $direccion === 'asc' ? '▲' : '▼' }} @endif
                                    </button>
                                </th>
                            @endforeach
                            @foreach ($colsExtra as $clave => $etiqueta)
                                <th x-show="mas" class="whitespace-nowrap px-3 py-2 text-right">
                                    <button type="button" wire:click="ordenarPor('{{ $clave }}')" class="font-medium hover:text-zinc-900 dark:hover:text-white">
                                        {{ $etiqueta }} @if ($orden === $clave) {{ $direccion === 'asc' ? '▲' : '▼' }} @endif
                                    </button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->ranking as $fila)
                            @php
                                [$estadoTxt, $estadoClase] = $estados[$fila['estado']] ?? [$fila['estado'] ?? '—', 'text-zinc-400'];
                                $obj = $objetivos[$fila['objetivo']] ?? null;
                                $claseIndice = $fila['indice'] === null ? 'text-zinc-400' : ($fila['indice'] >= 1 ? 'text-emerald-600' : ($fila['indice'] < 0.7 ? 'text-red-600' : 'text-amber-600'));
                            @endphp
                            <tr wire:key="camp-{{ $loop->index }}-{{ $fila['campana'] }}"
                                class="cursor-pointer border-t border-neutral-200 hover:bg-neutral-50 dark:border-neutral-700 dark:hover:bg-neutral-800"
                                x-on:click="tab = 'detalle'; sub = 'rendimiento'; $wire.verCampana(@js($fila['campana']))">
                                <td class="px-3 py-2 font-medium">
                                    {{ $fila['campana'] !== '' ? $fila['campana'] : '(sin nombre)' }}
                                    @if ($obj)
                                        <span class="ml-1 rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] font-normal text-zinc-600 dark:bg-neutral-700 dark:text-zinc-300" title="{{ $obj[1] }}">{{ $obj[0] }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 {{ $estadoClase }}">{{ $estadoTxt }}</td>
                                <td class="px-3 py-2 text-right text-amber-600">{{ $dinero($fila['inversion']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $num($fila['mensajes']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $dinero($fila['costo_por_mensaje']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $num($fila['ctr'], 2) }}%</td>
                                <td class="px-3 py-2 text-right {{ $fila['frecuencia'] >= 3 ? 'font-medium text-red-600' : '' }}">{{ $num($fila['frecuencia'], 2) }}</td>
                                <td class="px-3 py-2 text-right font-medium {{ $claseIndice }}">{{ $fila['indice'] === null ? '—' : $num($fila['indice'], 2) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['alcance']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['impresiones']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['clics']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $dinero($fila['cpc']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $dinero($fila['cpm']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['resultados']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $dinero($fila['costo_por_resultado']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['pct_inversion'], 1) }}%</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $num($fila['pct_mensajes'], 1) }}%</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $dinero($fila['presupuesto_diario']) }}</td>
                                <td x-show="mas" class="px-3 py-2 text-right">{{ $dinero($fila['presupuesto_total']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="19" class="px-3 py-6 text-center text-zinc-500">
                                    @if ($filtro === 'activas')
                                        Ninguna campaña activa tuvo actividad en este rango.
                                        <button type="button" class="underline" wire:click="$set('filtro', 'todas')">Ver todas</button>
                                    @else
                                        Sin campañas con actividad en el rango seleccionado.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($this->ocultasPorFiltro > 0)
                <flux:text class="text-xs text-zinc-500">
                    {{ $this->ocultasPorFiltro }} {{ $this->ocultasPorFiltro === 1 ? 'campaña no activa está oculta' : 'campañas no activas están ocultas' }}.
                    <button type="button" class="underline" wire:click="$set('filtro', 'todas')">Ver todas</button>
                </flux:text>
            @endif

            <flux:text class="text-xs text-zinc-500">
                Una fila por campaña con actividad en el rango; haz clic en una para ver su detalle. El <strong>índice</strong> compara qué parte de los mensajes trae con qué parte de la inversión se lleva: 1,00 o más (verde) rinde igual o mejor de lo que cuesta, menos de 0,70 (rojo) se lleva mucha inversión para lo que trae, y "—" indica que no hubo mensajes. Frecuencia de 3 o más (rojo): cada persona ya vio el anuncio varias veces.
            </flux:text>
            <details class="text-xs text-zinc-500">
                <summary class="cursor-pointer">¿Cómo leer esta tabla?</summary>
                <div class="mt-2 flex flex-col gap-1">
                    <p><strong>Mensajes:</strong> conversaciones de WhatsApp iniciadas desde el anuncio. <strong>Costo/Mensaje:</strong> inversión ÷ mensajes, el valor para comparar campañas del mismo objetivo.</p>
                    <p><strong>CTR:</strong> % de impresiones que terminaron en clic. <strong>Frecuencia:</strong> veces promedio que cada persona vio el anuncio (impresiones ÷ alcance).</p>
                    <p><strong>Objetivo</strong> (etiqueta junto al nombre): lo que la campaña le pidió a Meta optimizar. El índice de mensajes solo es justo entre campañas de Interacción; una de Tráfico o Reconocimiento se evalúa por clics, visitas o alcance. Pasa el cursor sobre la etiqueta para ver su significado.</p>
                    <p><strong>Resultados:</strong> todas las acciones que Meta registra (reproducciones, reacciones, clics, mensajes...): útil como referencia general, pero no comparable entre campañas de distinto objetivo.</p>
                    <p><strong>Estado, objetivo y presupuesto</strong> son los valores actuales en Meta y no dependen del rango; un presupuesto "—" significa que se define a nivel de conjunto de anuncios. "% inversión" y "% mensajes" se calculan sobre todas las campañas del rango.</p>
                </div>
            </details>
        </div>

        {{-- ================= PESTAÑA: DETALLE ================= --}}
        <div x-show="tab === 'detalle'" x-cloak class="flex flex-col gap-4">
            <flux:field class="w-full sm:w-96">
                <flux:label>Campaña</flux:label>
                <flux:select wire:model.live="campana" x-on:change="sub = 'rendimiento'">
                    <option value="">Todas (total)</option>
                    @foreach ($this->campanasDisponibles as $nombre)
                        <option value="{{ $nombre }}">{{ $nombre }}</option>
                    @endforeach
                </flux:select>
            </flux:field>

            @if ($info)
                @php
                    [$eTxt, $eClase] = $estados[$info['estado']] ?? [$info['estado'] ?? '—', 'text-zinc-500'];
                    $objInfo = $objetivos[$info['objetivo']] ?? null;
                @endphp
                <flux:text class="text-sm text-zinc-500">
                    Estado: <span class="font-medium {{ $eClase }}">{{ $eTxt }}</span>
                    · Objetivo: <span class="font-medium">{{ $objInfo[0] ?? ($info['objetivo'] ?? '—') }}</span>
                    · Presupuesto diario: {{ $dinero($info['presupuesto_diario']) }}
                    · Presupuesto total: {{ $dinero($info['presupuesto_total']) }}
                    @if ($objInfo)
                        <br><span class="text-xs">{{ $objInfo[1] }}</span>
                    @endif
                </flux:text>
            @endif

            {{-- Subpestañas --}}
            <div class="flex flex-wrap gap-1 border-b border-neutral-200 dark:border-neutral-700">
                @foreach ([['rendimiento', 'Rendimiento', true], ['ads', 'Administrador de anuncios', true], ['anuncios', 'Anuncios', true], ['fatiga', 'Fatiga', true], ['trafico', 'Tráfico', $hayTrafico], ['video', 'Video', $hayVideo]] as [$clave, $etiqueta, $visible])
                    @if ($visible)
                        <button type="button" wire:key="sub-{{ $clave }}"
                            x-on:click="sub = '{{ $clave }}'; $nextTick(() => $dispatch('fb-tab-shown'))"
                            x-bind:class="sub === '{{ $clave }}' ? 'border-b-2 border-amber-500 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                            class="px-3 py-1.5 text-sm">{{ $etiqueta }}</button>
                    @endif
                @endforeach
            </div>

            {{-- Rendimiento --}}
            <div x-show="sub === 'rendimiento'" class="flex flex-col gap-3">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    @foreach ($kpisPrincipales as [$etiqueta, $valor, $clase])
                        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                            <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                            <flux:heading size="lg" class="{{ $clase }}">{{ $valor }}</flux:heading>
                        </div>
                    @endforeach
                </div>
                <details class="text-sm">
                    <summary class="cursor-pointer text-zinc-500">Ver más métricas</summary>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                        @foreach ($kpisSecundarios as [$etiqueta, $valor])
                            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                                <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                                <flux:heading size="lg">{{ $valor }}</flux:heading>
                            </div>
                        @endforeach
                    </div>
                </details>
                <flux:text class="text-xs text-zinc-500">
                    Métricas de la campaña elegida (o del total) en el rango, calculadas desde los totales y no promediando días.
                </flux:text>

                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="md">Inversión y mensajes {{ $textoGranularidad }}</flux:heading>
                    <div wire:ignore class="mt-4 h-72">
                        <canvas id="fb-campanas-chart"></canvas>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Barras: lo invertido; línea verde: mensajes de WhatsApp. Si la inversión sube y los mensajes no, el costo por mensaje se está encareciendo. Con rangos largos se agrupa por semana o mes para que se lea; en la leyenda puedes activar los resultados (todas las acciones de Meta).
                    </flux:text>
                </div>
            </div>

            {{-- Administrador de anuncios --}}
            <div x-show="sub === 'ads'" x-cloak>
                @include('livewire.dashboard.facebook.partials.tabla-ads-manager', ['tabla' => $this->tablaAdsSeleccion])
            </div>

            {{-- Anuncios de la campaña --}}
            <div x-show="sub === 'anuncios'" x-cloak class="flex flex-col gap-3">
                @php
                    $an = $this->anuncios;
                    $thA = 'whitespace-nowrap px-3 py-2 text-right font-medium';
                    $tdA = 'whitespace-nowrap px-3 py-2 text-right';
                    $numA = fn ($v) => $v === null || (float) $v === 0.0 ? '—' : $num($v);
                @endphp

                @if ($an['filas'] === [])
                    <flux:callout icon="information-circle" color="zinc">
                        No hay anuncios con actividad en este rango{{ $this->anunciosDesde ? ' (hay datos de anuncios desde el '.$this->anunciosDesde.')' : '; se cargan en el próximo "Actualizar datos"' }}.
                    </flux:callout>
                @else
                    <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                                <tr>
                                    <th class="sticky left-0 z-10 whitespace-nowrap bg-neutral-50 px-3 py-2 font-medium dark:bg-neutral-800">Anuncio</th>
                                    @if ($campana === '')
                                        <th class="whitespace-nowrap px-3 py-2 font-medium">Campaña</th>
                                    @endif
                                    <th class="whitespace-nowrap px-3 py-2 font-medium">Conjunto de anuncios</th>
                                    <th class="whitespace-nowrap px-3 py-2 font-medium">Estado</th>
                                    <th class="{{ $thA }}">Resultados</th>
                                    <th class="{{ $thA }}">Costo por resultado</th>
                                    <th class="{{ $thA }}">Monto gastado</th>
                                    <th class="{{ $thA }}">Impresiones</th>
                                    <th class="{{ $thA }}">Alcance</th>
                                    <th class="{{ $thA }}">Clics en el enlace</th>
                                    <th class="{{ $thA }}">CTR (enlace)</th>
                                    <th class="{{ $thA }}">Visitas a la página</th>
                                    <th class="{{ $thA }}">Costo por visita</th>
                                    <th class="{{ $thA }}">Mensajes</th>
                                    <th class="{{ $thA }}">Clientes potenciales</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($an['filas'] as $a)
                                    @php [$eTxt, $eCls] = $estados[$a['estado']] ?? [$a['estado'] ?: '—', 'text-zinc-400']; @endphp
                                    <tr wire:key="anuncio-{{ $loop->index }}" class="border-t border-neutral-200 dark:border-neutral-700">
                                        <td class="sticky left-0 z-10 bg-white px-3 py-2 font-medium dark:bg-neutral-900">{{ $a['anuncio'] !== '' ? $a['anuncio'] : '(sin nombre)' }}</td>
                                        @if ($campana === '')
                                            <td class="whitespace-nowrap px-3 py-2">{{ $a['campana'] }}</td>
                                        @endif
                                        <td class="whitespace-nowrap px-3 py-2">{{ $a['conjunto'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 {{ $eCls }}">{{ $eTxt }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['resultados']) }}</td>
                                        <td class="{{ $tdA }}">{{ $dinero($a['costo_por_resultado']) }}</td>
                                        <td class="{{ $tdA }} text-amber-600">{{ $dinero($a['gasto']) }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['impresiones']) }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['alcance']) }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['clics_enlace']) }}</td>
                                        <td class="{{ $tdA }}">{{ $a['ctr_enlace'] === null ? '—' : number_format($a['ctr_enlace'], 2, ',', '.').'%' }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['visitas_pagina']) }}</td>
                                        <td class="{{ $tdA }}">{{ $dinero($a['costo_por_visita']) }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['mensajes']) }}</td>
                                        <td class="{{ $tdA }}">{{ $numA($a['leads']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @php $tt = $an['totales']; @endphp
                            <tfoot class="border-t-2 border-neutral-300 bg-neutral-50 font-medium dark:border-neutral-600 dark:bg-neutral-800">
                                <tr>
                                    <td class="sticky left-0 z-10 bg-neutral-50 px-3 py-2 dark:bg-neutral-800">Total de {{ count($an['filas']) }} anuncios</td>
                                    <td @if ($campana === '') colspan="3" @else colspan="2" @endif></td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['resultados']) }}</td>
                                    <td class="{{ $tdA }}">{{ $dinero($tt['costo_por_resultado']) }}</td>
                                    <td class="{{ $tdA }}">{{ $dinero($tt['gasto']) }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['impresiones']) }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['alcance']) }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['clics_enlace']) }}</td>
                                    <td class="{{ $tdA }}">{{ $tt['ctr_enlace'] === null ? '—' : number_format($tt['ctr_enlace'], 2, ',', '.').'%' }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['visitas_pagina']) }}</td>
                                    <td class="{{ $tdA }}">{{ $dinero($tt['costo_por_visita']) }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['mensajes']) }}</td>
                                    <td class="{{ $tdA }}">{{ $numA($tt['leads']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif

                <flux:text class="text-xs text-zinc-500">
                    Anuncios de {{ $campana === '' ? 'todas las campañas' : 'la campaña elegida' }} con actividad en el rango, ordenados por inversión. Sirve para ver qué creativo o conjunto de anuncios está rindiendo mejor dentro de una campaña. A nivel de anuncio solo se guardan los últimos 90 días{{ $this->anunciosDesde ? ' (datos desde el '.$this->anunciosDesde.')' : '' }}; un rango más largo se recorta a ese período. "Resultados" sigue el objetivo de la campaña, igual que en el Administrador de anuncios.
                </flux:text>
            </div>

            {{-- Fatiga --}}
            <div x-show="sub === 'fatiga'" x-cloak class="flex flex-col gap-3">
                @if ($campana === '')
                    <flux:callout icon="information-circle" color="zinc">
                        La fatiga se evalúa campaña por campaña. Elige una arriba o haz clic en una fila de la tabla.
                    </flux:callout>
                @elseif ($fatiga === null)
                    <flux:text class="text-sm text-zinc-500">No hay datos de esta campaña en el rango seleccionado.</flux:text>
                @else
                    <flux:callout
                        :color="$fatiga['nivel'] === 'alerta' ? 'red' : ($fatiga['nivel'] === 'atencion' ? 'amber' : 'green')"
                        :icon="$fatiga['nivel'] === 'ok' ? 'check-circle' : 'exclamation-triangle'"
                        :heading="$fatiga['nivel'] === 'alerta' ? 'Posible fatiga del anuncio' : ($fatiga['nivel'] === 'atencion' ? 'Conviene vigilarla' : 'Sin señales de fatiga')">
                        @if ($fatiga['motivos'])
                            <ul class="list-disc pl-5">
                                @foreach ($fatiga['motivos'] as $motivo)
                                    <li>{{ $motivo }}</li>
                                @endforeach
                            </ul>
                        @elseif ($fatiga['comparable'])
                            El CTR y el costo por mil impresiones se mantienen estables frente a la semana anterior.
                        @else
                            Sin alertas, pero no hay dos semanas de datos para comparar el CTR y el CPM.
                        @endif
                    </flux:callout>
                    @if ($fatiga['comparable'])
                        <flux:text class="text-sm text-zinc-500">
                            Últimos 7 días vs. los 7 anteriores: CTR {{ $fatiga['ctr'] > 0 ? '+' : '' }}{{ $num($fatiga['ctr'] ?? 0, 1) }}%
                            · CPM {{ $fatiga['cpm'] > 0 ? '+' : '' }}{{ $num($fatiga['cpm'] ?? 0, 1) }}%
                            @if ($fatiga['costo_mensaje'] !== null)
                                · Costo por mensaje {{ $fatiga['costo_mensaje'] > 0 ? '+' : '' }}{{ $num($fatiga['costo_mensaje'], 1) }}%
                            @endif
                        </flux:text>
                    @endif
                @endif

                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="md">CTR y CPM {{ $textoGranularidad }}</flux:heading>
                    <div wire:ignore class="mt-4 h-64">
                        <canvas id="fb-campanas-fatiga-chart"></canvas>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Hay fatiga cuando el CTR (línea azul) cae mientras el CPM (barras doradas) sube: el público ya vio el anuncio y cada impresión rinde menos. Es una señal para renovar el creativo o el público, no una orden. Se compara la última semana con datos contra la anterior.
                    </flux:text>
                </div>
            </div>

            {{-- Tráfico --}}
            @if ($hayTrafico)
                <div x-show="sub === 'trafico'" x-cloak class="flex flex-col gap-3">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        @foreach ($trafico as [$etiqueta, $valor])
                            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                                <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                                <flux:heading size="lg">{{ $valor }}</flux:heading>
                            </div>
                        @endforeach
                    </div>
                    <flux:text class="text-xs text-zinc-500">
                        CTR de enlace: % de impresiones que terminaron en un clic hacia tu enlace. Visitas ÷ clics de enlace: cuántos de quienes hicieron clic llegaron a cargar la página; si es bajo (menos de 70%) hay clics accidentales o un sitio lento. Las visitas solo se registran si el destino tiene el píxel de Meta instalado; un "0" puede significar que no está instalado.
                    </flux:text>
                </div>
            @endif

            {{-- Video --}}
            @if ($hayVideo)
                <div x-show="sub === 'video'" x-cloak class="flex flex-col gap-3">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($video as [$etiqueta, $valor])
                            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                                <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                                <flux:heading size="lg">{{ $valor }}</flux:heading>
                            </div>
                        @endforeach
                    </div>
                    <flux:text class="text-xs text-zinc-500">
                        Retención: de quienes vieron al menos 3 segundos, qué porcentaje llegó al 25%, 50%, 75% y 100% del video; una caída fuerte entre dos hitos indica en qué parte se pierde a la gente. ThruPlay: reproducciones de 15 segundos, o del video completo si dura menos.
                    </flux:text>
                </div>
            @endif
        </div>
    @endif
</div>

@script
<script>
    let chart = null;
    let chartFatiga = null;

    const opcionesComunes = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
    };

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
                        label: 'Mensajes WhatsApp',
                        data: serie.map(d => d.mensajes),
                        borderColor: '#059669',
                        backgroundColor: '#059669',
                        tension: 0.3,
                        pointRadius: 2,
                        yAxisID: 'y1',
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
                        hidden: true,
                        yAxisID: 'y2',
                    },
                ],
            },
            options: {
                ...opcionesComunes,
                scales: {
                    y: { position: 'left', beginAtZero: true },
                    y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
                    y2: { position: 'right', beginAtZero: true, display: 'auto', grid: { drawOnChartArea: false } },
                },
            },
        });
    };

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
                ...opcionesComunes,
                scales: {
                    y: { position: 'left', beginAtZero: true },
                    y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false } },
                },
            },
        });
    };

    const renderTodo = (serie) => { render(serie); renderFatiga(serie); };

    renderTodo(@js($this->serie()));
    $wire.on('fb-campanas-chart-update', ({ serie }) => renderTodo(serie));

    // Los gráficos nacen en pestañas ocultas (0 px de ancho): al mostrarlas hay que reajustarlos.
    $wire.el.addEventListener('fb-tab-shown', () => { chart?.resize(); chartFatiga?.resize(); });
</script>
@endscript
