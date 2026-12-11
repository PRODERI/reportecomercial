<?php

namespace App\Jobs;

use App\Models\Afiliacion;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Crea en el CRM de ACOFICUM (Krayin, POST /api/v1/leads) el lead de un
 * afiliado nuevo del formulario de acoficum.org. Reemplaza el paso HTTP del
 * flujo de Power Automate, con el mismo cuerpo.
 *
 * Los leads se reparten por turnos entre los vendedores configurados
 * (afiliaciones.crm.vendedores). Se crea una sola vez por persona: `crm_lead_at` marca que ya se hizo, así
 * que un reintento del trabajo o un segundo envío del formulario no duplican
 * el lead. Si el CRM no responde se reintenta; si rechaza los datos (4xx) se
 * registra y no se insiste, porque reintentar daría el mismo error.
 */
class CrearLeadAfiliacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public int $afiliacionId) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $baseUrl = rtrim((string) SourceCredentials::get('crm_acoficum.base_url'), '/');
        $token = (string) SourceCredentials::get('crm_acoficum.leads_token');

        if (! config('afiliaciones.crm.activo') || $baseUrl === '' || $token === '') {
            Log::warning('Lead de afiliación no creado: falta la URL o el token del CRM.', ['id' => $this->afiliacionId]);

            return;
        }

        $afiliacion = Afiliacion::find($this->afiliacionId);

        if (! $afiliacion || $afiliacion->crm_lead_at !== null) {
            return;
        }

        $vendedor = self::siguienteVendedor();

        try {
            $respuesta = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->post("{$baseUrl}/api/v1/leads", self::cuerpo($afiliacion, $vendedor));
        } catch (\Throwable $e) {
            throw new RuntimeException(SecretMasker::mask($e->getMessage()));
        }

        if ($respuesta->successful()) {
            DB::table('afiliaciones')->where('id', $afiliacion->id)->update([
                'crm_lead_id' => (string) ($respuesta->json('data.id') ?? $respuesta->json('id') ?? ''),
                'crm_lead_at' => now(),
                'crm_user_id' => $vendedor,
            ]);

            Log::info('Lead de afiliación creado en el CRM.', ['id' => $afiliacion->id, 'lead' => $respuesta->json('data.id'), 'vendedor' => $vendedor]);

            return;
        }

        // El cuerpo de error puede repetir datos personales: solo se registran los campos rechazados.
        $contexto = [
            'id' => $afiliacion->id,
            'status' => $respuesta->status(),
            'campos' => array_keys((array) $respuesta->json('errors', [])),
        ];

        if ($respuesta->clientError() && $respuesta->status() !== 429) {
            Log::error('El CRM rechazó el lead de afiliación.', $contexto);
            $this->fail(new RuntimeException("El CRM respondió {$respuesta->status()}."));

            return;
        }

        Log::warning('El CRM no pudo crear el lead de afiliación; se reintentará.', $contexto);

        throw new RuntimeException("El CRM respondió {$respuesta->status()}.");
    }

    /** @return array<string, mixed> */
    public static function cuerpo(Afiliacion $afiliacion, ?int $vendedor = null): array
    {
        $crm = config('afiliaciones.crm');

        $persona = array_filter([
            'name' => trim("{$afiliacion->nombres} {$afiliacion->apellidos}"),
            'emails' => $afiliacion->email ? [['label' => 'work', 'value' => $afiliacion->email]] : null,
            'contact_numbers' => ($telefono = self::telefono($afiliacion->telefono, $afiliacion->pais))
                ? [['label' => 'mobile', 'value' => $telefono]]
                : null,
            'job_title' => $afiliacion->cargo,
            'numero_documento' => $afiliacion->cedula,
        ], fn ($valor) => $valor !== null && $valor !== '');

        return array_filter([
            'title' => $crm['titulo'],
            'lead_source_id' => $crm['lead_source_id'],
            'lead_type_id' => $crm['lead_type_id'],
            'user_id' => $vendedor,
            'lead_pipeline_stage_id' => $crm['lead_pipeline_stage_id'],
            'description' => $afiliacion->observaciones ?? '',
            'person' => $persona,
        ], fn ($valor) => $valor !== null);
    }

    /**
     * Reparto por turnos: el vendedor configurado con menos leads de
     * afiliación asignados; en empate, el primero de la lista.
     */
    public static function siguienteVendedor(): ?int
    {
        $vendedores = config('afiliaciones.crm.vendedores', []);

        if ($vendedores === []) {
            return null;
        }

        $asignados = Afiliacion::query()
            ->whereIn('crm_user_id', $vendedores)
            ->selectRaw('crm_user_id, count(*) as total')
            ->groupBy('crm_user_id')
            ->pluck('total', 'crm_user_id');

        return collect($vendedores)->sortBy(fn (int $id, int $orden) => [(int) ($asignados[$id] ?? 0), $orden])->first();
    }

    /**
     * Celular con indicativo. Power Automate anteponía +57 a todos; aquí solo
     * a los de Colombia (o sin país), y se respeta el que ya venga con "+".
     */
    public static function telefono(?string $telefono, ?string $pais): ?string
    {
        $telefono = trim((string) $telefono);

        if ($telefono === '') {
            return null;
        }

        if (str_starts_with($telefono, '+')) {
            return '+'.preg_replace('/\D/', '', $telefono);
        }

        $digitos = preg_replace('/\D/', '', $telefono);
        $colombia = $pais === null || $pais === '' || Str::of($pais)->ascii()->lower()->trim()->is('colombia');

        if (! $colombia) {
            return $digitos;
        }

        return '+57'.(str_starts_with($digitos, '57') && strlen($digitos) === 12 ? substr($digitos, 2) : $digitos);
    }
}
