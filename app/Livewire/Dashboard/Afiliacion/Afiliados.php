<?php

namespace App\Livewire\Dashboard\Afiliacion;

use App\Livewire\Concerns\AgregaReportes;
use App\Livewire\Concerns\FiltersDateRange;
use App\Models\Afiliacion;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Acoficum — Afiliados: cómo, cuándo y dónde llegan las personas que llenan el
 * formulario de afiliación de acoficum.org (webhook de Gravity Forms + histórico).
 *
 * Reporte independiente del de Asociados. Solo agregados: la vista nunca
 * recibe nombres, cédulas ni correos. Cada fila de `afiliaciones` ya es una
 * persona (ver App\Support\RegistroAfiliacion) y "llega" en su primer envío.
 */
#[Layout('layouts.app')]
class Afiliados extends Component
{
    use AgregaReportes;
    use FiltersDateRange;

    /** Palabras clave => perfil, en orden de prioridad (el primero que coincide gana). */
    private const PERFILES = [
        'Oficial de cumplimiento' => ['oficial', 'cumplimiento', 'compliance'],
        'Gerencia y dirección' => ['gerente', 'director', 'presidente', 'ceo', 'representante legal', 'socio', 'propietario', 'gerencia', 'fundador'],
        'Riesgos y SARLAFT' => ['riesgo', 'sarlaft', 'sagrilaft', 'laft', 'antilavado'],
        'Auditoría y revisoría' => ['audit', 'revisor', 'control interno'],
        'Contable y financiero' => ['contad', 'contable', 'financ', 'tesor'],
        'Jurídico' => ['abogad', 'juridic', 'legal'],
        'Asesoría y consultoría' => ['asesor', 'consult'],
        'Coordinación y jefatura' => ['coordinador', 'jefe', 'lider', 'supervisor'],
        'Analista y profesional' => ['analista', 'profesional', 'especialista', 'ingenier'],
        'Asistente y auxiliar' => ['asistente', 'auxiliar', 'practicante', 'aprendiz'],
        'Estudiante' => ['estudiante'],
    ];

    private ?Collection $itemsCache = null;

    public function mount(): void
    {
        $this->initDateRange(...$this->rangoDisponible());
    }

    public function updatedPreset(): void
    {
        $this->preset === 'todo'
            ? $this->verTodoElPeriodo(...$this->rangoDisponible())
            : $this->aplicarPresetCalendario($this->preset);

        $this->actualizarGraficos();
    }

    public function updatedDesde(): void
    {
        $this->preset = 'personalizado';
        $this->actualizarGraficos();
    }

    public function updatedHasta(): void
    {
        $this->preset = 'personalizado';
        $this->actualizarGraficos();
    }

    private function actualizarGraficos(): void
    {
        unset($this->analisis);
        $this->dispatch('afiliados-chart-update', graficos: $this->analisis['graficos']);
    }

    private function rangoDisponible(): array
    {
        $fechas = $this->items()->pluck('fecha')->filter();

        return [$fechas->min()?->toDateString(), $fechas->max()?->toDateString()];
    }

    /** Una entrada por persona, sin datos personales. */
    private function items(): Collection
    {
        return $this->itemsCache ??= Afiliacion::query()
            ->get(['enviado_at', 'envios', 'pais', 'ciudad', 'cargo', 'empresa'])
            ->map(fn (Afiliacion $a) => [
                'fecha' => $this->enColombia($a->enviado_at),
                'envios' => $a->envios,
                'pais' => $a->pais,
                'ciudad' => $a->ciudad,
                'cargo' => $a->cargo,
                'empresa' => $a->empresa,
            ]);
    }

    #[Computed]
    public function analisis(): array
    {
        $personas = $this->enRango($this->items());
        $total = $personas->count();
        $porMes = $this->porMes($personas);
        $acumulado = $this->items()->whereNotNull('fecha')->filter(fn ($i) => $porMes !== [] && $i['fecha']->format('Y-m') < $porMes[0]['mes'])->count();

        foreach ($porMes as &$m) {
            $acumulado += $m['valor'];
            $m['acumulado'] = $acumulado;
        }
        unset($m);

        $colombia = $personas->filter(fn (array $p) => $this->clave($p['pais']) === 'colombia')->count();
        $repiten = $personas->where('envios', '>', 1)->count();
        [$independientes, $conEmpresa] = $personas->partition(fn (array $p) => $this->esIndependiente($p['empresa']));

        return [
            'kpis' => [
                'personas' => $total,
                'envios' => (int) $personas->sum('envios'),
                'promedio_mensual' => $porMes !== [] ? $personas->whereNotNull('fecha')->count() / count($porMes) : null,
                'pico' => collect($porMes)->sortByDesc('valor')->first(),
                'internacional' => $total ? ($total - $colombia) / $total * 100 : 0,
                'paises' => $personas->pluck('pais')->filter()->map(fn ($v) => $this->clave($v))->unique()->count(),
                'ciudades' => $personas->pluck('ciudad')->filter()->map(fn ($v) => $this->claveCiudad($v))->unique()->count(),
                'independientes' => $independientes->count(),
                'tasa_independientes' => $total ? $independientes->count() / $total * 100 : 0,
                'repiten' => $repiten,
                'tasa_repiten' => $total ? $repiten / $total * 100 : 0,
            ],
            'sin_fecha_total' => $this->items()->whereNull('fecha')->count(),
            'con_fecha' => $personas->whereNotNull('fecha')->count(),
            'meses_pico' => collect($porMes)->sortByDesc('valor')->take(5)->values()->all(),
            'tabla_mensual' => array_reverse($porMes),
            'graficos' => [
                'mes' => $porMes,
                'anio' => $this->porAnio($personas),
                'dia' => $this->porDiaSemana($personas),
                'hora' => $this->porHora($personas),
                'pais' => $this->ranking($personas, 'pais', top: 10),
                'ciudad' => $this->ranking($personas, 'ciudad', fn ($v) => $this->claveCiudad($v), 15),
                'perfil' => $this->porPerfil($personas),
                'empresa' => $this->ranking($conEmpresa, 'empresa', fn ($v) => $this->claveEmpresa($v), 10, incluirSinDato: false),
            ],
        ];
    }

    private function porPerfil(Collection $personas): array
    {
        return $personas
            ->groupBy(function (array $p) {
                $cargo = $this->clave($p['cargo']);

                if ($cargo === '') {
                    return 'Sin dato';
                }

                foreach (self::PERFILES as $perfil => $palabras) {
                    if (Str::contains($cargo, $palabras)) {
                        return $perfil;
                    }
                }

                return 'Otros cargos';
            })
            ->map(fn (Collection $g, string $perfil) => ['etiqueta' => $perfil, 'valor' => $g->count()])
            ->sortByDesc('valor')
            ->values()
            ->all();
    }

    /** "Independiente", "Personal", "N/A"…: no es una empresa, es quien se afilia por su cuenta. */
    private function esIndependiente(?string $empresa): bool
    {
        $e = $this->clave($empresa);

        return $e === '' || Str::contains($e, ['independiente', 'freelance'])
            || in_array($e, ['personal', 'particular', 'ninguna', 'ninguno', 'n a', 'na', 'no aplica', 'no', 'x', 'desempleado', 'desempleada', 'pensionado', 'pensionada'], true);
    }

    private function claveEmpresa(?string $valor): string
    {
        return Str::squish((string) preg_replace('/\b(s ?a ?s|s ?a|ltda|e ?s ?p|s ?en ?c|y cia)\b/', '', $this->clave($valor)));
    }

    public function render(): View
    {
        return view('livewire.dashboard.afiliacion.afiliados')->title('Afiliados');
    }
}
