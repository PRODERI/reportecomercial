<?php

namespace App\Models;

use App\Jobs\RefreshDataSourceJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una actualización de UNA fuente (una fila por fuente y por refresh).
 *
 * Existe para que el estado "actualizando" viva en la base de datos y no en
 * un componente: así el aviso de progreso sobrevive a la navegación entre
 * páginas (wire:navigate vuelve a montar el layout) y la pantalla de
 * Administración → Cola puede mostrar qué está en cola, qué terminó y qué
 * falló, sin acoplarse a la tabla interna `jobs` de Laravel.
 *
 * Ciclo de vida: `pendiente` al encolarse (despachar()), `en_proceso` cuando
 * el worker toma el job, y `ok`/`error` según el snapshot resultante (ver
 * RefreshDataSourceJob). Si el worker muere a mitad de camino la fila queda
 * colgada: por eso `scopeActivas()` ignora las que superan los límites de
 * tiempo, para que el aviso no se quede pegado para siempre.
 */
class SourceRefresh extends Model
{
    public const PENDIENTE = 'pendiente';

    public const EN_PROCESO = 'en_proceso';

    public const OK = 'ok';

    public const ERROR = 'error';

    /** Una fila en cola más tiempo que esto se da por abandonada (worker caído o reiniciado). */
    public const MAX_MINUTOS_EN_COLA = 30;

    /** Una fila en proceso más tiempo que esto también (el job tiene timeout de 10 min). */
    public const MAX_MINUTOS_EN_PROCESO = 15;

    protected $fillable = ['source', 'origen', 'user_id', 'status', 'error_message', 'queued_at', 'started_at', 'finished_at'];

    protected $casts = [
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /** Registra la fila y encola el job que la va a ir actualizando. */
    public static function despachar(string $source, string $from, string $to, string $origen, ?int $userId = null): self
    {
        $refresh = self::create([
            'source' => $source,
            'origen' => $origen,
            'user_id' => $userId,
            'status' => self::PENDIENTE,
            'queued_at' => now(),
        ]);

        RefreshDataSourceJob::dispatch($source, $from, $to, $refresh->id);

        return $refresh;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** En cola o en proceso, descartando las colgadas (ver MAX_MINUTOS_*). */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $p) => $p->where('status', self::PENDIENTE)->where('queued_at', '>=', now()->subMinutes(self::MAX_MINUTOS_EN_COLA)))
            ->orWhere(fn (Builder $p) => $p->where('status', self::EN_PROCESO)->where('started_at', '>=', now()->subMinutes(self::MAX_MINUTOS_EN_PROCESO))));
    }

    /** ¿Quedó en cola/proceso más allá del límite? (worker caído o job abandonado). */
    public function estaColgada(): bool
    {
        return match ($this->status) {
            self::PENDIENTE => $this->queued_at->lt(now()->subMinutes(self::MAX_MINUTOS_EN_COLA)),
            self::EN_PROCESO => $this->started_at?->lt(now()->subMinutes(self::MAX_MINUTOS_EN_PROCESO)) ?? true,
            default => false,
        };
    }

    /** Segundos que tardó (o lleva) en proceso; null si aún no empezó. */
    public function duracionSegundos(): ?int
    {
        if ($this->started_at === null) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->finished_at ?? now());
    }

    public function marcarEnProceso(): void
    {
        $this->update(['status' => self::EN_PROCESO, 'started_at' => now()]);
    }

    public function marcarTerminada(string $status, ?string $error = null): void
    {
        $this->update([
            'status' => $status === self::OK ? self::OK : self::ERROR,
            'error_message' => $error,
            'started_at' => $this->started_at ?? now(),
            'finished_at' => now(),
        ]);
    }
}
