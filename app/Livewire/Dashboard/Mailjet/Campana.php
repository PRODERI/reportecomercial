<?php

namespace App\Livewire\Dashboard\Mailjet;

use App\Livewire\Concerns\PaginatesArrays;
use App\Models\DataSnapshot;
use App\Services\DataSources\MailjetService;
use App\Support\SecretMasker;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Mailjet — detalle de UNA campaña (/mailjet/campanas/{id}).
 *
 * El embudo (enviados → entregados → abiertos → clics, rebotes, bajas) sale
 * del último snapshot, igual que la tabla de Campañas, para que los números
 * coincidan entre las dos pantallas. Lo que no está en el snapshot
 * (evolución por hora y por día, todos los enlaces, vista previa del correo,
 * versión web) se pide a Mailjet al abrir la página vía
 * MailjetService::getCampaignDetail() y se cachea CACHE_MINUTOS: la gente
 * suele entrar y salir de la misma campaña varias veces.
 *
 * Solo se aceptan ids presentes en el snapshot: así la URL no sirve para
 * disparar consultas arbitrarias contra la API de Mailjet.
 *
 * Nada pesado vive en propiedades públicas (regla del payload de Livewire):
 * el detalle se relee del caché en cada render.
 */
#[Layout('layouts.app')]
class Campana extends Component
{
    use PaginatesArrays;

    private const CACHE_MINUTOS = 30;

    /** Porcentaje de las aperturas de las primeras 72 h que marca "la respuesta ya llegó". */
    private const UMBRAL_RESPUESTA = 80;

    #[Locked]
    public string $campanaId = '';

    public ?DataSnapshot $snapshot = null;

    private ?array $detalleCache = null;

    public function mount(string $campana): void
    {
        $this->snapshot = DataSnapshot::latestForSource('mailjet')->first();
        $this->campanaId = $campana;

        abort_if($this->campana() === null, 404);
    }

    /** Fila de la campaña en el snapshot, con sus tasas. @return array<string, mixed>|null */
    #[Computed]
    public function campana(): ?array
    {
        $fila = collect($this->snapshot?->payload['campanas'] ?? [])->firstWhere('id', $this->campanaId);

        return $fila ? array_merge($fila, $this->tasas($fila)) : null;
    }

    /**
     * Tasas promedio de TODAS las campañas del snapshot (sobre totales), para
     * poner cada número de esta campaña en contexto.
     *
     * @return array<string, float>
     */
    #[Computed]
    public function promedio(): array
    {
        $todas = collect($this->snapshot?->payload['campanas'] ?? []);

        return $this->tasas(collect(['procesados', 'entregados', 'abiertos', 'clics', 'rebotes', 'bajas', 'spam'])
            ->mapWithKeys(fn (string $c) => [$c => $todas->sum($c)])
            ->all());
    }

    /**
     * @param  array<string, mixed>  $t
     * @return array<string, float>
     */
    private function tasas(array $t): array
    {
        $pct = fn ($a, $b) => $b > 0 ? round(($a / $b) * 100, 2) : 0.0;

        return [
            'tasa_entrega' => $pct($t['entregados'] ?? 0, $t['procesados'] ?? 0),
            'tasa_apertura' => $pct($t['abiertos'] ?? 0, $t['entregados'] ?? 0),
            'ctor' => $pct($t['clics'] ?? 0, $t['abiertos'] ?? 0),
            'ctr' => $pct($t['clics'] ?? 0, $t['entregados'] ?? 0),
            'tasa_rebote' => $pct($t['rebotes'] ?? 0, $t['procesados'] ?? 0),
            'tasa_bajas' => $pct($t['bajas'] ?? 0, $t['entregados'] ?? 0),
        ];
    }

    /**
     * Detalle en vivo desde Mailjet (cacheado). null si la consulta principal
     * falló: la página sigue mostrando el embudo del snapshot.
     *
     * @return array<string, mixed>|null
     */
    private function detalle(): ?array
    {
        if ($this->detalleCache !== null) {
            return $this->detalleCache ?: null;
        }

        try {
            $this->detalleCache = Cache::remember(
                "mailjet:campana:{$this->campanaId}",
                now()->addMinutes(self::CACHE_MINUTOS),
                fn () => app(MailjetService::class)->getCampaignDetail($this->campanaId),
            );
        } catch (Throwable $e) {
            Log::channel('sources')->warning('Mailjet: no se pudo cargar el detalle de campaña', ['message' => SecretMasker::mask($e->getMessage())]);
            $this->detalleCache = [];
        }

        return $this->detalleCache ?: null;
    }

    /**
     * Horas desde el envío hasta acumular UMBRAL_RESPUESTA% de las aperturas
     * de las primeras 72 h. Dice cuándo conviene hacer un reenvío o un
     * recordatorio: pasado ese punto, casi nadie más va a abrir.
     */
    #[Computed]
    public function horasHastaRespuesta(): ?int
    {
        $horas = collect($this->detalle()['por_hora'] ?? []);
        $total = $horas->sum('abiertos');

        if ($total === 0) {
            return null;
        }

        $acumulado = 0;
        foreach ($horas->values() as $i => $h) {
            $acumulado += $h['abiertos'];
            if ($acumulado / $total * 100 >= self::UMBRAL_RESPUESTA) {
                return $i + 1;
            }
        }

        return $horas->count();
    }

    /** Vuelve a pedir el detalle a Mailjet ignorando el caché. */
    public function recargar(): void
    {
        Cache::forget("mailjet:campana:{$this->campanaId}");
        $this->detalleCache = null;
        $this->dispatch('mailjet-detalle-update', porHora: $this->detalle()['por_hora'] ?? [], porDia: $this->detalle()['por_dia'] ?? []);
    }

    public function render(): View
    {
        $detalle = $this->detalle();

        return view('livewire.dashboard.mailjet.campana', [
            'c' => $this->campana(),
            'detalle' => $detalle,
            'enlacesPagina' => $this->paginar($detalle['enlaces'] ?? [], 'enlaces'),
        ]);
    }
}
