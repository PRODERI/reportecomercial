<?php

namespace App\Support;

use App\Contracts\DataSourceInterface;
use Illuminate\Support\Collection;

class DataSourceRegistry
{
    /**
     * Resuelve las fuentes activas desde config/sources.php.
     * Cada fuente se resuelve de forma independiente vía el Service
     * Container: agregar o quitar una fuente aquí no requiere tocar
     * ninguna otra clase del núcleo.
     *
     * @return Collection<int, DataSourceInterface>
     */
    public function getActiveSources(): Collection
    {
        return collect(config('sources'))
            ->filter(fn (array $config) => $config['enabled'] ?? false)
            ->map(fn (array $config) => app()->make($config['service']))
            ->values();
    }

    /**
     * Fuentes activas que realmente conviene refrescar: se omiten las que
     * declaran `skip_if_unconfigured` (las de Proderi) mientras no tengan
     * credenciales, para no llenar el panel de errores por una fuente que
     * todavía no se ha configurado. En cuanto se guardan sus credenciales
     * pasan a refrescarse solas.
     *
     * @return Collection<int, DataSourceInterface>
     */
    public function getRefreshableSources(): Collection
    {
        return $this->getActiveSources()
            ->reject(fn (DataSourceInterface $source) => $this->isUnconfigured($source))
            ->values();
    }

    /** true si la fuente pide omitirse sin credenciales y aún no las tiene. */
    public function isUnconfigured(DataSourceInterface $source): bool
    {
        return (bool) config("sources.{$source->sourceName()}.skip_if_unconfigured", false)
            && ! $source->validateConfig();
    }

    public function getSource(string $name): ?DataSourceInterface
    {
        $config = config("sources.{$name}");

        if (! $config || ! ($config['enabled'] ?? false)) {
            return null;
        }

        return app()->make($config['service']);
    }

    /**
     * Rango de fechas por defecto para un refresh: suficientemente amplio
     * para que las vistas (ej. Rendimiento Comercial "Todo el período")
     * filtren client-side sobre el payload ya cacheado en DataSnapshot,
     * sin depender de que cada refresh coincida con el filtro del usuario.
     *
     * @return array{0: string, 1: string} [from, to] en formato YYYY-MM-DD
     */
    public static function defaultDateRange(): array
    {
        return [now()->subYears(3)->toDateString(), now()->toDateString()];
    }
}
