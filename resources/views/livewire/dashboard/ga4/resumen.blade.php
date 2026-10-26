@php
    $num = fn ($v, $d = 0) => number_format($v, $d, ',', '.');
    $r = $this->resumen;
    $cmp = $this->comparativa;
    $duracion = (int) round($r['averageSessionDuration'] ?? 0);
    $duracionFormateada = sprintf('%d:%02d', intdiv($duracion, 60), $duracion % 60);
    $minSeg = fn ($s) => sprintf('%d:%02d', intdiv((int) $s, 60), ((int) $s) % 60);

    // Variación frente al periodo anterior: flecha y color (en todos los KPIs, subir es bueno).
    $delta = function (string $kpi) use ($cmp, $num) {
        $v = $cmp[$kpi]['variacion'] ?? null;
        if ($v === null) {
            return null;
        }
        $color = $v > 0 ? 'text-emerald-600' : ($v < 0 ? 'text-red-600' : 'text-zinc-400');
        $flecha = $v > 0 ? '▲' : ($v < 0 ? '▼' : '■');

        return '<span class="text-xs font-medium '.$color.'">'.$flecha.' '.($v > 0 ? '+' : '').$num($v, 1).' '.($cmp[$kpi]['unidad'] === 'pts' ? 'pts' : '%').'</span>';
    };

    $kpiCards = [
        ['Sesiones', $num($r['sessions'] ?? 0), 'sessions', 'text-red-600'],
        ['Usuarios Activos', $num($r['activeUsers'] ?? 0), 'activeUsers', ''],
        ['Usuarios Nuevos', $num($r['newUsers'] ?? 0), 'newUsers', ''],
        ['Tasa de Engagement', $num($r['engagementRate'] ?? 0, 1).'%', 'engagementRate', ''],
        ['Duración Promedio', $duracionFormateada, 'averageSessionDuration', ''],
        ['Vistas de Página', $num($r['screenPageViews'] ?? 0), 'screenPageViews', ''],
        ['Eventos Clave', $num($r['keyEvents'] ?? 0), 'keyEvents', ''],
        ['Tasa de Conversión', $num($r['conversionRate'] ?? 0, 1).'%', 'conversionRate', ''],
    ];

    // Qué significa cada canal del "grupo de canales predeterminado" de GA4 (así los clasifica Google).
    $glosarioCanales = [
        'Direct' => 'Entraron escribiendo la dirección, desde un favorito o desde un enlace sin información de origen (WhatsApp, correo, PDF, apps). Un porcentaje muy alto suele indicar enlaces sin UTM.',
        'Organic Search' => 'Llegaron desde un buscador (Google, Bing...) haciendo clic en un resultado no pagado.',
        'Organic Social' => 'Llegaron desde redes sociales sin pauta: publicaciones, perfiles o enlaces compartidos en Facebook, Instagram, LinkedIn, etc.',
        'Paid Social' => 'Llegaron desde anuncios pagados en redes sociales (por ejemplo, Meta Ads) con el enlace correctamente etiquetado.',
        'Paid Search' => 'Llegaron desde anuncios pagados en buscadores (Google Ads).',
        'Display' => 'Llegaron desde anuncios gráficos (banners) en otros sitios.',
        'Cross-network' => 'Llegaron desde campañas que combinan varias redes (por ejemplo, Performance Max).',
        'Unassigned' => 'GA4 no pudo clasificar la visita: su fuente y medio no encajan en ninguna regla (por ejemplo, un utm_medium mal escrito). Se corrige estandarizando los UTM.',
        'Referral' => 'Llegaron desde un enlace en otro sitio web que no es buscador ni red social.',
        'Email' => 'Llegaron desde un correo: enlaces con utm_medium=email o desde servicios de correo.',
        'SMS' => 'Llegaron desde mensajes de texto con el enlace etiquetado como sms.',
        'Affiliates' => 'Llegaron desde enlaces de afiliados.',
        'AI Assistant' => 'Llegaron desde asistentes de inteligencia artificial (ChatGPT, Gemini, Perplexity, Copilot...) al hacer clic en un enlace de sus respuestas.',
        'Organic Video' => 'Llegaron desde plataformas de video sin pauta, como YouTube.',
        'Paid Video' => 'Llegaron desde anuncios de video pagados.',
        'Organic Shopping' => 'Llegaron desde resultados de compras no pagados.',
        'Paid Shopping' => 'Llegaron desde anuncios de compras pagados.',
        'Mobile Push Notifications' => 'Llegaron desde notificaciones push de una app.',
        'Audio' => 'Llegaron desde anuncios o enlaces de plataformas de audio.',
    ];
    $sinEventosClave = $this->porCanalAgrupado->isNotEmpty() && $this->porCanalAgrupado->sum('keyEvents') == 0;

    $tabs = ['general' => 'General', 'canales' => 'Canales', 'fuentes' => 'Fuentes y campañas', 'eventos' => 'Eventos clave', 'audiencia' => 'Audiencia'];
@endphp

<div class="flex flex-col gap-6" x-data="{ tab: 'general' }">
    <div>
        <flux:heading size="xl">Google Analytics — Resumen{{ str_ends_with($source, '_proderi') ? ' · Proderi' : '' }}</flux:heading>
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

        @if ($this->alertas->isNotEmpty())
            <flux:callout icon="exclamation-triangle" color="amber" heading="Atención">
                <ul class="list-disc pl-5">
                    @foreach ($this->alertas as $aviso)
                        <li>{{ $aviso }}</li>
                    @endforeach
                </ul>
            </flux:callout>
        @endif

        {{-- Pestañas --}}
        <div class="flex flex-wrap gap-1 border-b border-neutral-200 dark:border-neutral-700">
            @foreach ($tabs as $clave => $etiqueta)
                <button type="button" wire:key="tab-{{ $clave }}"
                    x-on:click="tab = '{{ $clave }}'; $nextTick(() => $dispatch('ga4-tab-shown'))"
                    x-bind:class="tab === '{{ $clave }}' ? 'border-b-2 border-red-600 font-semibold text-zinc-900 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-white'"
                    class="px-4 py-2 text-sm">{{ $etiqueta }}</button>
            @endforeach
        </div>

        {{-- ============ GENERAL ============ --}}
        <div x-show="tab === 'general'" class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($kpiCards as [$etiqueta, $valor, $kpi, $clase])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="kpi-{{ $kpi }}">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg" class="{{ $clase }}">{{ $valor }}</flux:heading>
                        @if ($d = $delta($kpi))
                            <div>{!! $d !!}</div>
                        @endif
                    </div>
                @endforeach
            </div>
            <flux:text class="text-xs text-zinc-500">
                @if ($cmp !== null)
                    Las flechas comparan con el periodo anterior del mismo largo (verde sube, rojo baja; las tasas se comparan en puntos porcentuales).
                @else
                    Para ver la comparación con el periodo anterior, elige un rango que tenga datos previos del mismo largo (por ejemplo, "Últimos 30 días").
                @endif
            </flux:text>
            <details class="text-xs text-zinc-500">
                <summary class="cursor-pointer">¿Qué significa cada métrica?</summary>
                <p class="mt-2">
                    Sesiones: visitas al sitio. Usuarios Activos: personas distintas que entraron. Usuarios Nuevos: cuántos de esos nunca habían visitado antes. Tasa de Engagement: % de sesiones donde la persona realmente interactuó (no se fue de inmediato). Duración Promedio: cuánto tiempo se quedó cada sesión. Vistas de Página: páginas totales vistas. Eventos Clave: acciones importantes registradas (ej. envío de formulario). Tasa de Conversión: % de sesiones que terminaron en un evento clave.
                </p>
            </details>

            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Tendencia de sesiones</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="ga4-resumen-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Muestra si el tráfico del sitio sube o baja día a día en el rango seleccionado.
                </flux:text>
            </div>
        </div>

        {{-- ============ CANALES ============ --}}
        <div x-show="tab === 'canales'" x-cloak class="flex flex-col gap-3">
            @if ($sinEventosClave)
                <flux:callout icon="exclamation-triangle" color="amber" heading="Ningún canal registra eventos clave">
                    Los eventos clave y la conversión salen en 0 en todos los canales. Lo más probable es que en GA4 no haya eventos marcados como clave (Administrar → Eventos → activar "Marcar como evento clave" en los que importan, como el envío de un formulario).
                </flux:callout>
            @endif

            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Canal</th>
                            <th class="px-4 py-2 text-right">Sesiones</th>
                            <th class="px-4 py-2 text-right">% del tráfico</th>
                            @if ($this->hayCalidadCanal)
                                <th class="px-4 py-2 text-right">Engagement</th>
                                <th class="px-4 py-2 text-right">Tiempo por sesión</th>
                            @endif
                            <th class="px-4 py-2 text-right">Eventos clave</th>
                            <th class="px-4 py-2 text-right">Tasa de conversión</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->porCanalAgrupado as $canal)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="canal-{{ $loop->index }}">
                                <td class="px-4 py-2" title="{{ $glosarioCanales[$canal['canal']] ?? '' }}">
                                    <div class="font-medium">{{ $canal['canal'] }}</div>
                                    @if (isset($glosarioCanales[$canal['canal']]))
                                        <div class="max-w-md text-xs font-normal text-zinc-500">{{ $glosarioCanales[$canal['canal']] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right">{{ $num($canal['sessions']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($canal['participacion'], 1) }}%</td>
                                @if ($this->hayCalidadCanal)
                                    <td class="px-4 py-2 text-right">{{ $num($canal['engagementRate'], 1) }}%</td>
                                    <td class="px-4 py-2 text-right">{{ $minSeg($canal['tiempoSesion']) }}</td>
                                @endif
                                <td class="px-4 py-2 text-right">{{ $num($canal['keyEvents']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($canal['conversionRate'], 1) }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango seleccionado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <flux:text class="text-xs text-zinc-500">
                De dónde llega el tráfico y qué tan bien rinde cada canal: no solo cuántas visitas trae, sino cuántas interactúan, cuánto se quedan y cuántas terminan en un evento clave. Un canal con muchas sesiones y poco engagement o conversión trae volumen, no calidad.
                @unless ($this->hayCalidadCanal)
                    Engagement y tiempo por sesión aparecerán tras el próximo refresh de datos.
                @endunless
            </flux:text>
            <details class="text-xs text-zinc-500">
                <summary class="cursor-pointer">¿Qué significa cada columna?</summary>
                <div class="mt-2 flex flex-col gap-1">
                    <p><strong>Sesiones:</strong> visitas al sitio que llegaron por ese canal. <strong>% del tráfico:</strong> qué parte de todas las visitas representa.</p>
                    <p><strong>Engagement:</strong> % de sesiones en las que la persona interactuó de verdad (se quedó más de 10 segundos, vio 2 o más páginas o hizo una acción clave). Lo contrario es rebote.</p>
                    <p><strong>Tiempo por sesión:</strong> minutos y segundos que la persona estuvo activa en el sitio, en promedio.</p>
                    <p><strong>Eventos clave y tasa de conversión:</strong> acciones importantes marcadas en GA4 (formulario enviado, clic en WhatsApp, etc.) y qué % de las sesiones las hizo.</p>
                    <p><strong>Cómo se asigna el canal:</strong> GA4 lo decide automáticamente por la fuente y el medio de cada visita (el origen del enlace y los parámetros UTM). No lo elegimos nosotros.</p>
                </div>
            </details>
        </div>

        {{-- ============ FUENTES Y CAMPAÑAS ============ --}}
        <div x-show="tab === 'fuentes'" x-cloak class="flex flex-col gap-6">
            @if ($this->porFuenteAgrupado->isEmpty())
                <flux:callout icon="information-circle" color="zinc">
                    Sin datos de fuente y campaña en el rango. Si es un snapshot anterior a esta función, pulsa "Actualizar datos".
                    @if (isset($this->avisos['por_fuente']))
                        <br><span class="text-sm">Google respondió: <em>{{ $this->avisos['por_fuente'] }}</em></span>
                    @endif
                </flux:callout>
            @else
                @php($pago = $this->pagoSinUtm)
                @if ($pago['pago'] > 0 && $pago['pct'] >= 20)
                    <flux:callout icon="exclamation-triangle" color="amber" heading="Anuncios sin UTM">
                        El {{ $num($pago['pct'], 1) }}% de las sesiones de tráfico pagado ({{ $num($pago['sinCampana']) }} de {{ $num($pago['pago']) }}) llega sin nombre de campaña. Agrega parámetros UTM a los enlaces de los anuncios para ver el rendimiento de cada campaña en el sitio.
                    </flux:callout>
                @endif

                <div>
                    <flux:heading size="lg">Fuente / medio</flux:heading>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                                <tr>
                                    <th class="px-4 py-2">Fuente / medio</th>
                                    <th class="px-4 py-2 text-right">Sesiones</th>
                                    <th class="px-4 py-2 text-right">% del tráfico</th>
                                    <th class="px-4 py-2 text-right">Engagement</th>
                                    <th class="px-4 py-2 text-right">Eventos clave</th>
                                    <th class="px-4 py-2 text-right">Tasa de conversión</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->porFuenteAgrupado->take(15) as $f)
                                    <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="fuente-{{ $loop->index }}">
                                        <td class="px-4 py-2 font-medium">{{ $f['fuente'] }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['sessions']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['participacion'], 1) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['engagementRate'], 1) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['keyEvents']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['conversionRate'], 1) }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Las 15 fuentes con más sesiones. Distingue, por ejemplo, Facebook de pago (medio cpc o paid) de Facebook orgánico o de referencia.
                    </flux:text>
                </div>

                <div>
                    <flux:heading size="lg">Campañas (UTM)</flux:heading>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                                <tr>
                                    <th class="px-4 py-2">Campaña</th>
                                    <th class="px-4 py-2 text-right">Sesiones</th>
                                    <th class="px-4 py-2 text-right">Engagement</th>
                                    <th class="px-4 py-2 text-right">Eventos clave</th>
                                    <th class="px-4 py-2 text-right">Tasa de conversión</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->porCampanaAgrupado->take(20) as $c)
                                    <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="campana-{{ $loop->index }}">
                                        <td class="px-4 py-2 font-medium">{{ $c['campana'] }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($c['sessions']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($c['engagementRate'], 1) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $num($c['keyEvents']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($c['conversionRate'], 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-6 text-center text-zinc-500">No hay sesiones con campaña (UTM) en el rango seleccionado.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Solo aparecen las sesiones que traen un nombre de campaña en la URL (parámetro utm_campaign). Las visitas directas u orgánicas no lo traen y se ven en la tabla de fuente / medio.
                    </flux:text>
                </div>
            @endif
        </div>

        {{-- ============ EVENTOS CLAVE ============ --}}
        <div x-show="tab === 'eventos'" x-cloak class="flex flex-col gap-3">
            @if ($this->eventosClave->isEmpty())
                <flux:callout icon="information-circle" color="zinc">
                    Sin eventos clave en el rango. Si es un snapshot anterior a esta función, pulsa "Actualizar datos"; si sigue vacío, no hay eventos marcados como clave en GA4.
                    @if (isset($this->avisos['por_evento_clave']))
                        <br><span class="text-sm">Google respondió: <em>{{ $this->avisos['por_evento_clave'] }}</em></span>
                    @endif
                </flux:callout>
            @else
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="md">Eventos clave por día</flux:heading>
                    <div wire:ignore class="mt-4 h-64">
                        <canvas id="ga4-eventos-chart"></canvas>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                    <table class="w-full text-sm">
                        <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                            <tr>
                                <th class="px-4 py-2">Evento</th>
                                <th class="px-4 py-2 text-right">Total</th>
                                <th class="px-4 py-2 text-right">% del total</th>
                                <th class="px-4 py-2 text-right">Promedio diario</th>
                                <th class="px-4 py-2 text-right">Últimos 7 días vs. 7 anteriores</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->eventosClave as $e)
                                <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="evento-{{ $e['evento'] }}">
                                    <td class="px-4 py-2 font-medium">{{ $e['evento'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ $num($e['total']) }}</td>
                                    <td class="px-4 py-2 text-right">{{ $num($e['pct'], 1) }}%</td>
                                    <td class="px-4 py-2 text-right">{{ $num($e['promedio_diario'], 1) }}</td>
                                    <td class="px-4 py-2 text-right font-medium {{ $e['variacion'] === null ? 'text-zinc-400' : ($e['variacion'] >= 0 ? 'text-emerald-600' : 'text-red-600') }}">
                                        {{ $e['variacion'] === null ? '—' : ($e['variacion'] > 0 ? '+' : '').$num($e['variacion'], 1).'%' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <flux:text class="text-xs text-zinc-500">
                Cada fila es una acción marcada como evento clave en GA4 (formulario enviado, clic en WhatsApp, clic de pago...). Muestra cuáles ocurren más y si suben o bajan. La última columna compara la última semana del rango con la anterior; "—" significa que no hay una semana previa con datos.
            </flux:text>
        </div>

        {{-- ============ AUDIENCIA ============ --}}
        <div x-show="tab === 'audiencia'" x-cloak class="flex flex-col gap-6">
            @foreach ([['Dispositivo', $this->dispositivos, 'dispositivo', 'Cómo entra la gente: escritorio (desktop), móvil (mobile) o tablet. Si la mayoría entra por móvil y ahí el engagement o la conversión son bajos, conviene revisar cómo se ve y carga el sitio en el celular.'], ['Usuarios nuevos y recurrentes', $this->tipoUsuario, 'tipo', 'Nuevos: primera visita al sitio. Recurrentes: ya habían estado antes. Un buen porcentaje de recurrentes indica contenido que hace volver a la gente; muchos nuevos con poco engagement, tráfico que no se queda.']] as [$titulo, $filas, $campo, $nota])
                <div wire:key="aud-{{ $campo }}">
                    <flux:heading size="lg">{{ $titulo }}</flux:heading>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                        <table class="w-full text-sm">
                            <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                                <tr>
                                    <th class="px-4 py-2">{{ $titulo === 'Dispositivo' ? 'Dispositivo' : 'Tipo' }}</th>
                                    <th class="px-4 py-2 text-right">Sesiones</th>
                                    <th class="px-4 py-2 text-right">% del tráfico</th>
                                    <th class="px-4 py-2 text-right">Engagement</th>
                                    <th class="px-4 py-2 text-right">Eventos clave</th>
                                    <th class="px-4 py-2 text-right">Tasa de conversión</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $f)
                                    <tr class="border-t border-neutral-100 dark:border-neutral-800">
                                        <td class="px-4 py-2 font-medium">{{ $f[$campo] }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['sessions']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['participacion'], 1) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['engagementRate'], 1) }}%</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['keyEvents']) }}</td>
                                        <td class="px-4 py-2 text-right">{{ $num($f['conversionRate'], 1) }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-6 text-center text-zinc-500">Sin datos en el rango. Si es un snapshot anterior a esta función, pulsa "Actualizar datos".@if (isset($this->avisos['por_'.($campo === 'dispositivo' ? 'dispositivo' : 'tipo_usuario')])) Google respondió: <em>{{ $this->avisos['por_'.($campo === 'dispositivo' ? 'dispositivo' : 'tipo_usuario')] }}</em>@endif</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">{{ $nota }}</flux:text>
                </div>
            @endforeach
        </div>
    @endif
</div>

@script
<script>
    let chart = null;
    let chartEventos = null;
    const colores = ['#c62828', '#d4a017', '#1e3a5f', '#059669', '#7c3aed'];

    const render = (porDia) => {
        const canvas = document.getElementById('ga4-resumen-chart');
        if (! canvas) return;

        if (chart) chart.destroy();

        chart = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: porDia.map(d => d.fecha),
                datasets: [{
                    label: 'Sesiones',
                    data: porDia.map(d => d.sessions),
                    borderColor: '#c62828',
                    backgroundColor: 'rgba(198,40,40,0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false },
        });
    };

    const renderEventos = (eventos) => {
        const canvas = document.getElementById('ga4-eventos-chart');
        if (chartEventos) chartEventos.destroy();
        if (! canvas) { chartEventos = null; return; }

        chartEventos = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: eventos.labels,
                datasets: eventos.datasets.map((d, i) => ({
                    label: d.evento,
                    data: d.datos,
                    borderColor: colores[i % colores.length],
                    backgroundColor: colores[i % colores.length],
                    tension: 0.3,
                    pointRadius: 2,
                })),
            },
            options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false } },
        });
    };

    render(@js($this->porDiaFiltrado()));
    renderEventos(@js($this->serieEventos()));
    $wire.on('ga4-resumen-chart-update', ({ porDia, eventos }) => { render(porDia); renderEventos(eventos); });

    // El gráfico de eventos nace en una pestaña oculta (0 px de ancho): al mostrarla hay que reajustarlo.
    $wire.el.addEventListener('ga4-tab-shown', () => { chart?.resize(); chartEventos?.resize(); });
</script>
@endscript
