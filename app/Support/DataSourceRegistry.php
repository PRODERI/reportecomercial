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

    public function getSource(string $name): ?DataSourceInterface
    {
        $config = config("sources.{$name}");

        if (! $config || ! ($config['enabled'] ?? false)) {
            return null;
        }

        return app()->make($config['service']);
    }
}
