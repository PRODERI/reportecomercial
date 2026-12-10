@php
    $num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $a = $this->analisis;
    $k = $a['kpis'];

    $kpiCards = [
        ['Afiliados', $num($k['personas']), 'Personas distintas que llenaron el formulario.'],
        ['Promedio mensual', $k['promedio_mensual'] === null ? '—' : number_format($k['promedio_mensual'], 1, ',', '.'), 'Afiliados nuevos por mes en el rango.'],
        ['Mes pico', $k['pico'] ? ucfirst($k['pico']['etiqueta']) : '—', $k['pico'] ? $num($k['pico']['valor']).' afiliados nuevos ese mes.' : 'Requiere fecha de envío.'],
        ['Envíos del formulario', $num($k['envios']), $num($k['repiten']).' personas ('.$pct($k['tasa_repiten']).') lo enviaron más de una vez.'],
        ['Fuera de Colombia', $pct($k['internacional']), 'Afiliados de '.$num($k['paises']).' países.'],
        ['Ciudades', $num($k['ciudades']), 'Ciudades distintas de donde llegan.'],
        ['Independientes', $num($k['independientes']), $pct($k['tasa_independientes']).' no se afilian a nombre de una empresa.'],
    ];
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Acoficum — Afiliados</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Cómo, cuándo y dónde llegan las personas que llenan el formulario de afiliación de acoficum.org.
            @if ($desde && $hasta) Rango: {{ $desde }} — {{ $hasta }}. @endif
        </flux:text>
    </div>

    @if ($k['personas'] === 0 && $preset === 'todo')
        <flux:callout icon="information-circle" color="zinc">
            Todavía no hay afiliaciones. Llegan solas cuando alguien envía el formulario de acoficum.org; el histórico se carga una vez con <code>php artisan afiliaciones:importar</code>.
        </flux:callout>
    @else
        @include('livewire.dashboard.afiliacion.partials.filtros')

        @if ($a['sin_fecha_total'] > 0)
            <flux:callout icon="exclamation-triangle" color="amber" heading="{{ $num($a['sin_fecha_total']) }} afiliados sin fecha de envío">
                Se cuentan en "Todo el período" y en los análisis de dónde y quiénes, pero no en los de cuándo (meses, años, días y horas) ni al elegir un rango de fechas.
            </flux:callout>
        @endif

        {{-- KPIs --}}
        <div class="flex flex-col gap-2">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($kpiCards as [$etiqueta, $valor, $detalle])
                    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="kpi-{{ $loop->index }}">
                        <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                        <flux:heading size="lg">{{ $valor }}</flux:heading>
                        <flux:text class="text-xs text-zinc-500">{{ $detalle }}</flux:text>
                    </div>
                @endforeach
            </div>
            <flux:text class="text-xs text-zinc-500">
                Cada persona se cuenta una sola vez aunque haya enviado el formulario varias veces (se reconoce por su cédula, o por su correo si no dejó cédula) y se ubica en la fecha de su primer envío.
            </flux:text>
        </div>

        @if ($a['con_fecha'] > 0)
            {{-- Cuándo --}}
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Afiliados nuevos por mes</flux:heading>
                <div wire:ignore class="mt-4 h-80">
                    <canvas id="afiliados-mes-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cada barra es la cantidad de personas que llenaron el formulario por primera vez ese mes; la barra dorada es el mes pico y la línea punteada, el promedio mensual. Los picos suelen coincidir con campañas, eventos o fechas regulatorias: compáralos con el calendario de actividades para saber qué atrajo más afiliados.
                </flux:text>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="lg">Meses pico</flux:heading>
                    <table class="mt-3 w-full text-sm">
                        <tbody>
                            @foreach ($a['meses_pico'] as $m)
                                <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="pico-{{ $m['mes'] }}">
                                    <td class="py-2">{{ $loop->iteration }}. {{ ucfirst($m['etiqueta']) }}</td>
                                    <td class="py-2 text-right font-medium">{{ $num($m['valor']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Los cinco meses con más afiliados nuevos del rango.
                    </flux:text>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 lg:col-span-2 dark:border-neutral-700">
                    <flux:heading size="lg">Afiliados por año</flux:heading>
                    <div wire:ignore class="mt-4 h-56">
                        <canvas id="afiliados-anio-chart"></canvas>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Afiliados nuevos por año. Un año incompleto (el actual o el primero del histórico) se verá más bajo sin que eso signifique una caída.
                    </flux:text>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="lg">Día de la semana</flux:heading>
                    <div wire:ignore class="mt-4 h-64">
                        <canvas id="afiliados-dia-chart"></canvas>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        Qué días llena la gente el formulario por primera vez. Sirve para elegir cuándo publicar o enviar correos invitando a afiliarse.
                    </flux:text>
                </div>
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                    <flux:heading size="lg">Hora del día</flux:heading>
                    <div wire:ignore class="mt-4 h-64">
                        <canvas id="afiliados-hora-chart"></canvas>
                    </div>
                    <flux:text class="mt-2 text-xs text-zinc-500">
                        A qué hora (de Colombia) llegan los formularios. Las horas con más envíos son el mejor momento para lanzar una campaña.
                    </flux:text>
                </div>
            </div>
        @endif

        {{-- Dónde --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Por país</flux:heading>
                <div wire:ignore class="mt-4 h-80">
                    <canvas id="afiliados-pais-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    De dónde son los afiliados (los 10 países con más). "Sin dato" son registros antiguos en los que el país no era obligatorio.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Por ciudad</flux:heading>
                <div wire:ignore class="mt-4 h-80">
                    <canvas id="afiliados-ciudad-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las 15 ciudades con más afiliados. La ciudad se escribe a mano en el formulario, así que se unen variantes como "BOGOTA" y "Bogotá D.C."; algunas pueden seguir separadas si están mal escritas.
                </flux:text>
            </div>
        </div>

        {{-- Quiénes --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Perfil por cargo</flux:heading>
                <div wire:ignore class="mt-4 h-80">
                    <canvas id="afiliados-perfil-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    El cargo es texto libre, así que se agrupa por palabras clave (por ejemplo, todo lo que menciona "cumplimiento" u "oficial" cuenta como oficial de cumplimiento).
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Empresas con más afiliados</flux:heading>
                <div wire:ignore class="mt-4 h-80">
                    <canvas id="afiliados-empresa-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Empresas de donde llegan varias personas: son candidatas a una afiliación corporativa. Se ignoran diferencias como "S.A.S." o mayúsculas al agrupar, y no se incluyen los independientes (se cuentan en su propio indicador arriba).
                </flux:text>
            </div>
        </div>

        @if ($a['tabla_mensual'] !== [])
            <div class="flex flex-col gap-2">
                <flux:heading size="lg">Detalle mensual</flux:heading>
                <div class="max-h-96 overflow-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                            <tr>
                                <th class="px-4 py-2">Mes</th>
                                <th class="px-4 py-2 text-right">Afiliados nuevos</th>
                                <th class="px-4 py-2 text-right">Vs. mes anterior</th>
                                <th class="px-4 py-2 text-right">Acumulado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($a['tabla_mensual'] as $m)
                                <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="mes-{{ $m['mes'] }}">
                                    <td class="px-4 py-2">{{ ucfirst($m['etiqueta']) }}</td>
                                    <td class="px-4 py-2 text-right font-medium">{{ $num($m['valor']) }}</td>
                                    <td class="px-4 py-2 text-right {{ $m['variacion'] === null ? 'text-zinc-400' : ($m['variacion'] >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400') }}">
                                        {{ $m['variacion'] === null ? '—' : ($m['variacion'] >= 0 ? '+' : '').number_format($m['variacion'], 0, ',', '.').'%' }}
                                    </td>
                                    <td class="px-4 py-2 text-right">{{ $num($m['acumulado']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <flux:text class="text-xs text-zinc-500">
                    Mes a mes, del más reciente al más antiguo. "Acumulado" es el total de afiliados con fecha que había al cierre de cada mes.
                </flux:text>
            </div>
        @endif
    @endif
</div>

@script
<script>
    const graficos = {};
    const r = window.reportes;

    const render = (g) => {
        r.tendencia(graficos, 'afiliados-mes-chart', g.mes ?? [], { etiqueta: 'Afiliados nuevos' });
        r.barras(graficos, 'afiliados-anio-chart', g.anio ?? [], { etiqueta: 'Afiliados nuevos', color: r.colores.DORADO });
        r.barras(graficos, 'afiliados-dia-chart', g.dia ?? [], { etiqueta: 'Afiliados' });
        r.barras(graficos, 'afiliados-hora-chart', g.hora ?? [], { etiqueta: 'Afiliados' });
        r.barras(graficos, 'afiliados-pais-chart', g.pais ?? [], { etiqueta: 'Afiliados', color: r.colores.DORADO, horizontal: true });
        r.barras(graficos, 'afiliados-ciudad-chart', g.ciudad ?? [], { etiqueta: 'Afiliados', color: r.colores.DORADO, horizontal: true });
        r.barras(graficos, 'afiliados-perfil-chart', g.perfil ?? [], { etiqueta: 'Afiliados', horizontal: true });
        r.barras(graficos, 'afiliados-empresa-chart', g.empresa ?? [], { etiqueta: 'Afiliados', horizontal: true });
    };

    render(@js($a['graficos']));
    // Livewire re-pinta el HTML antes de que llegue el evento: se espera un ciclo
    // para que existan los canvas que aparecen al cambiar el rango.
    $wire.on('afiliados-chart-update', ({ graficos: g }) => setTimeout(() => render(g)));
</script>
@endscript
