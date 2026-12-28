<?php

declare(strict_types=1);

use App\Domain\Publications\GroupProfile;
use App\Domain\Publications\PayRecord;

it('keeps both outcomes, support and both ends of a benefit rate within a fixed quarter', function (int $yes, int $known, ?array $expected) {
    expect(GroupProfile::range($yes, $known))->toBe($expected);
})->with([
    'no answers' => [0, 0, null],
    'too few people' => [36, 58, null],
    'dominant benefit' => [182, 200, null],
    'rare benefit' => [18, 200, null],
    'smallest supported yes' => [19, 200, [0, 25]],
    'smallest supported no' => [181, 200, [75, 100]],
    'lower endpoint hits the boundary' => [59, 200, [25, 50]],
    'upper endpoint hits the boundary' => [91, 200, null],
    'crosses a boundary' => [99, 200, null],
    'second quarter' => [37, 100, [25, 50]],
    'third quarter' => [62, 100, [50, 75]],
    'fourth quarter' => [85, 100, null],
    'well supported fourth quarter' => [170, 200, [75, 100]],
]);

it('protects the published quarter against any combination of nine responses added, removed or substituted', function () {
    $checked = 0;
    foreach ([59, 75, 102, 199, 227, 501] as $n) {
        for ($yes = 0; $yes <= $n; $yes++) {
            $range = GroupProfile::range($yes, $n);
            if ($range === null) {
                continue;
            }
            $checked++;
            for ($shift = -9; $shift <= 9; $shift++) {
                $known = $n + $shift;
                $swaps = 9 - abs($shift);
                foreach ([$yes + min(0, $shift) - $swaps, $yes + max(0, $shift) + $swaps] as $positive) {
                    if ($positive < 10 || $known - $positive < 10 || $known < 50 || 100 * $positive < $range[0] * $known || 100 * $positive >= $range[1] * $known) {
                        throw new RuntimeException('An allowed change crosses a disclosure boundary.');
                    }
                }
            }
        }
    }
    expect($checked)->toBeGreaterThan(300);
});

function profileMember(int $i, array $values = [], array $answers = []): PayRecord
{
    return new PayRecord('s'.$i, 'o'.$i, 'r'.$i, 'BE', 'employee', $values, ['gross_month' => '3800.00'], $answers);
}

it('counts only boolean answers per benefit, never silently converts a blank to no or downgrades a precise result', function () {
    $rows = [];
    for ($i = 0; $i < 200; $i++) {
        $rows[] = profileMember($i, [], [
            'insurance' => $i < 100 ? $i < 62 : null,
            'meal_vouchers' => $i < 125,
            'company_car' => $i < 50 ? $i < 20 : null,
            'pension' => null,
            'eco_vouchers' => $i < 90 ? true : null,
        ]);
    }
    expect(GroupProfile::benefitRanges($rows, ['meal_vouchers' => 65]))->toBe(['insurance' => [50, 75]])
        ->and(GroupProfile::benefitRanges(array_slice($rows, 0, 58), []))->toBe([]);
});

it('uses only complete ordered brackets with enough support even after changes to nine members', function () {
    $rows = [];
    for ($i = 0; $i < 40; $i++) {
        $rows[] = profileMember($i, [
            'age' => $i === 0 ? 'withheld' : '25_34',
            'experience' => $i < 10 ? '0_2' : ($i >= 30 ? '6_10' : '3_5'),
            'weekly_hours' => $i < 11 ? '35_37' : '40_plus',
            'telework_days' => $i === 39 ? null : 'd2',
            'seniority' => 'senior', 'sector' => 'finance', 'age_years' => 'y28',
        ]);
    }
    expect(GroupProfile::typical($rows))->toBe(['experience' => '3_5']);
    $rows = array_fill(0, 29, profileMember(1, ['telework_days' => 'd0', 'age' => '25_34']));
    expect(GroupProfile::typical($rows))->toBe(['age' => '25_34', 'telework_days' => 'd0'])
        ->and(GroupProfile::typical(array_slice($rows, 1)))->toBe([]);
});
