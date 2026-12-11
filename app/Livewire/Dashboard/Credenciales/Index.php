<?php

namespace App\Livewire\Dashboard\Credenciales;

use App\Models\SourceCredential;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Credenciales de las fuentes de datos — segunda pantalla solo para "admin",
 * junto a Usuarios.
 *
 * Existe para no tener que entrar por SSH cada vez que caduca un token: los
 * valores se guardan cifrados en `source_credentials` y pisan a `.env`
 * (ver `App\Support\SourceCredentials`). A diferencia de editar `.env`, el
 * cambio aplica de inmediato — sin `php artisan config:cache` y, sobre todo,
 * sin `queue:restart`: los workers releen la credencial en cada job.
 *
 * Reglas de la pantalla:
 *  - Un campo vacío NO borra lo que ya está guardado; solo se escribe lo que
 *    el admin escriba. Así se puede corregir el Page ID sin volver a pegar
 *    el token.
 *  - Los secretos nunca viajan completos al navegador: se muestran
 *    enmascarados (últimos 4 caracteres) y el input siempre sale vacío.
 *  - "Probar conexión" ejecuta el `extract()` real de la fuente sobre los
 *    últimos 7 días, pero NO guarda snapshot: sirve para saber si la
 *    credencial sirve, sin ensuciar el histórico de `data_snapshots`.
 *
 * Doblemente protegida, igual que Usuarios: `middleware('can:admin')` en la
 * ruta y `isAdmin()` en mount(), porque con wire:navigate no se vuelve a
 * pasar por el middleware en cada salto de página.
 */
#[Layout('layouts.app')]
class Index extends Component
{
    use WithFileUploads;

    /**
     * Valores tecleados por el admin, anidados por fuente y campo
     * (`$nuevos['crm_acoficum']['token']`). Siempre arrancan vacíos: nunca
     * se precargan con el valor vigente, para no mandar un secreto al
     * navegador solo por abrir la pantalla.
     *
     * @var array<string, array<string, string>>
     */
    public array $nuevos = [];

    /** JSON de service account de GA4 recién subido, aún sin persistir. */
    public $archivoGa4 = null;

    /**
     * Resultado de "Probar conexión" por fuente: ['status' => 'ok'|'error',
     * 'mensaje' => string]. Vive solo en la sesión del componente.
     *
     * @var array<string, array{status: string, mensaje: string}>
     */
    public array $prueba = [];

    /** Pestaña visible (clave de `SourceCredentials::EMPRESAS`). */
    public string $empresa = 'acoficum';

    public function updatedEmpresa(): void
    {
        if (! isset(SourceCredentials::EMPRESAS[$this->empresa])) {
            $this->empresa = 'acoficum';
        }
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        foreach (SourceCredentials::FIELDS as $source => $campos) {
            foreach ($campos as $campo => $meta) {
                $this->nuevos[$source][$campo] = '';
            }
        }
    }

    /**
     * Guarda solo los campos con contenido. El archivo de GA4 se valida
     * aparte porque no basta con que sea un JSON: tiene que traer las claves
     * con las que `GoogleAnalyticsService` firma el JWT, y descubrirlo en el
     * próximo refresh (horas después) en vez de aquí no le sirve a nadie.
     */
    public function guardar(string $source): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(isset(SourceCredentials::FIELDS[$source]), 404);

        $this->validate($this->reglas($source), [], $this->etiquetas($source));

        $guardados = 0;

        foreach (SourceCredentials::FIELDS[$source] as $campo => $meta) {
            if ($meta['type'] === 'file') {
                continue;
            }

            $valor = trim((string) ($this->nuevos[$source][$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            SourceCredentials::set("{$source}.{$campo}", $valor, auth()->id());
            $this->nuevos[$source][$campo] = '';
            $guardados++;
        }

        if (str_starts_with($source, 'ga4') && $this->archivoGa4 !== null) {
            if (! $this->guardarServiceAccount($source)) {
                return;
            }

            $guardados++;
        }

        if ($guardados === 0) {
            $this->dispatch('notify', type: 'info', message: 'No había nada que guardar: todos los campos estaban vacíos.');

            return;
        }

        $this->prueba = [];

        $this->dispatch('notify', type: 'success', message: SourceCredentials::LABELS[$source].': credenciales actualizadas. Aplican desde el próximo refresh, sin reiniciar nada.');
    }

    /**
     * Valida y persiste el JSON de service account de GA4 en el disco
     * privado (`storage/app/private/ga4/`), nunca en public/. Al reemplazarlo
     * se borra el anterior solo si también lo subió esta pantalla: una ruta
     * que venga de `.env` puede estar compartida con otro proceso y no nos
     * corresponde borrarla.
     */
    private function guardarServiceAccount(string $source): bool
    {
        $contenido = (string) $this->archivoGa4->get();
        $credenciales = json_decode($contenido, true);

        if (! is_array($credenciales)
            || ($credenciales['type'] ?? null) !== 'service_account'
            || ! isset($credenciales['client_email'], $credenciales['private_key'], $credenciales['token_uri'])) {
            $this->addError('archivoGa4', 'El archivo no es un service account de Google válido: debe tener type=service_account, client_email, private_key y token_uri.');

            return false;
        }

        $anterior = SourceCredentials::stored("{$source}.service_account_path");
        $ruta = 'ga4/'.Str::random(40).'.json';

        Storage::put($ruta, $contenido);

        if (filled($anterior) && str_starts_with($anterior, 'ga4/')) {
            Storage::delete($anterior);
        }

        SourceCredentials::set("{$source}.service_account_path", $ruta, auth()->id());
        $this->reset('archivoGa4');

        return true;
    }

    /**
     * Ejecuta el extract() real de la fuente sobre los últimos 7 días para
     * comprobar la credencial de punta a punta (auth incluida), sin
     * persistir snapshot. Limitado a 5 pruebas por minuto: cada una consume
     * cuota de la API externa.
     */
    public function probar(string $source): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(isset(SourceCredentials::FIELDS[$source]), 404);

        $permitido = RateLimiter::attempt(
            'probar-credencial:'.auth()->id(),
            5,
            fn () => true,
            60,
        );

        if (! $permitido) {
            $this->prueba[$source] = [
                'status' => 'error',
                'mensaje' => 'Demasiadas pruebas seguidas. Espera un minuto antes de volver a intentar.',
            ];

            return;
        }

        try {
            $servicio = app(config("sources.{$source}.service"));
            $resultado = $servicio->extract(now()->subDays(7)->toDateString(), now()->toDateString());

            $this->prueba[$source] = [
                'status' => $resultado['status'] === 'ok' ? 'ok' : 'error',
                'mensaje' => $resultado['status'] === 'ok'
                    ? 'Conexión correcta: la fuente respondió sin errores.'
                    : (string) ($resultado['error_message'] ?? 'La fuente respondió con error.'),
            ];
        } catch (Throwable $e) {
            // extract() no debería lanzar nunca (lo captura todo y devuelve
            // status 'error'), pero si un Service incumple el contrato la
            // pantalla tiene que mostrarlo en vez de romperse.
            $this->prueba[$source] = [
                'status' => 'error',
                'mensaje' => SecretMasker::mask($e->getMessage()),
            ];
        }
    }

    /**
     * Borra lo guardado desde la UI para esa fuente y deja que vuelva a
     * regir `.env`. Es la salida de emergencia si alguien pega un valor
     * equivocado: sin esto, un token mal copiado solo se podría arreglar
     * con otro token bueno a mano.
     */
    public function restablecer(string $source): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(isset(SourceCredentials::FIELDS[$source]), 404);

        $archivo = SourceCredentials::stored("{$source}.service_account_path");

        if (str_starts_with($source, 'ga4') && filled($archivo) && str_starts_with($archivo, 'ga4/')) {
            Storage::delete($archivo);
        }

        SourceCredentials::forgetSource($source);

        $this->prueba = [];

        $this->dispatch('notify', type: 'success', message: SourceCredentials::LABELS[$source].': se restableció lo que diga .env.');
    }

    /**
     * Lo que pinta la vista: por cada campo, de dónde sale el valor vigente
     * ('bd' = guardado aquí, 'env' = heredado de .env, 'vacio' = sin
     * configurar) y una versión mostrable — enmascarada si es secreto.
     *
     * @return array<string, array<string, mixed>>
     */
    public function estado(): array
    {
        $filas = SourceCredential::with('updatedBy')->get()->keyBy('key');
        $estado = [];

        foreach (SourceCredentials::FIELDS as $source => $campos) {
            $fuente = ['label' => SourceCredentials::LABELS[$source], 'campos' => [], 'actualizado' => null];

            foreach ($campos as $campo => $meta) {
                $key = "{$source}.{$campo}";
                $fila = $filas->get($key);
                $guardado = $fila?->value;
                $vigente = filled($guardado) ? $guardado : SourceCredentials::fromEnv($key);

                if ($fila && ($fuente['actualizado'] === null || $fila->updated_at->greaterThan($fuente['actualizado']['fecha']))) {
                    $fuente['actualizado'] = [
                        'fecha' => $fila->updated_at,
                        'por' => $fila->updatedBy?->name ?? 'desconocido',
                    ];
                }

                $fuente['campos'][$campo] = [
                    'key' => $key,
                    'label' => $meta['label'],
                    'hint' => $meta['hint'],
                    'type' => $meta['type'],
                    'origen' => match (true) {
                        filled($guardado) => 'bd',
                        filled($vigente) => 'env',
                        default => 'vacio',
                    },
                    'visible' => $meta['type'] === 'secret' ? $this->enmascarar($vigente) : ($vigente ?: '—'),
                ];
            }

            $estado[$source] = $fuente;
        }

        return $estado;
    }

    /** Deja ver solo los últimos 4 caracteres: suficiente para reconocer el token sin exponerlo. */
    private function enmascarar(?string $valor): string
    {
        if (blank($valor)) {
            return '—';
        }

        return strlen($valor) <= 8
            ? str_repeat('•', strlen($valor))
            : str_repeat('•', 12).substr($valor, -4);
    }

    /**
     * Reglas por fuente. Todas `nullable` porque dejar un campo vacío
     * significa "no tocar este valor", no "borrarlo".
     *
     * @return array<string, array<int, string>>
     */
    private function reglas(string $source): array
    {
        $porCampo = [
            'crm_acoficum.base_url' => ['nullable', 'url'],
            'crm_acoficum.token' => ['nullable', 'string', 'min:20'],
            'crm_acoficum.leads_token' => ['nullable', 'string', 'min:20'],
            'crm_acoficum.currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'crm_proderi.base_url' => ['nullable', 'url'],
            'crm_proderi.token' => ['nullable', 'string', 'min:20'],
            'crm_proderi.currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'facebook_ads.system_user_token' => ['nullable', 'string', 'min:20'],
            'facebook_ads.ad_account_id' => ['nullable', 'string', 'regex:/^act_\d+$/'],
            'facebook_ads.page_id' => ['nullable', 'string', 'regex:/^\d+$/'],
            'ga4.property_id' => ['nullable', 'string', 'regex:/^\d+$/'],
            'facebook_proderi.system_user_token' => ['nullable', 'string', 'min:20'],
            'facebook_proderi.ad_account_id' => ['nullable', 'string', 'regex:/^act_\d+$/'],
            'facebook_proderi.page_id' => ['nullable', 'string', 'regex:/^\d+$/'],
            'ga4_proderi.property_id' => ['nullable', 'string', 'regex:/^\d+$/'],
        ];

        $reglas = [];

        foreach (SourceCredentials::FIELDS[$source] as $campo => $meta) {
            if ($meta['type'] === 'file') {
                continue;
            }

            $reglas["nuevos.{$source}.{$campo}"] = $porCampo["{$source}.{$campo}"] ?? ['nullable', 'string'];
        }

        if (str_starts_with($source, 'ga4')) {
            $reglas['archivoGa4'] = ['nullable', 'file', 'max:64'];
        }

        return $reglas;
    }

    /** @return array<string, string> */
    private function etiquetas(string $source): array
    {
        $etiquetas = ['archivoGa4' => 'archivo de service account'];

        foreach (SourceCredentials::FIELDS[$source] as $campo => $meta) {
            $etiquetas["nuevos.{$source}.{$campo}"] = mb_strtolower($meta['label']);
        }

        return $etiquetas;
    }

    public function render(): View
    {
        return view('livewire.dashboard.credenciales.index', [
            'estado' => $this->estado(),
            'empresas' => SourceCredentials::EMPRESAS,
        ]);
    }
}
