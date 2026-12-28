<?php

declare(strict_types=1);

use App\Domain\Publications\PayRecord;
use App\Domain\Publications\PayScope;
use App\Domain\Publications\ProtectedMedian;
use App\Domain\Publications\Statistics;

/** Build a sorted, already screened series from [count, amount] runs. */
function protectedPayRows(array $runs, array $dimensions = [], string $prefix = 's', string $country = 'BE', string $metric = 'gross_month'): array
{
    $rows = [];
    foreach ($runs as [$count, $amount]) {
        for ($i = 0; $i < $count; $i++) {
            $id = $prefix.count($rows);
            $rows[$id] = new PayRecord($id, 'o-'.$id, 'r-'.$id, $country, 'employee',
                $dimensions + ['sector' => 'technology'], [$metric => (string) $amount]);
        }
    }

    return $rows;
}

function assessProtectedSector(ProtectedMedian $guard, array $rows, ?array $population = null): ?array
{
    return $guard->assess(new PayScope('BE', 'employee', 'gross_month', 0, false, $population ?? $rows), ['sector' => 'technology'], $rows);
}

function nextProtectedSnapshot(ProtectedMedian $guard): ProtectedMedian
{
    [$update] = $guard->updates();

    return new ProtectedMedian([$update['selection'] => (object) $update]);
}

it('limits ranges to a single approved axis of the screened rolling employee gross series', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]]);
    $guard = new ProtectedMedian;
    $sector = ['sector' => 'technology'];
    foreach ([
        [[], 'employee', 'gross_month', 0, false],
        [['notes' => 'private'], 'employee', 'gross_month', 0, false],
        [$sector + ['age_years' => 'y28'], 'employee', 'gross_month', 0, false],
        [$sector, 'employee', 'gross_month', 2026, false],
        [$sector, 'employee', 'gross_month', 0, true],
        [$sector, 'student', 'gross_month', 0, false],
        [$sector, 'employee', 'gross_fte_month', 0, false],
        [$sector, 'employee', 'net_month', 0, false],
        [$sector, 'employee', 'tc_year', 0, false],
    ] as [$facets, $track, $metric, $year, $inclusive]) {
        expect($guard->assess(new PayScope('BE', $track, $metric, $year, $inclusive, $rows), $facets, $rows))->toBeNull();
    }
    expect($guard->updates())->toBe([])
        ->and(assessProtectedSector($guard, $rows))->toBe(['median_band' => [3900, 4100], 'sample' => '50+'] + Statistics::EMPTY);
});

it('requires support, pay diversity and a useful relative width after allowing nine changes', function (array $runs, bool $eligible) {
    $guard = new ProtectedMedian;
    expect(assessProtectedSector($guard, protectedPayRows($runs)) !== null)->toBe($eligible)
        ->and($guard->updates())->toHaveCount((int) $eligible);
})->with([
    '58 screened observations' => [[[15, 3000], [28, 4000], [15, 5000]], false],
    '59 screened observations' => [[[15, 3000], [29, 4000], [15, 5000]], true],
    'three amounts but only two distinct bins' => [[[20, 3000], [30, 4000], [30, 4001]], false],
    'nine outside the top two bins' => [[[9, 3000], [51, 4000], [40, 5000]], false],
    'ten outside the top two bins' => [[[10, 3000], [50, 4000], [40, 5000]], true],
    '80 percent after nine substitutions' => [[[14, 3000], [71, 4000], [15, 5000]], true],
    '81 percent after nine substitutions' => [[[14, 3000], [72, 4000], [14, 5000]], false],
    'radius exactly a quarter of median' => [[[20, 100], [40, 400], [20, 650]], true],
    'radius over a quarter of median' => [[[20, 100], [40, '399.999999'], [20, 650]], false],
    'no narrow enough grid covers both ranks' => [[[20, 500], [10, 2500], [10, 6500], [20, 10000]], false],
]);

it('blocks a tiny national complement even when the selected rows are numerous', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]]);
    foreach ([0, 1, 9, 10] as $n) {
        $scope = $rows + protectedPayRows([[$n, 5000]], ['sector' => 'manufacturing'], 'others');
        expect(assessProtectedSector(new ProtectedMedian, $rows, $scope) !== null)->toBe(in_array($n, [0, 10], true));
    }
});

it('checks the immediate parent even with many unrelated national observations', function (string $facet, string $parent) {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]], [$facet => 'selected', $parent => 'here']);
    $others = protectedPayRows([[20, 5100]], [$parent => 'away'], 'others');
    foreach ([0, 1, 9, 10] as $n) {
        $neighbours = protectedPayRows([[$n, 5000]], [$facet => 'nearby', $parent => 'here'], 'near');
        $scope = new PayScope('BE', 'employee', 'gross_month', 0, false, $rows + $neighbours + $others);
        expect((new ProtectedMedian)->assess($scope, [$facet => 'selected'], $rows) !== null)->toBe(in_array($n, [0, 10], true));
    }
})->with([
    ['age_years', 'age'], ['experience_years', 'experience'], ['role', 'family'],
    ['city', 'province'], ['city', 'region'], ['province', 'region'],
]);

it('rounds decimal ties in local units and covers the two outer supported ranks inclusively', function (string $country, string $metric, array $runs, array $expected) {
    $rows = protectedPayRows($runs, country: $country, metric: $metric);
    $scope = new PayScope($country, 'employee', $metric, 0, false, $rows);
    expect((new ProtectedMedian)->assess($scope, ['sector' => 'technology'], $rows)['median_band'])->toBe($expected);
})->with([
    'exact endpoints' => ['BE', 'gross_month', [[30, 3000], [1, 3900], [18, 4000], [1, 4100], [30, 5000]], [3900, 4100]],
    'one micro below' => ['BE', 'gross_month', [[30, 3000], [1, '3899.999999'], [18, 4000], [1, 4100], [30, 5000]], [3800, 4200]],
    'one micro above' => ['BE', 'gross_month', [[30, 3000], [1, 3900], [18, 4000], [1, '4100.000001'], [30, 5000]], [3800, 4200]],
    'just below midpoint' => ['BE', 'gross_month', [[20, 3000], [40, '4049.999999'], [20, 5000]], [3900, 4100]],
    'interpolated tie' => ['BE', 'gross_month', [[20, 3000], [20, '4049.999999'], [20, '4050.000001'], [20, 5000]], [4000, 4200]],
    'yearly scale' => ['BE', 'gross_year', [[20, 36000], [40, 48000], [20, 60000]], [47000, 49000]],
    'koruna scale' => ['CZ', 'gross_month', [[20, 70000], [40, 80000], [20, 90000]], [78000, 82000]],
]);

it('bounds both central order statistics under every mix of up to nine edits to a fixed screened series', function (int $n) {
    $values = array_map(fn (int $i) => (3000 + 35 * $i).'.000001', range(0, $n - 1));
    $rows = protectedPayRows(array_map(fn ($value) => [1, $value], $values));
    [$low, $high] = assessProtectedSector(new ProtectedMedian, $rows)['median_band'];
    for ($delete = 0; $delete <= 9; $delete++) {
        for ($insert = 0; $insert <= 9 - $delete; $insert++) {
            for ($replace = 0; $replace <= 9 - $delete - $insert; $replace++) {
                // Removing the highest values and adding the lowest gives the smallest possible median.
                // Reversing the extremes gives the largest. Replacements spend one edit, not two.
                $removed = $delete + $replace;
                $added = $insert + $replace;
                $min = array_merge(array_fill(0, $added, '0.000001'), array_slice($values, 0, $n - $removed));
                $max = array_merge(array_slice($values, $removed), array_fill(0, $added, '10000000'));
                expect(bccomp($min[intdiv(count($min) - 1, 2)], (string) $low, 6))->toBeGreaterThanOrEqual(0)
                    ->and(bccomp($max[intdiv(count($max), 2)], (string) $high, 6))->toBeLessThanOrEqual(0);
            }
        }
    }
})->with([59, 60, 101]);

it('counts additions and losses separately, never using both halves of a replacement to authorize a redraw', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]]);
    $first = new ProtectedMedian;
    expect(assessProtectedSector($first, $rows)['median_band'])->toBe([3900, 4100]);
    [$update] = $first->updates();
    $buckets = json_decode($update['buckets'], true, flags: JSON_THROW_ON_ERROR);
    expect(array_keys($update))->toEqualCanonicalizing(['selection', 'lower_amount', 'upper_amount', 'buckets'])
        ->and($buckets)->toHaveCount(64)
        ->and(array_sum($buckets))->toBe(80)
        ->and(max($buckets))->toBeGreaterThan(1);

    foreach ([9, 10] as $n) {
        $new = protectedPayRows([[$n, 4300]], prefix: 'new');
        $remaining = array_slice($rows, $n, null, true);
        foreach ([$rows + $new, $remaining] as $changed) {
            $next = nextProtectedSnapshot($first);
            $result = assessProtectedSector($next, $changed);
            expect($result['median_band'] ?? null)->toBe($n === 9 ? null : [3500, 4500])
                ->and($next->updates())->toHaveCount($n === 9 ? 0 : 1);
        }
        if ($n === 9) {
            $next = nextProtectedSnapshot($first);
            expect(assessProtectedSector($next, $remaining + $new))->toBeNull()
                ->and($next->updates())->toBe([]);
        }
    }
});

it('refreshes history on an unchanged displayed band and never advances it for a suppressed one', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]]);
    $first = new ProtectedMedian;
    $original = assessProtectedSector($first, $rows);
    $second = nextProtectedSnapshot($first);
    $more = array_slice($rows, 0, 50, true)
        + protectedPayRows([[10, 4000], [10, 4300]], prefix: 'new')
        + array_slice($rows, 50, null, true);
    expect(assessProtectedSector($second, $more))->toBe($original)
        ->and(array_sum(json_decode($second->updates()[0]['buckets'], true, flags: JSON_THROW_ON_ERROR)))->toBe(100);
    $next = nextProtectedSnapshot($second);
    $changed = $more + protectedPayRows([[2, 4300]], prefix: 'late');
    expect(assessProtectedSector($next, $changed))->toBeNull()
        ->and($next->updates())->toBe([])
        ->and(assessProtectedSector(nextProtectedSnapshot($first), $changed)['median_band'])->toBe([3500, 4500]);
});

it('treats a collision conservatively even when ten actual revisions changed', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]]);
    $first = new ProtectedMedian;
    assessProtectedSector($first, $rows);
    $remaining = array_slice($rows, 10, null, true);

    // Both proposals replace exactly the same ten low observations with high
    // observations. Only the revision identifiers differ between proposals.
    $colliding = $remaining + protectedPayRows([[10, 4300]], prefix: 'new');
    $distinct = $remaining + protectedPayRows([[10, 4300]], prefix: 'edited');
    $blocked = nextProtectedSnapshot($first);
    expect(assessProtectedSector(new ProtectedMedian, $colliding)['median_band'])->toBe([4000, 4400])
        ->and(assessProtectedSector($blocked, $colliding))->toBeNull()
        ->and($blocked->updates())->toBe([])
        ->and(assessProtectedSector(nextProtectedSnapshot($first), $distinct)['median_band'])->toBe([4000, 4400]);
});

it('rechecks the relative width limit before reusing a band that still covers both ranks', function () {
    $first = new ProtectedMedian;
    $original = protectedPayRows([[20, 100], [40, 400], [20, 650]]);
    expect(assessProtectedSector($first, $original)['median_band'])->toBe([300, 500]);
    $next = nextProtectedSnapshot($first);
    $changed = protectedPayRows([[20, 100], [40, '399.999999'], [20, 650]], prefix: 'later');
    expect(assessProtectedSector($next, $changed))->toBeNull()
        ->and($next->updates())->toBe([]);
});

it('separates range history by exact selection even for groups with identical members', function () {
    $rows = protectedPayRows([[20, 3000], [30, 4000], [30, 4300]], ['hours_band' => 'full_time']);
    $first = new ProtectedMedian;
    assessProtectedSector($first, $rows);
    $changed = $rows + protectedPayRows([[2, 4300]], ['hours_band' => 'full_time'], 'late');
    $next = nextProtectedSnapshot($first);
    $scope = new PayScope('BE', 'employee', 'gross_month', 0, false, $changed);
    expect(assessProtectedSector($next, $changed))->toBeNull()
        ->and($next->assess($scope, ['hours_band' => 'full_time'], $changed)['median_band'])->toBe([3500, 4500])
        ->and($next->updates())->toHaveCount(1)
        ->and($next->updates()[0]['selection'])->toBe('BE|employee|gross_month|0|0|hours_band=full_time');
});
