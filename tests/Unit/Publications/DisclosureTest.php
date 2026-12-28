<?php

declare(strict_types=1);

use App\Domain\Publications\DisclosurePartition;

function releasedSeries(int $first, int $last, string $revision = 'A'): array
{
    $members = [];
    foreach (range($first, $last) as $index) {
        $members["s$index"] = "$revision-$index";
    }

    return $members;
}

it('blocks complements and deeper residuals although the individual cuts are large', function () {
    $ledger = new DisclosurePartition;
    expect($ledger->admit(releasedSeries(1, 32)))->toBeTrue()
        ->and($ledger->admit(releasedSeries(1, 29)))->toBeFalse()
        ->and($ledger->admit(releasedSeries(1, 16)))->toBeTrue()
        ->and($ledger->admit(releasedSeries(9, 24)))->toBeFalse()
        ->and($ledger->admit(releasedSeries(17, 32)))->toBeTrue()
        ->and($ledger->admit(releasedSeries(1, 33)))->toBeFalse()
        ->and($ledger->admit(releasedSeries(1, 42)))->toBeTrue();
});

it('atomically tests a benefit, its negative answers and skips', function () {
    $ledger = new DisclosurePartition;
    $ledger->admit(releasedSeries(1, 40));
    expect($ledger->admit(releasedSeries(1, 37), releasedSeries(1, 17)))->toBeFalse()
        ->and($ledger->admit(releasedSeries(1, 30), releasedSeries(1, 9)))->toBeFalse()
        ->and($ledger->classes())->toHaveCount(1)
        ->and($ledger->admit(releasedSeries(1, 30), releasedSeries(1, 10)))->toBeTrue()
        ->and($ledger->classes())->toHaveCount(3);
});

it('retains erased members only in historical sizes and catches single additions and corrections', function () {
    $ledger = new DisclosurePartition;
    $ledger->admit(releasedSeries(1, 60));
    $groups = $versions = [];
    foreach ($ledger->memberships() as $row) {
        $groups[$row['series_id']] = $row['group_id'];
        $versions[$row['series_id']] = json_decode($row['versions'], true);
    }
    $next = new DisclosurePartition($ledger->classes(), $groups, $versions);
    expect($next->admit(releasedSeries(1, 61)))->toBeFalse()
        ->and($next->admit(releasedSeries(1, 1, 'B') + releasedSeries(2, 60)))->toBeFalse()
        ->and($next->admit(releasedSeries(1, 10, 'B') + releasedSeries(11, 60)))->toBeTrue()
        ->and($next->admit(releasedSeries(1, 60)))->toBeTrue();

    unset($groups['s5'], $versions['s5']);
    $afterErasure = new DisclosurePartition($ledger->classes(), $groups, $versions);
    expect($afterErasure->admit(releasedSeries(1, 4) + releasedSeries(6, 60)))->toBeFalse()
        ->and($afterErasure->admit(releasedSeries(11, 60)))->toBeTrue();
});
