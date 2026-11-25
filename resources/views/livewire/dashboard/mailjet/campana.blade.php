@php
    $num = fn ($v, $d = 0) => number_format($v, $d, ',', '.');
    $pct = fn ($v) => number_format($v, 1, ',', '.').'%';
    $prom = $this->promedio;

    // Comparación con el promedio de todas las campañas: verde si es mejor (en rebote y bajas, mejor es más bajo).
    $vsPromedio = function (string $kpi, bool $menosEsMejor = false) use ($c, $prom, $pct) {
        $dif = round($c[$kpi] - $prom[$kpi], 1);
        $bueno = $menosEsMejor ? $dif < 0 : $dif > 0;
        $color = $dif == 0 ? 'text-zinc-400' : ($bueno ? 'text-emerald-600' : 'text-red-600');

        return '<span class="'.$color.'">'.($dif > 0 ? '+' : '').number_format($dif, 1, ',', '.').' pts</span> vs. promedio '.$pct($prom[$kpi]);
    };

    $embudo = [
        ['Enviados', $c['procesados'], 100, 'Correos que Mailjet procesó.'],
        ['Entregados', $c['entregados'], $c['tasa_entrega'], 'Llegaron al servidor del destinatario.'],
        ['Abrieron', $c['abiertos'], $c['procesados'] > 0 ? $c['abiertos'] / $c['procesados'] * 100 : 0, 'Personas que abrieron el correo al menos una vez.'],
        ['Hicieron clic', $c['clics'], $c['procesados'] > 0 ? $c['clics'] / $c['procesados'] * 100 : 0, 'Personas que hicieron clic en algún enlace.'],
    ];
    $problemas = [
        ['Rebotes duros', $c['rebotes_duros'], 'Direcciones inexistentes o bloqueadas: conviene sacarlas de la lista.'],
        ['Rebotes suaves', $c['rebotes_suaves'], 'Buzón lleno o servidor caído temporalmente.'],
        ['Bloqueados', $c['bloqueados'], 'Mailjet no los envió (direcciones con rebotes o quejas previas).'],
        ['Quejas de spam', $c['spam'], 'Personas que lo marcaron como correo no deseado.'],
        ['Bajas', $c['bajas'], 'Personas que se dieron de baja desde este correo.'],
    ];
    $hayHora = ! empty($detalle['por_hora'] ?? []);
    $hayDia = ! empty($detalle['por_dia'] ?? []);
@endphp

<div class="flex flex-col gap-6">
    <div>
        <a href="{{ route('mailjet.campanas') }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-800 dark:hover:text-white">← Volver a Campañas</a>
        <flux:heading size="xl" class="mt-2">{{ $c['titulo'] }}</flux:heading>
        <flux:text class="mt-1">{{ $c['asunto'] }}</flux:text>
        <flux:text class="mt-1 text-sm text-zinc-500">
            Enviada el {{ $c['fecha_envio'] }} (hora de Bogotá)
            @if ($c['lista']) · Lista: {{ $c['lista'] }} @endif
            @if ($detalle['remitente'] ?? null) · Remitente: {{ $detalle['remitente'] }} @endif
        </flux:text>
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($detalle['web_url'] ?? null)
                <flux:button size="sm" icon="arrow-top-right-on-square" href="{{ $detalle['web_url'] }}" target="_blank" rel="noopener noreferrer">Ver el correo en el navegador</flux:button>
            @endif
            <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="recargar">Volver a consultar Mailjet</flux:button>
        </div>
    </div>

    @if ($detalle === null)
        <flux:callout icon="exclamation-triangle" color="amber" heading="No se pudo consultar el detalle en Mailjet">
            Se muestran los totales de la última actualización. La evolución en el tiempo, los enlaces y la vista previa no están disponibles ahora; prueba "Volver a consultar Mailjet" en un momento.
        </flux:callout>
    @elseif (! empty($detalle['avisos']))
        <flux:callout icon="exclamation-triangle" color="amber" heading="Parte del detalle no se pudo cargar">
            <ul class="list-disc pl-5">
                @foreach ($detalle['avisos'] as $aviso)
                    <li>{{ $aviso }}</li>
                @endforeach
            </ul>
        </flux:callout>
    @endif

    {{-- Embudo --}}
    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <flux:heading size="lg">Embudo de la campaña</flux:heading>
        <div class="mt-4 flex flex-col gap-3">
            @foreach ($embudo as [$etiqueta, $valor, $ancho, $ayuda])
                <div class="grid grid-cols-[8rem_1fr_6rem] items-center gap-3 text-sm" wire:key="embudo-{{ $loop->index }}">
                    <span class="font-medium">{{ $etiqueta }}</span>
                    <div class="h-6 overflow-hidden rounded bg-neutral-100 dark:bg-neutral-800" title="{{ $ayuda }}">
                        <div class="h-full rounded bg-teal-600/80" style="width: {{ max(0.5, min(100, $ancho)) }}%"></div>
                    </div>
                    <span class="text-right tabular-nums">{{ $num($valor) }}</span>
                </div>
            @endforeach
        </div>
        <flux:text class="mt-3 text-xs text-zinc-500">
            Cuántas personas quedaron en cada paso, desde el envío hasta el clic. El ancho de cada barra es relativo a los correos enviados: el salto más grande entre dos barras es el paso donde más se pierde la audiencia.
        </flux:text>
    </div>

    {{-- Tasas vs. promedio --}}
    <div class="flex flex-col gap-2">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ([['Tasa de entrega', 'tasa_entrega', false], ['Tasa de apertura', 'tasa_apertura', false], ['Clics / aperturas', 'ctor', false], ['Tasa de rebote', 'tasa_rebote', true], ['Bajas', 'tasa_bajas', true]] as [$etiqueta, $kpi, $menos])
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="tasa-{{ $kpi }}">
                    <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                    <flux:heading size="lg" class="{{ $kpi === 'tasa_apertura' ? 'text-teal-700 dark:text-teal-400' : '' }}">{{ $pct($c[$kpi]) }}</flux:heading>
                    <div class="text-xs text-zinc-500">{!! $vsPromedio($kpi, $menos) !!}</div>
                </div>
            @endforeach
        </div>
        <flux:text class="text-xs text-zinc-500">
            Cada tasa de esta campaña frente al promedio de todas tus campañas (calculado sobre el total de correos). En verde, mejor que lo habitual; en rojo, peor. En rebote y bajas, mejor es más bajo.
        </flux:text>
    </div>

    {{-- Problemas de entrega --}}
    <div class="flex flex-col gap-2">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ($problemas as [$etiqueta, $valor, $ayuda])
                <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700" wire:key="problema-{{ $loop->index }}">
                    <flux:text class="text-sm text-zinc-500">{{ $etiqueta }}</flux:text>
                    <flux:heading size="lg">{{ $num($valor) }}</flux:heading>
                    <flux:text class="text-xs text-zinc-500">{{ $ayuda }}</flux:text>
                </div>
            @endforeach
        </div>
        <flux:text class="text-xs text-zinc-500">
            Lo que no llegó o generó rechazo. Muchos rebotes duros o bloqueados indican una lista desactualizada; las quejas de spam y las bajas, que el contenido o la frecuencia no encajan con esa audiencia.
        </flux:text>
    </div>

    @if ($detalle !== null)
        {{-- Evolución por hora --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Respuesta en las primeras 72 horas</flux:heading>
            @if ($hayHora)
                @if ($this->horasHastaRespuesta)
                    <flux:text class="mt-1 text-sm">
                        El 80% de las aperturas de los primeros 3 días llegó en las primeras <strong>{{ $this->horasHastaRespuesta }} {{ $this->horasHastaRespuesta === 1 ? 'hora' : 'horas' }}</strong>.
                    </flux:text>
                @endif
                <div wire:ignore class="mt-4 h-72">
                    <canvas id="mailjet-hora-chart"></canvas>
                </div>
            @else
                <flux:text class="mt-2 text-sm text-zinc-500">Mailjet no tiene la evolución por hora de esta campaña (no la conserva para campañas antiguas).</flux:text>
            @endif
            <flux:text class="mt-2 text-xs text-zinc-500">
                Personas que abrieron o hicieron clic por primera vez en cada hora después del envío (hora de Bogotá). Muestra cuánto tarda la audiencia en reaccionar: si casi todo llega en las primeras horas, un recordatorio tiene sentido al día siguiente, no antes.
            </flux:text>
        </div>

        {{-- Evolución por día --}}
        <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
            <flux:heading size="lg">Primeros 30 días</flux:heading>
            @if ($hayDia)
                <div wire:ignore class="mt-4 h-64">
                    <canvas id="mailjet-dia-chart"></canvas>
                </div>
            @else
                <flux:text class="mt-2 text-sm text-zinc-500">Mailjet no tiene la evolución diaria de esta campaña (no la conserva para campañas antiguas).</flux:text>
            @endif
            <flux:text class="mt-2 text-xs text-zinc-500">
                Aperturas y clics nuevos por día. Un correo que sigue sumando aperturas días después suele tener un asunto que se recuerda o un contenido que se reenvía.
            </flux:text>
        </div>

        {{-- Enlaces --}}
        <div class="flex flex-col gap-2">
            <flux:heading size="lg">Clics por enlace</flux:heading>
            <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
                <table class="w-full text-sm">
                    <thead class="bg-neutral-50 text-left text-xs text-zinc-500 dark:bg-neutral-800">
                        <tr>
                            <th class="px-4 py-2">Enlace</th>
                            <th class="px-4 py-2 text-right">Posición en el correo</th>
                            <th class="px-4 py-2 text-right">Personas que hicieron clic</th>
                            <th class="px-4 py-2 text-right">Clics totales</th>
                            <th class="px-4 py-2 text-right">% de los clics</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $totalClics = max(1, collect($detalle['enlaces'] ?? [])->sum('clics_unicos')); @endphp
                        @forelse ($enlacesPagina as $e)
                            <tr class="border-t border-neutral-100 dark:border-neutral-800" wire:key="enlace-{{ $loop->index }}-{{ $e['posicion'] }}">
                                <td class="max-w-xl truncate px-4 py-2" title="{{ $e['url'] }}">{{ $e['url'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $e['posicion'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($e['clics_unicos']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($e['clics_totales']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $pct($e['clics_unicos'] / $totalClics * 100) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-zinc-500">Esta campaña no registra clics en enlaces.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-paginador :paginador="$enlacesPagina" />
            <flux:text class="text-xs text-zinc-500">
                Todos los enlaces del correo con sus clics. "Posición" es el orden en que aparece el enlace en el correo (1 = el primero): si los de abajo casi no reciben clics, lo importante debería ir más arriba.
            </flux:text>
        </div>

        {{-- Vista previa --}}
        <div class="flex flex-col gap-2">
            <flux:heading size="lg">Vista previa del correo</flux:heading>
            @if ($detalle['html'] ?? null)
                <iframe sandbox title="Vista previa del correo" srcdoc="{{ $detalle['html'] }}" class="h-[48rem] w-full rounded-xl border border-neutral-200 bg-white dark:border-neutral-700"></iframe>
            @else
                <flux:text class="text-sm text-zinc-500">Mailjet no devolvió el contenido de esta campaña.</flux:text>
            @endif
            <flux:text class="text-xs text-zinc-500">
                El correo tal como se diseñó en Mailjet. Las variables de personalización (nombre, enlace de baja) aparecen sin reemplazar.
            </flux:text>
        </div>
    @endif
</div>

@script
<script>
    let chartHora = null;
    let chartDia = null;

    const etiquetaHora = (m) => m.slice(5).replace('-', '/');

    const render = (porHora, porDia) => {
        const lienzoHora = document.getElementById('mailjet-hora-chart');
        if (chartHora) chartHora.destroy();
        if (lienzoHora) {
            chartHora = new window.Chart(lienzoHora, {
                type: 'line',
                data: {
                    labels: porHora.map(h => etiquetaHora(h.momento)),
                    datasets: [
                        { label: 'Abrieron', data: porHora.map(h => h.abiertos), borderColor: '#0f766e', backgroundColor: 'rgba(15,118,110,0.15)', fill: true, tension: 0.3, pointRadius: 0 },
                        { label: 'Hicieron clic', data: porHora.map(h => h.clics), borderColor: '#d4a017', backgroundColor: '#d4a017', tension: 0.3, pointRadius: 0 },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false } },
            });
        }

        const lienzoDia = document.getElementById('mailjet-dia-chart');
        if (chartDia) chartDia.destroy();
        if (lienzoDia) {
            chartDia = new window.Chart(lienzoDia, {
                type: 'bar',
                data: {
                    labels: porDia.map(d => d.momento.slice(0, 10)),
                    datasets: [
                        { label: 'Abrieron', data: porDia.map(d => d.abiertos), backgroundColor: 'rgba(15,118,110,0.6)' },
                        { label: 'Hicieron clic', data: porDia.map(d => d.clics), backgroundColor: '#d4a017' },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false },
            });
        }
    };

    render(@js($detalle['por_hora'] ?? []), @js($detalle['por_dia'] ?? []));
    $wire.on('mailjet-detalle-update', ({ porHora, porDia }) => render(porHora, porDia));
</script>
@endscript
