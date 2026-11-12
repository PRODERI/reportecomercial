<?php

namespace App\Support;

use App\Models\PagosCliente;
use App\Models\PagosVenta;
use Illuminate\Support\Carbon;

/**
 * Cruza las negociaciones ganadas del CRM con los pagos aprobados del Portal
 * de Pagos. El vínculo es el contacto: un cliente del portal y un lead del CRM
 * son la misma persona si comparten la huella de algún correo, teléfono o documento (cédula o NIT) (ver
 * `IdentityHash`; no se manejan datos personales en claro).
 *
 * Estados de cada venta del CRM:
 *  - `cobrada`        el contacto tiene al menos un pago aprobado desde 30 días antes de la venta.
 *  - `sin_pago`       el contacto existe en el portal pero no ha pagado.
 *  - `no_registrado`  ningún cliente del portal coincide con su correo, teléfono o documento.
 *  - `sin_contacto`   el lead no trae correo, teléfono ni documento, así que no se puede cruzar.
 *
 * Es un cruce por contacto, no por pago: si una persona compra para otra, o
 * usa otro correo al pagar, aparecerá como `no_registrado`.
 */
class PagosCrmCruce
{
    /** Un pago hasta 30 días anterior a la fecha de venta del CRM todavía se atribuye a esa venta. */
    private const DIAS_ANTES = 30;

    private const MAX_FILAS_SIN_CRM = 200;

    /**
     * @param  array<int, array<string, mixed>>  $ganadas  `negociaciones_ganadas` del snapshot del CRM.
     * @return array{leads: array<int, array<string, mixed>>, resumen: array<string, int|float>, pagosSinCrm: array{filas: array<int, array<string, mixed>>, total: int, montos: array<string, float>}}
     */
    public function calcular(array $ganadas, string $desde, string $hasta): array
    {
        $indice = $this->indiceDeContactos($ganadas);
        $clientesPorLead = $this->clientesPorLead($indice);
        $clientesConLead = collect($clientesPorLead)->flatten()->unique()->flip();

        $leads = collect($ganadas)
            ->map(fn (array $g) => $g + ['_fecha' => $g['fecha_venta'] ?? $g['fecha_cierre'] ?? null])
            ->filter(fn (array $g) => $g['_fecha'] !== null && $g['_fecha'] >= $desde && $g['_fecha'] <= $hasta)
            ->map(fn (array $g) => $this->evaluarLead($g, $clientesPorLead[(string) $g['id']] ?? []))
            ->sortByDesc('fecha')
            ->values();

        $resumen = [
            'ganadas' => $leads->count(),
            'cobradas' => $leads->where('estado', 'cobrada')->count(),
            'sin_pago' => $leads->where('estado', 'sin_pago')->count(),
            'no_registrado' => $leads->where('estado', 'no_registrado')->count(),
            'sin_contacto' => $leads->where('estado', 'sin_contacto')->count(),
            'valor_crm' => (float) $leads->sum('valor'),
            'cobrado' => (float) $leads->sum('cobrado'),
        ];

        return [
            'leads' => $leads->all(),
            'resumen' => $resumen,
            'pagosSinCrm' => $this->pagosSinCrm($clientesConLead, $desde, $hasta),
        ];
    }

    /**
     * Huella de contacto → ids de lead que la tienen.
     *
     * @param  array<int, array<string, mixed>>  $ganadas
     * @return array<string, array<int, string>>
     */
    private function indiceDeContactos(array $ganadas): array
    {
        $indice = [];

        foreach ($ganadas as $g) {
            foreach (array_merge($g['contacto']['emails'] ?? [], $g['contacto']['telefonos'] ?? [], $g['contacto']['documentos'] ?? []) as $huella) {
                $indice[$huella][] = (string) $g['id'];
            }
        }

        return $indice;
    }

    /**
     * Id de lead → ids de clientes del portal con la misma huella.
     *
     * @param  array<string, array<int, string>>  $indice
     * @return array<string, array<int, string>>
     */
    private function clientesPorLead(array $indice): array
    {
        if ($indice === []) {
            return [];
        }

        $huellas = array_keys($indice);
        $porLead = [];

        PagosCliente::query()
            ->where(fn ($q) => $q->whereIn('email_hash', $huellas)->orWhereIn('telefono_hash', $huellas)
                ->orWhereIn('documento_hash', $huellas)->orWhereIn('nit_hash', $huellas))
            ->get(['id', 'email_hash', 'telefono_hash', 'documento_hash', 'nit_hash'])
            ->each(function (PagosCliente $c) use ($indice, &$porLead) {
                foreach (array_filter([$c->email_hash, $c->telefono_hash, $c->documento_hash, $c->nit_hash]) as $huella) {
                    foreach ($indice[$huella] ?? [] as $leadId) {
                        $porLead[$leadId][$c->id] = $c->id;
                    }
                }
            });

        return array_map('array_values', $porLead);
    }

    /**
     * @param  array<string, mixed>  $g
     * @param  array<int, string>  $clientes
     * @return array<string, mixed>
     */
    private function evaluarLead(array $g, array $clientes): array
    {
        $tieneContacto = ($g['contacto']['emails'] ?? []) !== [] || ($g['contacto']['telefonos'] ?? []) !== [] || ($g['contacto']['documentos'] ?? []) !== [];
        $cobrado = 0.0;
        $pagos = 0;

        if ($clientes !== []) {
            $desdePago = Carbon::parse($g['_fecha'])->subDays(self::DIAS_ANTES)->startOfDay();
            $q = PagosVenta::pagadas()->whereIn('customer_id', $clientes)->where('paid_at', '>=', $desdePago);
            if (filled($g['moneda'] ?? null)) {
                $q->where('currency', $g['moneda']);
            }
            $cobrado = (float) $q->sum('amount');
            $pagos = $q->count();
        }

        return [
            'id' => $g['id'],
            'titulo' => $g['titulo'] ?? '',
            'vendedor_id' => $g['vendedor_id'] ?? null,
            'fecha' => $g['_fecha'],
            'valor' => (float) ($g['valor'] ?? 0),
            'moneda' => $g['moneda'] ?? null,
            'cobrado' => $cobrado,
            'pagos' => $pagos,
            'estado' => match (true) {
                ! $tieneContacto => 'sin_contacto',
                $clientes === [] => 'no_registrado',
                $pagos > 0 => 'cobrada',
                default => 'sin_pago',
            },
        ];
    }

    /**
     * Pagos aprobados del rango cuyo cliente no coincide con ninguna venta ganada del CRM
     * (cobros directos por la web, o ventas que nadie registró en el CRM).
     *
     * @param  \Illuminate\Support\Collection<string, int>  $clientesConLead
     * @return array{filas: array<int, array<string, mixed>>, total: int, montos: array<string, float>}
     */
    private function pagosSinCrm($clientesConLead, string $desde, string $hasta): array
    {
        $pagos = PagosVenta::pagadas()
            ->whereBetween('paid_at', [Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->endOfDay()])
            ->get(['id', 'paid_at', 'amount', 'currency', 'product_name', 'customer_id', 'country'])
            ->reject(fn (PagosVenta $p) => $p->customer_id !== null && $clientesConLead->has($p->customer_id));

        return [
            'filas' => $pagos->sortByDesc('paid_at')->take(self::MAX_FILAS_SIN_CRM)->map(fn (PagosVenta $p) => [
                'id' => $p->id,
                'fecha' => $p->paid_at?->toDateString(),
                'producto' => $p->product_name ?: 'Sin producto',
                'monto' => $p->amount,
                'moneda' => $p->currency,
                'pais' => $p->country,
            ])->values()->all(),
            'total' => $pagos->count(),
            'montos' => $pagos->groupBy('currency')->map(fn ($g) => (float) $g->sum('amount'))->all(),
        ];
    }
}
