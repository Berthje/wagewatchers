<?php

declare(strict_types=1);

use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\Statistics;

it('interpolates exact decimals and withholds the four-value teaching example', function () {
    $values = ['2000', '3000', '4000', '8000'];
    expect(Statistics::percentile($values, 25))->toBe('2750.00000000')
        ->and(Statistics::percentile($values, 50))->toBe('3500.00000000')
        ->and(Statistics::percentile($values, 75))->toBe('5000.00000000')
        ->and(Statistics::percentile(['1.000001', '1.000002'], 25))->toBe('1.00000125')
        ->and(Statistics::summarise($values, 'gross_month'))->toBeNull();
});

it('rounds half up once at each metric’s display increment', function () {
    expect(Statistics::rounded('3024.99999999', '50'))->toBe(3000.0)
        ->and(Statistics::rounded('3025', '50'))->toBe(3050.0)
        ->and(Statistics::rounded('39250', '500'))->toBe(39500.0)
        ->and(Statistics::rounded('425', '10'))->toBe(430.0)
        ->and(Statistics::rounded('14.25', '0.5'))->toBe(14.5)
        ->and(Statistics::adoption(11, 40))->toBe(30)
        ->and(Statistics::adoption(13, 30))->toBe(45);

    foreach (ReleasePolicy::METRICS as $metrics) {
        foreach ($metrics as $metric) {
            expect((float) ReleasePolicy::increment($metric))->toBeGreaterThan(0);
        }
    }
});

it('limits statistics to the approved sample band', function (int $n, ?string $band) {
    $values = array_map(fn (int $i) => (string) (2000 + 100 * $i), range(1, $n));
    $summary = Statistics::summarise($values, 'gross_month');
    expect($summary['sample'] ?? null)->toBe($band)
        ->and(isset($summary['p50']))->toBe($n >= 10)
        ->and(isset($summary['p25'], $summary['p75']))->toBe($n >= 20)
        ->and(isset($summary['p10'], $summary['p90']))->toBe($n >= 50);
})->with([[9, null], [10, '10–19'], [19, '10–19'], [20, '20–49'], [49, '20–49'], [50, '50–99'], [250, '250–499']]);

it('requires three broad bins and limits concentration even in a large sample', function () {
    expect(Statistics::diverse(array_fill(0, 100, '3000'), '50'))->toBeFalse()
        ->and(Statistics::diverse([...array_fill(0, 19, '3000'), '2400', '4500'], '50'))->toBeFalse()
        ->and(Statistics::diverse([...array_fill(0, 8, '3000'), '2400', '4500'], '50'))->toBeTrue();
});
