<?php

namespace App\Services\DataSources;

use App\Support\IdentityHash;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Carga incremental del Portal de Pagos Acoficum a tablas propias, siguiendo
 * la estrategia recomendada por la API (sección "Cargas incrementales"):
 *
 *  1. Primera corrida (o recarga completa semanal): sin `updated_since`.
 *  2. Corridas siguientes: `updated_since = corte_anterior - 5 minutos`,
 *     ordenado por `updated_at` ascendente. El filtro es inclusivo y el
 *     margen repite registros, por eso siempre se hace upsert por `id`.
 *  3. El corte nuevo es la hora de INICIO de la corrida (no el máximo
 *     `updated_at` recibido) y solo avanza cuando se paginó hasta
 *     `meta.last_page`, para no perder cambios ocurridos durante la descarga.
 *  4. La recarga completa semanal también elimina lo que ya no existe en el
 *     portal (los pagos no tienen borrado lógico y `updated_since` no lo detecta).
 */
class PagosAcoficumSync
{
    /** Cada cuántos días se hace la recarga completa que además detecta borrados. */
    public const FULL_RELOAD_DAYS = 7;

    private const MARGIN_MINUTES = 5;

    private const CHUNK = 500;

    /** @var array<string, array{endpoint: string, table: string, filters: array<string, mixed>, map: string}> */
    private const RESOURCES = [
        'ventas' => ['endpoint' => 'sales', 'table' => 'pagos_ventas', 'filters' => [], 'map' => 'mapVenta'],
        'productos' => ['endpoint' => 'products', 'table' => 'pagos_productos', 'filters' => ['include_deleted' => 'true'], 'map' => 'mapProducto'],
        'clientes' => ['endpoint' => 'users', 'table' => 'pagos_clientes', 'filters' => ['include_pii' => 'true'], 'map' => 'mapCliente'],
    ];

    /** @return array<int, string> */
    public function resources(): array
    {
        return array_keys(self::RESOURCES);
    }

    /**
     * Sincroniza un recurso y devuelve cuántas filas recibió.
     * Lanza excepción si la API falla: el corte NO avanza en ese caso.
     *
     * @return array{filas: int, completa: bool}
     */
    public function sync(PagosAcoficumService $api, string $resource, bool $forceFull = false): array
    {
        $def = self::RESOURCES[$resource];
        $startedAt = now();

        $state = DB::table('pagos_sync_states')->where('resource', $resource)->first();
        $lastFull = $state?->last_full_at ? Carbon::parse($state->last_full_at) : null;
        $full = $forceFull
            || $state?->cursor_at === null
            || $lastFull === null
            || $lastFull->lt($startedAt->copy()->subDays(self::FULL_RELOAD_DAYS));

        $filters = $def['filters'] + ['sort' => 'updated_at', 'direction' => 'asc'];

        if (! $full) {
            $filters['updated_since'] = Carbon::parse($state->cursor_at)
                ->subMinutes(self::MARGIN_MINUTES)
                ->setTimezone('America/Bogota')
                ->toIso8601String();
        }

        $synced = $startedAt->toDateTimeString();
        $rows = $api->fetchAll($def['endpoint'], $filters);

        $mapped = array_map(fn (array $row) => $this->{$def['map']}($row) + ['synced_at' => $synced], $rows);

        DB::transaction(function () use ($def, $mapped, $full, $synced, $resource, $startedAt) {
            foreach (array_chunk($mapped, self::CHUNK) as $chunk) {
                DB::table($def['table'])->upsert($chunk, ['id'], array_keys($chunk[0]));
            }

            // Una respuesta vacía en recarga completa no borra nada: más probable un fallo que un portal sin datos.
            if ($full && $mapped !== []) {
                DB::table($def['table'])->where('synced_at', '<', $synced)->delete();
            }

            DB::table('pagos_sync_states')->updateOrInsert(
                ['resource' => $resource],
                ['cursor_at' => $startedAt->toDateTimeString()]
                    + ($full ? ['last_full_at' => $startedAt->toDateTimeString()] : []),
            );
        });

        return ['filas' => count($mapped), 'completa' => $full];
    }

    /** @return array<string, mixed> */
    private function mapVenta(array $r): array
    {
        return [
            'id' => $r['id'],
            'reference' => $r['reference'] ?? null,
            'status' => $r['status'] ?? 'unknown',
            'amount' => $r['amount'] ?? 0,
            'currency' => $r['currency'] ?? null,
            'payment_method' => $r['payment_method'] ?? null,
            'card_brand' => $r['card_brand'] ?? null,
            'failure_reason' => $r['failure_reason'] ?? null,
            'retry_count' => $r['retry_count'] ?? 0,
            'paid_at' => $this->date($r['paid_at'] ?? null),
            'refunded_at' => $this->date($r['refunded_at'] ?? null),
            'api_created_at' => $this->date($r['created_at'] ?? null),
            'api_updated_at' => $this->date($r['updated_at'] ?? null),
            'product_id' => $r['product']['id'] ?? null,
            'product_name' => $r['product']['name'] ?? null,
            'product_type' => $r['product']['type'] ?? null,
            'plan_id' => $r['plan']['id'] ?? null,
            'plan_name' => $r['plan']['name'] ?? null,
            'plan_price' => $r['plan']['price'] ?? null,
            'plan_interval' => $r['plan']['interval'] ?? null,
            'plan_interval_count' => $r['plan']['interval_count'] ?? null,
            'subscription_id' => $r['subscription']['id'] ?? null,
            'subscription_status' => $r['subscription']['status'] ?? null,
            'users_quantity' => $r['subscription']['users_quantity'] ?? null,
            'discount_amount' => $r['subscription']['discount_amount'] ?? null,
            'coupon_code' => $r['subscription']['coupon_code'] ?? null,
            'customer_id' => $r['customer']['id'] ?? null,
            'company_id' => $r['customer']['company_id'] ?? null,
            'person_type' => $r['customer']['person_type'] ?? null,
            'country' => $r['customer']['country'] ?? null,
            'city' => $r['customer']['city'] ?? null,
            'economic_sector' => $r['customer']['economic_sector'] ?? null,
            'invoice_number' => $r['invoice']['number'] ?? null,
            'invoice_status' => $r['invoice']['status'] ?? null,
            'dian_status' => $r['invoice']['dian_status'] ?? null,
            'invoice_subtotal' => $r['invoice']['subtotal'] ?? null,
            'invoice_tax' => $r['invoice']['tax'] ?? null,
            'invoice_discount' => $r['invoice']['discount'] ?? null,
            'invoice_total' => $r['invoice']['total'] ?? null,
            'invoice_issue_date' => $r['invoice']['issue_date'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function mapProducto(array $r): array
    {
        return [
            'id' => $r['id'],
            'name' => $r['name'] ?? '',
            'slug' => $r['slug'] ?? null,
            'type' => $r['type'] ?? null,
            'active' => (bool) ($r['active'] ?? true),
            'website' => $r['website'] ?? null,
            'api_created_at' => $this->date($r['created_at'] ?? null),
            'api_updated_at' => $this->date($r['updated_at'] ?? null),
            'deleted_at' => $this->date($r['deleted_at'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function mapCliente(array $r): array
    {
        return [
            'id' => $r['id'],
            'company_id' => $r['company']['id'] ?? null,
            'status' => $r['status'] ?? null,
            'document_type' => $r['document_type'] ?? null,
            'email_verified' => (bool) ($r['email_verified'] ?? false),
            'person_type' => $r['company']['person_type'] ?? null,
            'country' => $r['company']['country'] ?? null,
            'city' => $r['company']['city'] ?? null,
            'economic_sector' => $r['company']['economic_sector'] ?? null,
            'paying_from_abroad' => (bool) ($r['company']['paying_from_abroad'] ?? false),
            'requires_electronic_invoice' => (bool) ($r['company']['requires_electronic_invoice'] ?? false),
            // Para mostrar quién es el cliente en los reportes.
            'nombre' => $r['name'] ?? null,
            'empresa' => $r['company']['business_name'] ?? null,
            'documento' => $r['document'] ?? null,
            'nit' => $r['company']['tax_id'] ?? null,
            // Correo, teléfono y documento solo se guardan como huella, nunca en claro.
            'email_hash' => IdentityHash::email($r['email'] ?? null),
            'telefono_hash' => IdentityHash::phone($r['phone'] ?? null),
            'documento_hash' => IdentityHash::document($r['document'] ?? null),
            'nit_hash' => IdentityHash::document($r['company']['tax_id'] ?? null),
            'subscribed_at' => $this->date($r['subscribed_at'] ?? null),
            'api_created_at' => $this->date($r['created_at'] ?? null),
            'api_updated_at' => $this->date($r['updated_at'] ?? null),
        ];
    }

    /** ISO 8601 con offset → hora de la app, o null. */
    private function date(?string $raw): ?string
    {
        return $raw === null ? null : Carbon::parse($raw)->setTimezone(config('app.timezone'))->toDateTimeString();
    }
}
