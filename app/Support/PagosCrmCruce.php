<?php

namespace App\Support;

use App\Models\PagosCliente;
use App\Models\PagosVenta;
use Illuminate\Support\Carbon;

/**
 * Cruza las negociaciones ganadas del CRM con los pagos del Portal de Pagos.
 *
 * Dos criterios, en este orden:
 *  1. **Referencia de pago (exacto).** El CRM guarda la referencia de ePayco de
 *     cada venta (`ref_epayco`) y el portal registra la misma en `reference`.
 *     Si coincide, es el pago de esa venta, sin ambigüedad.
 *  2. **Contacto (respaldo).** Si la venta no tiene referencia, o no aparece en
 *     el portal, se busca al mismo cliente por la huella de su correo, teléfono
 *     o documento (ver `IdentityHash`; no se manejan datos personales en claro).
 *
 * Estados de cada venta del CRM:
 *  - `cobrada`        tiene un pago aprobado (por referencia, o del mismo contacto desde 30 días antes de la venta).
 *  - `sin_pago`       el pago o el cliente existen en el portal pero no hay un pago aprobado.
 *  - `no_registrado`  nada en el portal coincide con su referencia ni con su contacto.
 *  - `sin_contacto`   no trae referencia que coincida ni correo, teléfono o documento: no se puede cruzar.
 *
 * Además cada venta lleva `migrada`: viene de Bitrix (tiene `bitrix_deal_id`).
 * Se hicieron en gran parte cuando el portal no operaba, así que no se espera
 * que todas estén en él y la pantalla las trata aparte.
 */
class PagosCrmCruce
{
    /** Un pago del mismo contacto hasta 30 días anterior a la venta todavía se atribuye a ella. */
    private const DIAS_ANTES = 30;

    /**
     * @param  array<int, array<string, mixed>>  $ganadas  `negociaciones_ganadas` del snapshot del CRM.
     * @return array{leads: array<int, array<string, mixed>>, resumen: array<string, int|float>, pagosSinCrm: array{filas: array<int, array<string, mixed>>, total: int, montos: array<string, float>}}
     */
    public function calcular(array $ganadas, string $desde, string $hasta): array
    {
        $indice = $this->indiceDeContactos($ganadas);
        $clientesPorLead = $this->clientesPorLead($indice);
        $clientesConLead = collect($clientesPorLead)->flatten()->unique()->flip();
        $pagosPorReferencia = $this->pagosPorReferencia($ganadas);

        $pagosAtribuidos = [];

        $leads = collect($ganadas)
            ->map(fn (array $g) => $g + ['_fecha' => $g['fecha_venta'] ?? $g['fecha_cierre'] ?? null])
            ->filter(fn (array $g) => $g['_fecha'] !== null && $g['_fecha'] >= $desde && $g['_fecha'] <= $hasta)
            ->map(fn (array $g) => $this->evaluarLead($g, $clientesPorLead[(string) $g['id']] ?? [], $pagosPorReferencia[$g['ref_epayco'] ?? ''] ?? []))
            ->sortByDesc('fecha')
            ->values();

        // Un pago ligado por referencia a CUALQUIER venta ganada (aunque caiga fuera del rango) no es un "cobro sin venta".
        foreach ($pagosPorReferencia as $pagos) {
            foreach ($pagos as $p) {
                $pagosAtribuidos[$p->id] = true;
            }
        }

        return [
            'leads' => $leads->all(),
            'resumen' => $this->resumir($leads->all()),
            'pagosSinCrm' => $this->pagosSinCrm($clientesConLead, $pagosAtribuidos, $desde, $hasta),
        ];
    }

    /**
     * Totales por estado de un conjunto de ventas ya evaluadas.
     *
     * @param  array<int, array<string, mixed>>  $leads
     * @return array<string, int|float>
     */
    public function resumir(array $leads): array
    {
        $l = collect($leads);

        return [
            'ganadas' => $l->count(),
            'cobradas' => $l->where('estado', 'cobrada')->count(),
            'sin_pago' => $l->where('estado', 'sin_pago')->count(),
            'no_registrado' => $l->where('estado', 'no_registrado')->count(),
            'sin_contacto' => $l->where('estado', 'sin_contacto')->count(),
            'por_referencia' => $l->where('metodo', 'referencia')->count(),
            'valor_crm' => (float) $l->sum('valor'),
            'cobrado' => (float) $l->sum('cobrado'),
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

        $porLead = [];

        foreach (array_chunk(array_keys($indice), 500) as $huellas) {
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
        }

        return array_map('array_values', $porLead);
    }

    /**
     * Referencia de pago → pagos del portal (de cualquier estado) con esa referencia.
     *
     * @param  array<int, array<string, mixed>>  $ganadas
     * @return array<string, array<int, PagosVenta>>
     */
    private function pagosPorReferencia(array $ganadas): array
    {
        $refs = collect($ganadas)->pluck('ref_epayco')->filter()->unique()->values()->all();
        $porReferencia = [];

        foreach (array_chunk($refs, 500) as $chunk) {
            PagosVenta::query()->whereIn('reference', $chunk)
                ->get(['id', 'reference', 'status', 'amount', 'currency', 'customer_id', 'paid_at'])
                ->each(function (PagosVenta $p) use (&$porReferencia) {
                    $porReferencia[$p->reference][] = $p;
                });
        }

        return $porReferencia;
    }

    /**
     * @param  array<string, mixed>  $g
     * @param  array<int, string>  $clientes
     * @param  array<int, PagosVenta>  $porReferencia
     * @return array<string, mixed>
     */
    private function evaluarLead(array $g, array $clientes, array $porReferencia): array
    {
        $tieneContacto = ($g['contacto']['emails'] ?? []) !== [] || ($g['contacto']['telefonos'] ?? []) !== [] || ($g['contacto']['documentos'] ?? []) !== [];
        $metodo = null;
        $cobrado = 0.0;
        $pagos = 0;

        if ($porReferencia !== []) {
            $metodo = 'referencia';
            $aprobados = collect($porReferencia)->where('status', 'paid');
            $cobrado = (float) $aprobados->sum('amount');
            $pagos = $aprobados->count();
        } elseif ($clientes !== []) {
            $metodo = 'contacto';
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
            'cliente' => $g['cliente'] ?? [],
            'migrada' => (bool) ($g['migrada_bitrix'] ?? false),
            'fecha' => $g['_fecha'],
            'valor' => (float) ($g['valor'] ?? 0),
            'moneda' => $g['moneda'] ?? null,
            'cobrado' => $cobrado,
            'pagos' => $pagos,
            'metodo' => $metodo,
            'estado' => match (true) {
                $metodo === null && ! $tieneContacto => 'sin_contacto',
                $metodo === null => 'no_registrado',
                $pagos > 0 => 'cobrada',
                default => 'sin_pago',
            },
        ];
    }

    /**
     * Pagos aprobados del rango que no corresponden a ninguna venta ganada del CRM
     * (ni por referencia ni por cliente): compras directas por la web, o ventas que nadie registró.
     *
     * @param  \Illuminate\Support\Collection<string, int>  $clientesConLead
     * @param  array<string, bool>  $pagosAtribuidos
     * @return array{filas: array<int, array<string, mixed>>, total: int, montos: array<string, float>}
     */
    private function pagosSinCrm($clientesConLead, array $pagosAtribuidos, string $desde, string $hasta): array
    {
        $pagos = PagosVenta::pagadas()
            ->whereBetween('paid_at', [Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->endOfDay()])
            ->get(['id', 'paid_at', 'amount', 'currency', 'product_name', 'customer_id', 'country'])
            ->reject(fn (PagosVenta $p) => isset($pagosAtribuidos[$p->id]) || ($p->customer_id !== null && $clientesConLead->has($p->customer_id)));

        $fichas = collect(array_chunk($pagos->pluck('customer_id')->filter()->unique()->values()->all(), 500))
            ->flatMap(fn (array $ids) => PagosCliente::query()->whereIn('id', $ids)->get(['id', 'nombre', 'empresa', 'documento', 'nit']))
            ->keyBy('id');

        return [
            'filas' => $pagos->sortByDesc('paid_at')->map(fn (PagosVenta $p) => [
                'id' => $p->id,
                'cliente' => $fichas->get($p->customer_id)?->nombre,
                'empresa' => $fichas->get($p->customer_id)?->empresa,
                'identificacion' => $fichas->get($p->customer_id)?->documento ?: $fichas->get($p->customer_id)?->nit,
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
