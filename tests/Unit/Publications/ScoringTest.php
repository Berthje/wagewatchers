<?php

declare(strict_types=1);

use App\Domain\Publications\OutlierScorer;
use App\Domain\Publications\PayRecord;
use App\Domain\Publications\PeerDistribution;

function syntheticPay(int $id, string $pay, array $extras = [], array $facets = [], string $country = 'BE', string $track = 'employee'): PayRecord
{
    return new PayRecord("s$id", "o$id", "v$id", $country, $track, $facets + [
        'role' => 'process_operator', 'family' => 'operations', 'experience' => '3_5', 'hours_band' => 'full_time',
    ], $extras + ['gross_month' => $pay], []);
}

it('matches brute force re-sorts after leaving out every peer, including ties', function () {
    $median = function (array $values): float {
        sort($values, SORT_NUMERIC);
        $n = count($values);

        return ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2;
    };
    foreach ([31, 32, 81, 100] as $n) {
        $logs = [];
        for ($i = 1; $i <= $n; $i++) {
            $logs["s$i"] = log(1800 + ($i * 13 % 41) * 100);
        }
        $distribution = new PeerDistribution($logs);
        foreach ($logs as $id => $log) {
            $others = $logs;
            unset($others[$id]);
            $m = $median($others);
            $mad = $median(array_map(fn ($value) => abs($value - $m), $others));
            $score = $distribution->fit($id, exp($log), 'test');
            expect($score->peers)->toBe($n - 1)
                ->and($score->median)->toEqualWithDelta($m, 1e-12)
                ->and($score->spread)->toEqualWithDelta($mad, 1e-12)
                ->and($score->z)->toEqualWithDelta(0.67448975 * ($log - $m) / $mad, 1e-10);
        }
    }
});

it('requires thirty others, observes the resolution floor and never logs zero', function () {
    $peers = array_map(fn ($i) => syntheticPay($i, (string) (2600 + 50 * $i)), range(1, 30));
    $scorer = new OutlierScorer('gross_month', $peers);
    expect($scorer->score(syntheticPay(1, '35000'))->method)->toBe('insufficient')
        ->and($scorer->score(syntheticPay(31, '35000'))->outside)->toBeTrue()
        ->and($scorer->score(syntheticPay(31, '0'))->method)->toBe('nonpositive')
        ->and($scorer->score(syntheticPay(31, '-1'))->outside)->toBeFalse();

    $peers = array_map(fn ($i) => syntheticPay($i, (string) (3000 + $i / 10000)), range(1, 40));
    $scorer = new OutlierScorer('gross_month', $peers);
    expect($scorer->score(syntheticPay(1, '9000'))->method)->toBe('degenerate');
});

it('uses log IQR fences for ties, then broadens only to eligible peers', function () {
    $rows = array_map(fn ($i) => syntheticPay($i, $i <= 25 ? '3000' : '3500'), range(1, 40));
    $scorer = new OutlierScorer('gross_month', $rows);
    expect($scorer->score(syntheticPay(41, '20000'))->method)->toBe('iqr')
        ->and($scorer->score(syntheticPay(41, '20000'))->outside)->toBeTrue()
        ->and($scorer->score(syntheticPay(41, '20000', [], ['role' => 'technician']))->level)->toBe('family_experience')
        ->and($scorer->score(syntheticPay(41, '20000', [], ['experience' => '0_2']))->level)->toBe('family_adjacent')
        ->and($scorer->score(syntheticPay(41, '20000', [], ['experience' => '11_plus']))->level)->toBe('family')
        ->and($scorer->score(syntheticPay(41, '20000', [], ['family' => 'technology']))->method)->toBe('insufficient')
        ->and($scorer->score(syntheticPay(41, '20000', [], [], 'NL'))->method)->toBe('insufficient')
        ->and($scorer->score(syntheticPay(41, '20000', [], [], 'BE', 'student'))->method)->toBe('insufficient');
});

it('models employee base at FTE when known and keeps actual net in its hours band', function () {
    $peers = array_map(function ($i) {
        $amount = (string) (3200 + $i * 20);

        return syntheticPay($i, $amount, ['gross_fte_month' => $amount, 'net_month' => '2200']);
    }, range(1, 40));
    $partTime = syntheticPay(41, '1800', ['gross_fte_month' => '3600', 'net_month' => '1050'], ['hours_band' => 'part_time']);
    $gross = (new OutlierScorer('gross_month', $peers))->score($partTime);
    $net = (new OutlierScorer('net_month', $peers))->score($partTime);
    expect($gross->level)->toBe('role_experience_fte')
        ->and($gross->outside)->toBeFalse()
        ->and($net->method)->toBe('insufficient')
        ->and($net->peers)->toBe(0);
});
