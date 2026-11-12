<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Portal de Pagos Acoficum (fuente `pagos_acoficum`): API de analítica de
 * solo lectura `GET {base_url}/api/v1/analytics/*`, autenticada con token
 * Bearer (Sanctum, ability `analytics:read`) y siempre con `Accept: application/json`.
 *
 * A diferencia de las otras fuentes, no guarda el histórico en el snapshot:
 * sincroniza de forma incremental a las tablas `pagos_ventas`,
 * `pagos_productos` y `pagos_clientes` (ver `PagosAcoficumSync`) y el snapshot
 * solo deja constancia de la corrida (filas recibidas por recurso). Las
 * vistas leen de las tablas, así el payload no crece en cada refresh.
 *
 * Cada recurso se sincroniza de forma aislada: si uno falla, los demás se
 * conservan, su corte no avanza y el snapshot queda como `partial`.
 *
 * El API excluye datos personales salvo que el token tenga `analytics:pii`;
 * este servicio nunca pide `include_pii`.
 */
class PagosAcoficumService implements DataSourceInterface
{
    /** Máximo que acepta la API por página. */
    private const PER_PAGE = 500;

    /** Tope de páginas por listado, como defensa ante un `last_page` mal formado. */
    private const MAX_PAGES = 500;

    public function __construct(private readonly PagosAcoficumSync $sync) {}

    public function sourceName(): string
    {
        return 'pagos_acoficum';
    }

    public function validateConfig(): bool
    {
        return filled(SourceCredentials::get('pagos_acoficum.base_url'))
            && filled(SourceCredentials::get('pagos_acoficum.token'));
    }

    /**
     * El rango se ignora: la carga es incremental por `updated_since`.
     * Para forzar una recarga completa: `php artisan pagos:sync --full`.
     */
    public function extract(string $startDate, string $endDate, bool $full = false): array
    {
        $base = [
            'source' => $this->sourceName(),
            'extracted_at' => now()->toIso8601String(),
            'period' => ['start' => $startDate, 'end' => $endDate],
        ];

        if (! $this->validateConfig()) {
            return array_merge($base, [
                'status' => 'error',
                'error_message' => 'Falta la URL base o el token del Portal de Pagos Acoficum (Administración → Credenciales, o TOKEN_API_PAGOS_AC y PAGOS_ACOFICUM_BASE_URL en .env).',
                'data' => [],
            ]);
        }

        $errores = [];
        $data = [];

        foreach ($this->sync->resources() as $resource) {
            try {
                $data[$resource] = $this->sync->sync($this, $resource, $full);
            } catch (Throwable $e) {
                $mensaje = SecretMasker::mask($e->getMessage());
                $errores[] = "{$resource}: {$mensaje}";
                $data[$resource] = null;
                Log::channel('sources')->error(static::class."::{$resource} falló", ['message' => $mensaje]);
            }
        }

        $total = count($this->sync->resources());
        $status = match (true) {
            $errores === [] => 'ok',
            count($errores) === $total => 'error',
            default => 'partial',
        };

        return array_merge($base, [
            'status' => $status,
            'error_message' => $errores === [] ? null : implode(' | ', $errores),
            'data' => count($errores) === $total ? [] : $data,
        ]);
    }

    /**
     * Recorre un listado paginado hasta agotar `meta.last_page`.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $endpoint, array $filters = []): array
    {
        $rows = [];
        $page = 1;
        $lastPage = 1;

        do {
            $json = $this->client()->get($endpoint, $filters + [
                'per_page' => self::PER_PAGE,
                'page' => $page,
            ])->throw()->json() ?? [];

            $rows = array_merge($rows, array_is_list($json) ? $json : ($json['data'] ?? []));
            $lastPage = (int) ($json['meta']['last_page'] ?? 1);
            $page++;
        } while ($page <= min($lastPage, self::MAX_PAGES));

        return $rows;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) SourceCredentials::get('pagos_acoficum.base_url'), '/').'/api/v1/analytics/')
            ->withToken((string) SourceCredentials::get('pagos_acoficum.token'))
            ->acceptJson()
            ->retry(3, 1000)
            ->timeout(60);
    }
}
