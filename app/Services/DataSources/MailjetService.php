<?php

namespace App\Services\DataSources;

use App\Contracts\DataSourceInterface;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Conector de Mailjet (fuente `mailjet`): rendimiento de las campañas de
 * correo de Acoficum, vía la API REST v3 (`https://api.mailjet.com/v3/REST/`)
 * con autenticación Basic (API Key + Secret Key).
 *
 * Las claves deben ser las de la cuenta donde están las campañas (la
 * "Cuenta principal" en Mailjet). Una subcuenta transaccional responde 200
 * pero con 0 campañas — por eso, si la cuenta no trae ninguna, el snapshot
 * lleva un aviso en vez de quedar vacío en silencio.
 *
 * Qué consulta, y por qué cada recurso (verificado en vivo, 2026-11-25):
 *  - `campaignstatistics`: UNA llamada paginada trae todas las campañas con
 *    sus contadores (procesados, entregados, aperturas, clics, rebotes,
 *    bloqueados, spam, bajas). `statcounters` exige un SourceId por campaña,
 *    así que serían cientos de llamadas para lo mismo.
 *  - `campaignoverview`: el nombre interno de la campaña ("CONGRESO DIA 2"),
 *    que `campaignstatistics` no trae (solo el asunto).
 *  - `campaign` + `contactslist`: a qué lista de contactos se envió cada una.
 *    Ojo: `campaign` sin `FromTS` devuelve solo las más recientes.
 *  - `statistics/link-click`: clics por enlace. Es una llamada por campaña,
 *    así que se limita a las enviadas en los últimos ENLACES_DIAS días y se
 *    lanza en lotes concurrentes.
 *
 * Los contadores de aperturas/clics son de MENSAJES únicos (un contacto que
 * abre 5 veces cuenta 1), igual que las tasas que muestra Mailjet en
 * "Mis campañas". No se guarda ningún dato de contactos (correos, nombres).
 */
class MailjetService implements DataSourceInterface
{
    private const BASE_URL = 'https://api.mailjet.com/v3/REST/';

    /** Máximo de filas por página que acepta la API v3. */
    private const PAGE_SIZE = 1000;

    /** Solo se piden clics por enlace de las campañas enviadas en estos últimos días. */
    private const ENLACES_DIAS = 90;

    /** Detalle de campaña: horas de evolución por hora tras el envío (Mailjet admite ~4 días como máximo). */
    private const HORAS_DETALLE = 72;

    /** Detalle de campaña: días de evolución diaria tras el envío. */
    private const DIAS_DETALLE = 30;

    /** Peticiones concurrentes por lote al pedir los clics por enlace. */
    private const LOTE_ENLACES = 10;

    /**
     * Zona horaria del negocio: Mailjet devuelve las fechas en UTC y la app
     * corre en UTC, pero su interfaz (y la gente) piensa en hora de Bogotá —
     * una campaña de las 7:40 p. m. caería en el día siguiente si no.
     */
    private const ZONA = 'America/Bogota';

    public function sourceName(): string
    {
        return 'mailjet';
    }

    public function validateConfig(): bool
    {
        return filled(SourceCredentials::get('mailjet.api_key'))
            && filled(SourceCredentials::get('mailjet.secret_key'));
    }

    /**
     * Campañas enviadas dentro del rango (por fecha de envío), con nombre,
     * lista y contadores, más los clics por enlace de las recientes.
     * Nunca lanza excepción hacia afuera: lo esencial (las estadísticas)
     * falla la fuente completa; lo accesorio (nombres, listas, enlaces) solo
     * deja un aviso en `avisos`.
     */
    public function extract(string $startDate, string $endDate): array
    {
        $base = [
            'source' => $this->sourceName(),
            'extracted_at' => now()->toIso8601String(),
            'period' => ['start' => $startDate, 'end' => $endDate],
        ];

        if (! $this->validateConfig()) {
            return array_merge($base, [
                'status' => 'error',
                'error_message' => 'MAILJET_API_KEY_PUBLIC o MAILJET_API_KEY_SECRET no configurados.',
                'data' => [],
            ]);
        }

        try {
            $avisos = [];
            $campanas = $this->getCampaignStatistics($startDate, $endDate);

            $titulos = $this->safe('nombres', $avisos, fn () => $this->getCampaignTitles());
            $listas = $this->safe('listas', $avisos, fn () => $this->getCampaignLists($startDate));

            $campanas = array_map(fn (array $c) => array_merge($c, [
                'titulo' => $titulos[$c['id']] ?? $c['asunto'],
                'lista' => $listas[$c['id']] ?? null,
            ]), $campanas);

            $enlaces = $this->safe('enlaces', $avisos, fn () => $this->getLinkClicks($campanas, $endDate));

            if ($campanas === []) {
                $avisos['campanas'] = 'Mailjet no devolvió campañas enviadas en el rango. Si en Mailjet sí las ves, revisa que las claves sean de la Cuenta principal y no de una subcuenta.';
            }

            return array_merge($base, [
                'status' => 'ok',
                'error_message' => null,
                'data' => [
                    'campanas' => $campanas,
                    'enlaces' => $enlaces,
                    'avisos' => $avisos,
                ],
            ]);
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->error('MailjetService::extract falló', ['message' => $message]);

            return array_merge($base, [
                'status' => 'error',
                'error_message' => $this->isAuthError($e)
                    ? 'Mailjet rechazó las claves (401). Revisa la API Key y la Secret Key de la Cuenta principal.'
                    : $message,
                'data' => [],
            ]);
        }
    }

    /**
     * Contadores de cada campaña enviada (ProcessedCount > 0) cuya fecha de
     * envío, en hora de Bogotá, cae dentro de [$startDate, $endDate].
     * `campaignstatistics` no filtra por fecha en el servidor: se trae todo
     * y se filtra aquí (son cientos de filas, no miles).
     *
     * @return list<array<string, mixed>>
     */
    public function getCampaignStatistics(string $startDate, string $endDate): array
    {
        $campanas = [];

        foreach ($this->getAll('campaignstatistics') as $row) {
            if ((int) ($row['ProcessedCount'] ?? 0) === 0 || empty($row['CampaignSendStartAt'])) {
                continue;
            }

            $envio = Carbon::parse($row['CampaignSendStartAt'])->setTimezone(self::ZONA);
            $fecha = $envio->toDateString();

            if ($fecha < $startDate || $fecha > $endDate) {
                continue;
            }

            $campanas[] = [
                'id' => (string) $row['CampaignID'],
                'asunto' => (string) ($row['CampaignSubject'] ?? ''),
                'fecha' => $fecha,
                'fecha_envio' => $envio->format('Y-m-d H:i'),
                'procesados' => (int) ($row['ProcessedCount'] ?? 0),
                'entregados' => (int) ($row['DeliveredCount'] ?? 0),
                'abiertos' => (int) ($row['OpenedCount'] ?? 0),
                'clics' => (int) ($row['ClickedCount'] ?? 0),
                'rebotes' => (int) ($row['BouncedCount'] ?? 0),
                'rebotes_duros' => (int) ($row['HardBouncedCount'] ?? 0),
                'rebotes_suaves' => (int) ($row['SoftBouncedCount'] ?? 0),
                'bloqueados' => (int) ($row['BlockedCount'] ?? 0),
                'spam' => (int) ($row['SpamComplaintCount'] ?? 0),
                'bajas' => (int) ($row['UnsubscribedCount'] ?? 0),
            ];
        }

        usort($campanas, fn (array $a, array $b) => strcmp($b['fecha_envio'], $a['fecha_envio']));

        return $campanas;
    }

    /**
     * Nombre interno de cada campaña (el "Nombre" de "Mis campañas"),
     * indexado por id de campaña. `campaignoverview` mezcla campañas
     * enviadas (IDType=Campaign) con borradores (IDType=NL): solo interesan
     * las primeras.
     *
     * @return array<string, string>
     */
    public function getCampaignTitles(): array
    {
        $titulos = [];

        foreach ($this->getAll('campaignoverview') as $row) {
            if (($row['IDType'] ?? '') === 'Campaign' && filled($row['Title'] ?? null)) {
                $titulos[(string) $row['ID']] = (string) $row['Title'];
            }
        }

        return $titulos;
    }

    /**
     * Nombre de la lista de contactos a la que se envió cada campaña,
     * indexado por id de campaña. Las campañas enviadas a un segmento o sin
     * lista quedan fuera (la vista las muestra como "Sin lista").
     *
     * @return array<string, string>
     */
    public function getCampaignLists(string $startDate): array
    {
        $nombres = [];
        foreach ($this->getAll('contactslist') as $lista) {
            $nombres[(string) $lista['ID']] = (string) ($lista['Name'] ?? '');
        }

        $listas = [];
        $desde = Carbon::parse($startDate, self::ZONA)->startOfDay()->utc()->toIso8601String();

        foreach ($this->getAll('campaign', ['FromTS' => $desde]) as $campana) {
            $listId = (string) ($campana['ListID'] ?? '');

            if ($listId !== '' && filled($nombres[$listId] ?? null)) {
                $listas[(string) $campana['ID']] = $nombres[$listId];
            }
        }

        return $listas;
    }

    /**
     * Detalle de UNA campaña, para Mailjet/Campana (se pide al abrirla, no en
     * el refresh: serían varias llamadas por cada una de cientos de campañas).
     * Cada parte es independiente: si una falla queda vacía con su motivo en
     * `avisos`, sin tumbar el resto.
     *
     * Evolución en el tiempo con `statcounters` (CounterTiming=Event: cuenta
     * cada apertura/clic en la hora o día en que OCURRIÓ, no en el del envío).
     * Se usan `MessageOpenedCount`/`MessageClickedCount` (personas únicas: la
     * primera apertura de cada una), no los `Event*` que suman repeticiones.
     * Límites verificados en vivo: por hora Mailjet acepta ventanas de hasta
     * ~4 días (se piden las primeras HORAS_DETALLE), por día hasta 90; y para
     * campañas viejas ya no guarda la serie (devuelve vacío).
     *
     * @return array{remitente: ?string, web_url: ?string, html: ?string, por_hora: list<array<string, mixed>>, por_dia: list<array<string, mixed>>, enlaces: list<array<string, mixed>>, avisos: array<string, string>}
     */
    public function getCampaignDetail(string $campaignId): array
    {
        $avisos = [];
        $campana = $this->request()->get(self::BASE_URL."campaign/{$campaignId}")->throw()->json('Data.0', []);
        $envio = filled($campana['SendStartAt'] ?? null) ? Carbon::parse($campana['SendStartAt'])->startOfHour() : null;
        $borrador = (string) ($campana['NewsLetterID'] ?? '');

        $serie = function (string $resolucion, int $horas) use ($campaignId, $envio): array {
            if ($envio === null) {
                return [];
            }

            return collect($this->getAll('statcounters', [
                'CounterSource' => 'Campaign', 'CounterTiming' => 'Event', 'CounterResolution' => $resolucion,
                'SourceId' => $campaignId,
                'FromTS' => $envio->toIso8601String(),
                'ToTS' => $envio->copy()->addHours($horas)->toIso8601String(),
            ]))->map(fn (array $f) => [
                'momento' => Carbon::parse($f['Timeslice'])->setTimezone(self::ZONA)->format('Y-m-d H:i'),
                'abiertos' => (int) ($f['MessageOpenedCount'] ?? 0),
                'clics' => (int) ($f['MessageClickedCount'] ?? 0),
            ])->sortBy('momento')->values()->all();
        };

        $draft = $this->safe('borrador', $avisos, fn () => $borrador === ''
            ? []
            : (array) $this->request()->get(self::BASE_URL."campaigndraft/{$borrador}")->throw()->json('Data.0', []));

        $contenido = $this->safe('contenido', $avisos, fn () => $borrador === ''
            ? []
            : (array) $this->request()->get(self::BASE_URL."campaigndraft/{$borrador}/detailcontent")->throw()->json('Data.0', []));

        return [
            'remitente' => $campana['FromName'] ?? ($draft['SenderName'] ?? null),
            // Solo http(s): se pinta como enlace en la UI.
            'web_url' => preg_match('#^https?://#i', (string) ($draft['Url'] ?? '')) ? (string) $draft['Url'] : null,
            'html' => filled($contenido['Html-part'] ?? null) ? (string) $contenido['Html-part'] : null,
            'por_hora' => $this->safe('por_hora', $avisos, fn () => $serie('Hour', self::HORAS_DETALLE)),
            'por_dia' => $this->safe('por_dia', $avisos, fn () => $serie('Day', self::DIAS_DETALLE * 24)),
            'enlaces' => $this->safe('enlaces', $avisos, fn () => collect(
                $this->request()->get(self::BASE_URL.'statistics/link-click', ['CampaignId' => $campaignId])->throw()->json('Data', [])
            )->map(fn (array $f) => [
                'url' => (string) ($f['URL'] ?? ''),
                'posicion' => (int) ($f['PositionIndex'] ?? 0),
                'clics_unicos' => (int) ($f['ClickedMessagesCount'] ?? 0),
                'clics_totales' => (int) ($f['ClickedEventsCount'] ?? 0),
            ])->sortByDesc('clics_unicos')->values()->all()),
            'avisos' => $avisos,
        ];
    }

    /**
     * Clics por enlace de las campañas enviadas en los últimos ENLACES_DIAS
     * días antes de $endDate. Una llamada por campaña, en lotes concurrentes
     * de LOTE_ENLACES. Una campaña cuyo pedido falle se omite (no tumba el
     * resto); si fallan todas, se lanza para que quede el aviso.
     *
     * @param  list<array<string, mixed>>  $campanas
     * @return list<array{campana_id: string, url: string, clics_unicos: int, clics_totales: int}>
     */
    public function getLinkClicks(array $campanas, string $endDate): array
    {
        $corte = Carbon::parse($endDate)->subDays(self::ENLACES_DIAS)->toDateString();
        $ids = collect($campanas)
            ->filter(fn (array $c) => $c['fecha'] >= $corte && $c['clics'] > 0)
            ->pluck('id')
            ->values();

        $enlaces = [];
        $fallidas = 0;

        foreach ($ids->chunk(self::LOTE_ENLACES) as $lote) {
            $respuestas = Http::pool(fn (Pool $pool) => $lote->map(
                fn (string $id) => $pool->as($id)
                    ->withBasicAuth((string) SourceCredentials::get('mailjet.api_key'), (string) SourceCredentials::get('mailjet.secret_key'))
                    ->acceptJson()
                    ->timeout(30)
                    ->get(self::BASE_URL.'statistics/link-click', ['CampaignId' => $id])
            )->all());

            foreach ($respuestas as $id => $respuesta) {
                if (! $respuesta instanceof Response || $respuesta->failed()) {
                    $fallidas++;

                    continue;
                }

                foreach ($respuesta->json('Data', []) as $fila) {
                    if ((int) ($fila['ClickedMessagesCount'] ?? 0) === 0 || blank($fila['URL'] ?? null)) {
                        continue;
                    }

                    $enlaces[] = [
                        'campana_id' => (string) $id,
                        'url' => (string) $fila['URL'],
                        'clics_unicos' => (int) $fila['ClickedMessagesCount'],
                        'clics_totales' => (int) ($fila['ClickedEventsCount'] ?? 0),
                    ];
                }
            }
        }

        if ($ids->isNotEmpty() && $fallidas === $ids->count()) {
            throw new RuntimeException("Fallaron las {$fallidas} consultas de clics por enlace.");
        }

        return $enlaces;
    }

    /**
     * Todas las filas de un recurso REST, paginando con Limit/Offset hasta
     * que una página venga incompleta.
     *
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function getAll(string $recurso, array $params = []): array
    {
        $filas = [];
        $offset = 0;

        do {
            $pagina = $this->request()
                ->get(self::BASE_URL.$recurso, array_merge($params, ['Limit' => self::PAGE_SIZE, 'Offset' => $offset]))
                ->throw()
                ->json('Data', []);

            array_push($filas, ...$pagina);
            $offset += self::PAGE_SIZE;
        } while (count($pagina) === self::PAGE_SIZE);

        return $filas;
    }

    private function request(): PendingRequest
    {
        return Http::withBasicAuth(
            (string) SourceCredentials::get('mailjet.api_key'),
            (string) SourceCredentials::get('mailjet.secret_key'),
        )
            ->acceptJson()
            ->timeout(30)
            ->retry(3, 200, throw: false);
    }

    /**
     * Ejecuta una consulta accesoria; si falla, deja el motivo en $avisos y
     * devuelve un arreglo vacío en vez de tumbar toda la fuente.
     *
     * @param  array<string, string>  $avisos
     */
    private function safe(string $clave, array &$avisos, callable $consulta): array
    {
        try {
            return $consulta();
        } catch (Throwable $e) {
            $message = SecretMasker::mask($e->getMessage());
            Log::channel('sources')->warning("MailjetService: falló la consulta de {$clave}", ['message' => $message]);
            $avisos[$clave] = $message;

            return [];
        }
    }

    private function isAuthError(Throwable $e): bool
    {
        return $e instanceof RequestException && $e->response->status() === 401;
    }
}
