<?php

namespace App\Console\Commands;

use App\Services\DataSources\PagosAcoficumService;
use Illuminate\Console\Command;

/**
 * `php artisan pagos:sync [--full]` — sincroniza el Portal de Pagos Acoficum
 * en el momento y muestra el resultado por recurso. `--full` ignora el corte
 * y recarga todo (además elimina lo que ya no exista en el portal).
 */
class PagosSync extends Command
{
    protected $signature = 'pagos:sync {--full : Recarga completa en vez de incremental}';

    protected $description = 'Sincroniza ventas, productos y clientes del Portal de Pagos Acoficum.';

    public function handle(PagosAcoficumService $service): int
    {
        $result = $service->extract(now()->subDay()->toDateString(), now()->toDateString(), (bool) $this->option('full'));

        foreach ($result['data'] as $recurso => $info) {
            $this->line($info === null
                ? "{$recurso}: FALLÓ"
                : "{$recurso}: {$info['filas']} filas ".($info['completa'] ? '(carga completa)' : '(incremental)'));
        }

        if ($result['error_message']) {
            $this->error($result['error_message']);
        }

        return $result['status'] === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
