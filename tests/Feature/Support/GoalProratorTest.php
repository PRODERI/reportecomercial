<?php

use App\Support\GoalProrator;

it('returns the full monthly goal for a whole month', function () {
    expect(GoalProrator::forRange(['2026-10' => 3100], '2026-10-01', '2026-10-31'))->toBe(3100.0);
});

it('prorates by day for partial months and sums across months', function () {
    // 15 de 31 días de octubre + 10 de 30 días de noviembre.
    $meta = GoalProrator::forRange(['2026-10' => 3100, '2026-11' => 3000], '2026-10-17', '2026-11-10');

    expect(round($meta, 2))->toBe(round(3100 * 15 / 31 + 3000 * 10 / 30, 2));
});

it('ignores months without a goal and empty ranges', function () {
    expect(GoalProrator::forRange([], '2026-10-01', '2026-10-31'))->toBe(0.0)
        ->and(GoalProrator::forRange(['2026-10' => 100], '', ''))->toBe(0.0);
});
