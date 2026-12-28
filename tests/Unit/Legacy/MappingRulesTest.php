<?php

declare(strict_types=1);

use App\Domain\Legacy\Conventions;
use App\Domain\Legacy\LegacyAliases;
use App\Domain\Legacy\LegacyFailure;
use App\Domain\Legacy\LegacyNumbers;
use App\Domain\Legacy\Parity;
use App\Domain\Legacy\RowProblem;

it('normalises Unicode and labels while retaining significant programming punctuation', function () {
    expect(LegacyAliases::fold("  Ｃ++\t /   C#   .NET "))->toBe('c++ / c# .net')
        ->and(LegacyAliases::country(' BELGIË '))->toBe('BE')
        ->and(LegacyAliases::country('Nederland'))->toBe('NL')
        ->and(LegacyAliases::role('PROCÉSOPERATOR with context'))->toBeNull()
        ->and(LegacyAliases::role("Software\t engineer"))->toBe('software_engineer')
        ->and(LegacyAliases::city('BE', 'flanders', 'Gand'))->toBe('ghent')
        ->and(LegacyAliases::city('BE', 'wallonia', 'Gand'))->toBeNull()
        ->and(LegacyAliases::city('NL', 'south_holland', "'s-Gravenhage"))->toBe('the_hague');
});

it('preserves bounded size bands only when the entire interval belongs to one target', function () {
    expect(LegacyAliases::size('10–49'))->toBe('10_49')
        ->and(LegacyAliases::size('249'))->toBe('50_249')
        ->and(LegacyAliases::size('1000+'))->toBe('1000_plus')
        ->and(LegacyAliases::size('100+'))->toBeNull()
        ->and(LegacyAliases::size('1–10'))->toBeNull();
});

it('recognises documented units while rejecting ambiguous quantities and free text', function () {
    expect(LegacyNumbers::commute('7,50 km', 'km'))->toBe(['commute_km' => '7.50'])
        ->and(LegacyNumbers::commute('7.50', 'km'))->toBe(['commute_km' => '7.50'])
        ->and(LegacyNumbers::commute('15 minutes', null))->toBe(['commute_minutes' => 15])
        ->and(LegacyNumbers::commute('0', 'minutes'))->toBe(['commute_minutes' => 0])
        ->and(LegacyNumbers::commute('1.500', 'km'))->toBeNull()
        ->and(LegacyNumbers::commute('15 km', 'minutes'))->toBeNull()
        ->and(LegacyNumbers::commute('15', null))->toBeNull()
        ->and(LegacyNumbers::commute('12 km, 23 minutes', null))->toBeNull()
        ->and(LegacyNumbers::commute('15.5 minutes', null))->toBeNull();
});

it('rounds numeric PostgreSQL text once and quarantines unrepresentable source amounts', function () {
    expect(LegacyNumbers::decimal('7.505', 'gross'))->toBe('7.51')
        ->and(LegacyNumbers::decimal('1.25e+4', 'gross'))->toBe('12500.00')
        ->and(LegacyNumbers::decimal('0', 'gross'))->toBe('0.00');
    foreach (['NaN', 'Infinity', '-1', '0', '1,000.00', '1.0e+999', '99.9 EUR'] as $bad) {
        expect(fn () => LegacyNumbers::decimal($bad, 'gross', true))->toThrow(RowProblem::class);
    }
});

it('computes exact private interpolated percentiles and sums by eligible source basis', function () {
    $values = Parity::distribution(['100.01', '100.00']);
    expect($values['p10'])->toBe('100.00')
        ->and($values['p25'])->toBe('100.00')
        ->and($values['p50'])->toBe('100.01')
        ->and($values['p75'])->toBe('100.01')
        ->and($values['p90'])->toBe('100.01')
        ->and($values['sum'])->toBe('200.01')
        ->and($values['bins']['100_999'])->toBe(2);
});

it('rejects unknown conventions, unverifiable dates and untyped benefit crosswalks', function () {
    foreach ([
        ['pretend_all_full_time' => true],
        ['versions' => [3 => ['reviewed_on' => '2027-01-01']]],
        ['versions' => ['all' => ['reviewed_on' => '2026-01-01']]],
        ['rows' => [1 => ['ownerToken' => 'forbidden']]],
        ['rows' => [1 => ['full_time_hours' => '1e100']]],
        ['benefits' => ['unreviewed' => ['component' => 'bonus']]],
    ] as $invalid) {
        expect(fn () => new Conventions($invalid, '2026-12-01'))->toThrow(LegacyFailure::class);
    }
});
