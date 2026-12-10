@php
    $num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $cop = fn ($v) => $v === null ? '—' : '$'.number_format((float) $v, 0, ',', '.');
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $a = $this->analisis;
    $k = $a['kpis'];

    $kpiCards = [
        ['Asociados', $num($k['asociados']), $num($k['juridicas']).' son personas jurídicas (empresas).'],
        ['Membresías al día', $num($k['al_dia']), 'Con la suscripción activa en el Portal de Pagos.'],
        ['Usuarios cubiertos', $num($k['usuarios']), 'Una membresía de empresa puede cubrir a varias personas.'],
        ['Ingresos por membresías', $cop($k['ingresos']), 'Valor promedio pagado: '.$cop($k['promedio']).'.'],
        ['Mes pico', $k['pico'] ? ucfirst($k['pico']['etiqueta']) : '—', $k['pico'] ? $num($k['pico']['valor']).' asociados nuevos ese mes.' : 'Sin pagos en el rango.'],
        ['Pagos aprobados', $pct($k['aprobacion']), $num($k['fallidos']).' intentos rechazados; '.$num($k['sin_pagar']).' interesados nunca lograron pagar.'],
        ['Con descuento', $num($k['con_descuento']), $pct($k['tasa_descuento']).' de los asociados; '.$cop($k['descuentos']).' descontados.'],
        ['Renuevan en 90 días', $num($k['renuevan_90']), 'Membresías que vencen en los próximos tres meses.'],
    ];
@endphp

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Acoficum — Asociados</flux:heading>
        <flux:text class="mt-1 text-zinc-500">
            Quiénes pagan la membresía de asociado en el Portal de Pagos, cuándo y desde dónde se asociaron.
            @if ($desde && $hasta) Rango: {{ $desde }} — {{ $hasta }}. @endif
        </flux:text>
    </div>

    @if ($k['asociados'] === 0 && $preset === 'todo')
        <flux:callout icon="information-circle" color="zinc">
            Todavía no hay pagos de la membresía sincronizados desde el Portal de Pagos. Usa "Actualizar datos" en el menú lateral.
        </flux:callout>
    @else
        @include('livewire.dashboard.afiliacion.partials.filtros')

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
                Asociado es quien tiene al menos un pago aprobado de la membresía; se cuenta en el mes de su primer pago. Los ingresos, los pagos aprobados y los descuentos cuentan todos los cobros del rango, incluidas las renovaciones. "Renuevan en 90 días" no depende del rango: mira siempre desde hoy.
            </flux:text>
        </div>

        {{-- Cuándo --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Asociados nuevos e ingresos por mes</flux:heading>
            <div wire:ignore class="mt-4 h-80">
                <canvas id="asociados-mes-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Las barras son los asociados que pagaron la membresía por primera vez cada mes (la dorada es el mes pico y la punteada, el promedio). La línea verde son los ingresos del mes por membresías, en el eje derecho: incluye renovaciones, por eso puede subir sin que haya asociados nuevos.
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
                    Los cinco meses con más asociados nuevos del rango.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 lg:col-span-2 dark:border-neutral-700">
                <flux:heading size="lg">Renovaciones de los próximos 12 meses</flux:heading>
                <div wire:ignore class="mt-4 h-56">
                    <canvas id="asociados-vencimientos-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cuántas membresías vencen cada mes, según la fecha del último pago y la duración del plan. Sirve para planear con tiempo la gestión de renovaciones.
                </flux:text>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Día de la semana</flux:heading>
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="asociados-dia-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Qué días se hace el primer pago de la membresía.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Hora del día</flux:heading>
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="asociados-hora-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    A qué hora (de Colombia) se hace el primer pago.
                </flux:text>
            </div>
        </div>

        {{-- Quiénes --}}
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Estado de la membresía</flux:heading>
                <div wire:ignore class="mt-4 h-56">
                    <canvas id="asociados-estado-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Estado actual de la suscripción de cada asociado del rango. "Pago de renovación fallido" son asociados que pagaron antes pero cuyo último cobro no pasó: conviene contactarlos.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Tipo de asociado</flux:heading>
                <div wire:ignore class="mt-4 h-56">
                    <canvas id="asociados-persona-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Personas naturales frente a empresas (personas jurídicas), según el registro en el Portal de Pagos.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Medio de pago</flux:heading>
                <div wire:ignore class="mt-4 h-56">
                    <canvas id="asociados-medio-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Con qué medio hicieron su primer pago.
                </flux:text>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Sector económico</flux:heading>
            <div wire:ignore class="mt-4 h-72">
                <canvas id="asociados-sector-chart"></canvas>
            </div>
            <flux:text class="mt-2 text-xs text-zinc-500">
                Sector que cada asociado declaró en el Portal de Pagos (los 10 con más asociados).
            </flux:text>
        </div>

        {{-- Dónde --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Por país</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="asociados-pais-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    País registrado por el asociado en el Portal de Pagos.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Por ciudad</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="asociados-ciudad-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Las 15 ciudades con más asociados; se unen variantes de escritura como "BOGOTA" y "Bogotá D.C.".
                </flux:text>
            </div>
        </div>

        {{-- Pagos --}}
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="rounded-xl border border-neutral-200 p-4 lg:col-span-2 dark:border-neutral-700">
                <flux:heading size="lg">Por qué se rechazan los pagos</flux:heading>
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="asociados-motivos-chart"></canvas>
                </div>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Motivos que devolvió la pasarela en los intentos de pago rechazados del rango. Los abandonos en PSE (la persona no terminó el pago en su banco) se pueden recuperar con un recordatorio; los rechazos por control de riesgo suelen requerir otro medio de pago.
                </flux:text>
            </div>
            <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg">Cupones más usados</flux:heading>
                <table class="mt-3 w-full text-sm">
                    <tbody>
                        @forelse ($a['cupones'] as $c)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="cupon-{{ $c['cupon'] }}">
                                <td class="py-2 font-mono text-xs">{{ $c['cupon'] }}</td>
                                <td class="py-2 text-right font-medium">{{ $num($c['usos']) }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-2 text-zinc-500">Sin cupones en el rango.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <flux:text class="mt-2 text-xs text-zinc-500">
                    Cupones aplicados en pagos aprobados de la membresía en el rango.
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
                                <th class="px-4 py-2 text-right">Asociados nuevos</th>
                                <th class="px-4 py-2 text-right">Vs. mes anterior</th>
                                <th class="px-4 py-2 text-right">Ingresos</th>
                                <th class="px-4 py-2 text-right">Intentos de pago</th>
                                <th class="px-4 py-2 text-right">Aprobados</th>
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
                                    <td class="px-4 py-2 text-right">{{ $cop($m['ingresos']) }}</td>
                                    <td class="px-4 py-2 text-right">{{ $num($m['intentos']) }}</td>
                                    <td class="px-4 py-2 text-right">{{ $num($m['aprobados']) }} <span class="text-xs text-zinc-500">({{ $pct($m['aprobacion']) }})</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <flux:text class="text-xs text-zinc-500">
                    Mes a mes, del más reciente al más antiguo. "Intentos de pago" cuenta cada transacción de la membresía, aprobada o rechazada; una misma persona puede intentar varias veces antes de que el pago pase.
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
        r.tendencia(graficos, 'asociados-mes-chart', g.mes ?? [], {
            etiqueta: 'Asociados nuevos',
            linea: { clave: 'ingresos', etiqueta: 'Ingresos', formato: window.chartLabels.moneda },
        });
        r.barras(graficos, 'asociados-vencimientos-chart', g.vencimientos ?? [], { etiqueta: 'Renovaciones', color: r.colores.DORADO });
        r.barras(graficos, 'asociados-dia-chart', g.dia ?? [], { etiqueta: 'Asociados' });
        r.barras(graficos, 'asociados-hora-chart', g.hora ?? [], { etiqueta: 'Asociados' });
        r.barras(graficos, 'asociados-estado-chart', g.estado ?? [], { etiqueta: 'Asociados', horizontal: true });
        r.barras(graficos, 'asociados-persona-chart', g.persona ?? [], { etiqueta: 'Asociados', horizontal: true });
        r.barras(graficos, 'asociados-medio-chart', g.medio ?? [], { etiqueta: 'Asociados', horizontal: true });
        r.barras(graficos, 'asociados-sector-chart', g.sector ?? [], { etiqueta: 'Asociados', color: r.colores.DORADO, horizontal: true });
        r.barras(graficos, 'asociados-pais-chart', g.pais ?? [], { etiqueta: 'Asociados', color: r.colores.DORADO, horizontal: true });
        r.barras(graficos, 'asociados-ciudad-chart', g.ciudad ?? [], { etiqueta: 'Asociados', color: r.colores.DORADO, horizontal: true });
        r.barras(graficos, 'asociados-motivos-chart', g.motivos ?? [], { etiqueta: 'Intentos rechazados', horizontal: true });
    };

    render(@js($a['graficos']));
    $wire.on('asociados-chart-update', ({ graficos: g }) => setTimeout(() => render(g)));
</script>
@endscript
