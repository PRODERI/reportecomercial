<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Filtro "Ver: Todo el período / Desde / Hasta" reutilizado por las vistas
 * cuyo payload cacheado en DataSnapshot trae granularidad diaria (Ventas —
 * Rendimiento Comercial, Facebook — Página orgánico). El filtrado ocurre
 * en PHP sobre el payload ya extraído (no dispara una nueva llamada a la
 * API externa) — coherente con la decisión de Fase 3 de cachear un rango
 * amplio en cada refresh y dejar que la UI filtre client-side.
 */
trait FiltersDateRange
{
    public string $desde = '';

    public string $hasta = '';

    /**
     * Preset seleccionado en el "Ver:" (select del header de cada vista
     * filtrada). 'todo' es especial: su rango depende de los datos
     * disponibles, así que cada componente lo resuelve con su propio
     * `verTodoElPeriodoXxx()` (que ya conoce el min/max de su dataset) en
     * vez de una fórmula de calendario fija como los demás presets.
     */
    public string $preset = 'todo';

    /**
     * Inicializa desde/hasta al rango completo disponible en los datos,
     * para que "Todo el período" sea el estado por defecto al entrar.
     */
    protected function initDateRange(?string $earliest, ?string $latest): void
    {
        $this->desde = $this->desde !== '' ? $this->desde : (string) $earliest;
        $this->hasta = $this->hasta !== '' ? $this->hasta : (string) $latest;
    }

    public function verTodoElPeriodo(?string $earliest, ?string $latest): void
    {
        $this->preset = 'todo';
        $this->desde = (string) $earliest;
        $this->hasta = (string) $latest;
    }

    /**
     * Aplica un preset de calendario fijo (mes actual/anterior, últimos N
     * días), calculado siempre respecto a hoy — a diferencia de 'todo',
     * estos no dependen del dataset de la vista.
     */
    public function aplicarPresetCalendario(string $preset): void
    {
        $this->preset = $preset;
        $hoy = Carbon::today();

        [$this->desde, $this->hasta] = match ($preset) {
            'mes_actual' => [$hoy->copy()->startOfMonth()->toDateString(), $hoy->copy()->endOfMonth()->toDateString()],
            'mes_anterior' => [
                $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $hoy->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'ultimos_7' => [$hoy->copy()->subDays(6)->toDateString(), $hoy->toDateString()],
            'ultimos_30' => [$hoy->copy()->subDays(29)->toDateString(), $hoy->toDateString()],
            default => [$this->desde, $this->hasta],
        };
    }

    /**
     * Filtra una colección de arrays por un campo de fecha (formato
     * YYYY-MM-DD o cualquier prefijo parseable a esos primeros 10
     * caracteres), dejando solo los elementos dentro de [desde, hasta].
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterByDate(Collection $items, string $dateField): Collection
    {
        return $items->filter(function (array $item) use ($dateField) {
            $date = substr((string) ($item[$dateField] ?? ''), 0, 10);

            if ($date === '') {
                return false;
            }

            return (! $this->desde || $date >= $this->desde) && (! $this->hasta || $date <= $this->hasta);
        })->values();
    }

    protected function diasEnRango(): int
    {
        if ($this->desde === '' || $this->hasta === '') {
            return 0;
        }

        return (int) Carbon::parse($this->desde)->diffInDays(Carbon::parse($this->hasta)) + 1;
    }
}
