<?php

use App\Contracts\DataSourceInterface;
use App\Jobs\RefreshDataSourceJob;
use App\Models\DataSnapshot;
use App\Models\SourceRefresh;
use App\Support\DataSourceRegistry;

class WorkingDataSource implements DataSourceInterface
{
    public function extract(string $startDate, string $endDate): array
    {
        return [
            'source' => 'working',
            'extracted_at' => now()->toIso8601String(),
            'status' => 'ok',
            'error_message' => null,
            'data' => ['ok' => true],
        ];
    }

    public function validateConfig(): bool
    {
        return true;
    }

    public function sourceName(): string
    {
        return 'working';
    }
}

class BrokenDataSource implements DataSourceInterface
{
    public function extract(string $startDate, string $endDate): array
    {
        throw new RuntimeException('Fallo simulado de un contrato de fuente mal implementado.');
    }

    public function validateConfig(): bool
    {
        return true;
    }

    public function sourceName(): string
    {
        return 'broken';
    }
}

beforeEach(function () {
    config([
        'sources' => [
            'working' => ['enabled' => true, 'service' => WorkingDataSource::class, 'refresh_schedule' => '06:00'],
            'broken' => ['enabled' => true, 'service' => BrokenDataSource::class, 'refresh_schedule' => '06:00'],
        ],
    ]);
});

it('persists an ok snapshot when extract succeeds', function () {
    (new RefreshDataSourceJob('working', '2026-01-01', '2026-01-31'))->handle(app(DataSourceRegistry::class));

    $snapshot = DataSnapshot::latestForSource('working')->first();

    expect($snapshot)->not->toBeNull();
    expect($snapshot->status)->toBe('ok');
    expect($snapshot->payload)->toBe(['ok' => true]);
});

it('persists an error snapshot instead of throwing when the source contract is violated', function () {
    (new RefreshDataSourceJob('broken', '2026-01-01', '2026-01-31'))->handle(app(DataSourceRegistry::class));

    $snapshot = DataSnapshot::latestForSource('broken')->first();

    expect($snapshot)->not->toBeNull();
    expect($snapshot->status)->toBe('error');
    expect($snapshot->error_message)->toContain('Fallo simulado');
});

it('does nothing when the source is not active in config', function () {
    (new RefreshDataSourceJob('does_not_exist', '2026-01-01', '2026-01-31'))->handle(app(DataSourceRegistry::class));

    expect(DataSnapshot::where('source', 'does_not_exist')->count())->toBe(0);
});

function filaSeguimiento(string $source): SourceRefresh
{
    return SourceRefresh::create(['source' => $source, 'origen' => 'manual', 'status' => 'pendiente', 'queued_at' => now()]);
}

it('marks its tracking row as ok with start and finish times', function () {
    $fila = filaSeguimiento('working');

    (new RefreshDataSourceJob('working', '2026-01-01', '2026-01-31', $fila->id))->handle(app(DataSourceRegistry::class));

    $fila->refresh();
    expect($fila->status)->toBe('ok')
        ->and($fila->started_at)->not->toBeNull()
        ->and($fila->finished_at)->not->toBeNull()
        ->and($fila->error_message)->toBeNull();
});

it('marks its tracking row as error with the reason when the source fails', function () {
    $fila = filaSeguimiento('broken');

    (new RefreshDataSourceJob('broken', '2026-01-01', '2026-01-31', $fila->id))->handle(app(DataSourceRegistry::class));

    expect($fila->refresh()->status)->toBe('error')
        ->and($fila->error_message)->toContain('Fallo simulado');
});

it('closes its tracking row when the worker kills the job', function () {
    $fila = filaSeguimiento('working');

    (new RefreshDataSourceJob('working', '2026-01-01', '2026-01-31', $fila->id))->failed(new RuntimeException('timed out'));

    expect($fila->refresh()->status)->toBe('error')
        ->and($fila->error_message)->toContain('El trabajo no terminó')
        ->and($fila->finished_at)->not->toBeNull();
});
