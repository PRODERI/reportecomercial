<?php

namespace App\Console\Commands;

use App\Models\SourceRefresh;
use App\Support\DataSourceRegistry;
use Illuminate\Console\Command;

/**
 * `php artisan sources:refresh` — despacha un RefreshDataSourceJob por cada
 * fuente activa en config/sources.php. La usa tanto el scheduler diario
 * (routes/console.php) como el botón manual del dashboard
 * (App\Livewire\Dashboard\RefreshButton), garantizando que ambos caminos
 * disparen exactamente el mismo flujo de refresco.
 *
 * `--from`/`--to` permiten forzar un rango puntual (ej. backfill); por
 * defecto usa DataSourceRegistry::defaultDateRange().
 */
class RefreshAllSources extends Command
{
    protected $signature = 'sources:refresh {--from=} {--to=}';

    protected $description = 'Despacha un RefreshDataSourceJob por cada fuente de datos activa (config/sources.php).';

    public function handle(DataSourceRegistry $registry): int
    {
        [$defaultFrom, $defaultTo] = DataSourceRegistry::defaultDateRange();
        $from = $this->option('from') ?? $defaultFrom;
        $to = $this->option('to') ?? $defaultTo;

        $sources = $registry->getRefreshableSources();

        if ($sources->isEmpty()) {
            $this->warn('No hay fuentes de datos activas en config/sources.php.');

            return self::SUCCESS;
        }

        foreach ($sources as $source) {
            SourceRefresh::despachar($source->sourceName(), $from, $to, 'programado');
            $this->info("Despachado refresh para: {$source->sourceName()}");
        }

        return self::SUCCESS;
    }
}
