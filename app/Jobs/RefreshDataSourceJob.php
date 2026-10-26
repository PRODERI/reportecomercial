<?php

namespace App\Jobs;

use App\Models\DataSnapshot;
use App\Support\DataSourceRegistry;
use App\Support\SecretMasker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refresca una única fuente de datos y persiste el resultado como una fila
 * nueva en `data_snapshots` (histórico, no upsert — ver CLAUDE.md 2.1).
 *
 * Recibe el nombre de la fuente (string) en vez de la instancia del
 * `DataSourceInterface` porque los jobs en cola deben ser serializables;
 * la instancia real se resuelve en `handle()` vía el registry, ya con el
 * contenedor de servicios disponible en el worker.
 */
class RefreshDataSourceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * El CRM pagina ~200 leads por request y el embudo completo son varias
     * decenas de páginas; el default de 60s del worker no alcanza. Debe ser
     * menor que `retry_after` de la conexión `database` (config/queue.php).
     */
    public int $timeout = 600;

    public function __construct(
        public string $source,
        public string $startDate,
        public string $endDate,
    ) {}

    /**
     * Cada fuente se refresca de forma completamente aislada: si extract()
     * falla o el propio manejo del job lanza una excepción inesperada, se
     * persiste como snapshot con status "error" en vez de dejar que el fallo
     * escale y afecte el procesamiento de las otras fuentes en cola.
     */
    public function handle(DataSourceRegistry $registry): void
    {
        $dataSource = $registry->getSource($this->source);

        if ($dataSource === null) {
            Log::channel('sources')->warning("RefreshDataSourceJob: fuente '{$this->source}' no está activa o no existe en config/sources.php.");

            return;
        }

        try {
            $result = $dataSource->extract($this->startDate, $this->endDate);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());

            Log::channel('sources')->error("RefreshDataSourceJob: extract() de '{$this->source}' lanzó una excepción no controlada.", [
                'message' => $message,
            ]);

            $result = [
                'source' => $this->source,
                'extracted_at' => now()->toIso8601String(),
                'status' => 'error',
                'error_message' => $message,
                'data' => [],
            ];
        }

        DataSnapshot::create([
            'source' => $result['source'],
            'extracted_at' => $result['extracted_at'],
            'status' => $result['status'],
            'error_message' => $result['error_message'],
            'payload' => $result['data'],
        ]);
    }
}
