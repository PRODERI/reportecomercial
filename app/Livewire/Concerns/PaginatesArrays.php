<?php

namespace App\Livewire\Concerns;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\WithPagination;

/**
 * Paginación de tablas cuyos datos ya están calculados en memoria (arrays),
 * no en una consulta Eloquent. Cada tabla usa su propio nombre de paginador
 * para que cambiar de página en una no mueva las demás.
 *
 * La cantidad de filas por página es una sola para toda la pantalla
 * (`$porPagina`, 15 por defecto) y se cambia desde el selector de la cabecera.
 */
trait PaginatesArrays
{
    use WithPagination;

    public const FILAS_POR_PAGINA = [15, 25, 50, 100];

    public int $porPagina = 15;

    /** Nombres de las tablas paginadas ya pintadas, para poder reiniciarlas todas. */
    private array $tablasPaginadas = [];

    public function updatedPorPagina(): void
    {
        if (! in_array($this->porPagina, self::FILAS_POR_PAGINA, true)) {
            $this->porPagina = 15;
        }

        $this->reiniciarPaginas();
    }

    /** Vuelve todas las tablas a la página 1 (al cambiar filtros o pestaña). */
    protected function reiniciarPaginas(): void
    {
        foreach (array_keys($this->paginators) as $nombre) {
            $this->resetPage($nombre);
        }
    }

    /**
     * @param  array<int, mixed>  $filas
     */
    public function paginar(array $filas, string $nombre): LengthAwarePaginator
    {
        $porPagina = in_array($this->porPagina, self::FILAS_POR_PAGINA, true) ? $this->porPagina : 15;
        $total = count($filas);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, Paginator::resolveCurrentPage($nombre)), $ultima);

        return new LengthAwarePaginator(
            array_slice(array_values($filas), ($pagina - 1) * $porPagina, $porPagina),
            $total,
            $porPagina,
            $pagina,
            ['pageName' => $nombre],
        );
    }
}
