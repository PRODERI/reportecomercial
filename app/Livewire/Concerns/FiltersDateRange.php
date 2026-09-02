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
        $this->desde = (string) $earliest;
        $this->hasta = (string) $latest;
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

        return Carbon::parse($this->desde)->diffInDays(Carbon::parse($this->hasta)) + 1;
    }
}
