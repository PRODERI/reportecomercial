<?php

use App\Contracts\DataSourceInterface;
use App\Models\DataSnapshot;
use App\Support\DataSourceRegistry;

class DummyDataSource implements DataSourceInterface
{
    public function extract(string $startDate, string $endDate): array
    {
        return [
            'source' => $this->sourceName(),
            'extracted_at' => now()->toIso8601String(),
            'period' => ['start' => $startDate, 'end' => $endDate],
            'status' => 'ok',
            'error_message' => null,
            'data' => ['foo' => 'bar'],
        ];
    }

    public function validateConfig(): bool
    {
        return true;
    }

    public function sourceName(): string
    {
        return 'dummy';
    }
}

beforeEach(function () {
    config([
        'sources' => [
            'dummy' => [
                'enabled' => true,
                'service' => DummyDataSource::class,
                'refresh_schedule' => '06:00',
            ],
            'dummy_disabled' => [
                'enabled' => false,
                'service' => DummyDataSource::class,
                'refresh_schedule' => '06:00',
            ],
        ],
    ]);
});

it('resolves only enabled sources dynamically', function () {
    $registry = new DataSourceRegistry;

    $active = $registry->getActiveSources();

    expect($active)->toHaveCount(1);
    expect($active->first())->toBeInstanceOf(DummyDataSource::class);
});

it('excludes a disabled source without touching any other code', function () {
    $registry = new DataSourceRegistry;

    expect($registry->getSource('dummy_disabled'))->toBeNull();
    expect($registry->getSource('dummy'))->toBeInstanceOf(DummyDataSource::class);
});

it('persists and retrieves the latest snapshot per source', function () {
    $source = new DummyDataSource;
    $result = $source->extract('2026-01-01', '2026-01-31');

    DataSnapshot::create([
        'source' => $result['source'],
        'extracted_at' => now()->subDay(),
        'status' => $result['status'],
        'error_message' => $result['error_message'],
        'payload' => $result['data'],
    ]);

    $latest = DataSnapshot::create([
        'source' => $result['source'],
        'extracted_at' => now(),
        'status' => $result['status'],
        'error_message' => $result['error_message'],
        'payload' => $result['data'],
    ]);

    $retrieved = DataSnapshot::latestForSource('dummy')->first();

    expect($retrieved->id)->toBe($latest->id);
    expect($retrieved->payload)->toBe(['foo' => 'bar']);
});
