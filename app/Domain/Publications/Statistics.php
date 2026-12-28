<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use InvalidArgumentException;
use RoundingMode;

final class Statistics
{
    public const array EMPTY = [
        'sample' => null, 'p10' => null, 'p25' => null, 'p50' => null, 'p75' => null, 'p90' => null,
        'benefits' => [], 'benefit_samples' => [],
    ];

    /**
     * Continuous percentile on one sorted vector. Amounts have at most six fractional
     * digits and the percentile adds at most two. Preserve all eight until publication.
     *
     * @param  non-empty-list<string>  $sorted
     */
    public static function percentile(array $sorted, int $percent): string
    {
        if ($sorted === [] || $percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('A percentile requires amounts and a percentage from 0 to 100.');
        }

        $position = (count($sorted) - 1) * $percent;
        $left = intdiv($position, 100);
        $fraction = $position % 100;
        if ($fraction === 0) {
            return $sorted[$left];
        }

        $delta = bcsub($sorted[$left + 1], $sorted[$left], 6);

        return bcadd($sorted[$left], bcdiv(bcmul($delta, (string) $fraction, 6), '100', 8), 8);
    }

    public static function rounded(string $amount, string $step): float
    {
        $units = bcround(bcdiv($amount, $step, 12), 0, RoundingMode::HalfAwayFromZero);

        return (float) bcmul($units, $step, 2);
    }

    /** Three occupied pay bins, none containing more than 80% of these series. */
    public static function diverse(array $amounts, string $step): bool
    {
        $width = bcmul($step, '5', 2);
        $bins = [];
        $n = count($amounts);

        foreach ($amounts as $amount) {
            $bin = bcdiv($amount, $width, 0);
            $bins[$bin] = ($bins[$bin] ?? 0) + 1;
            if ($n * 4 < $bins[$bin] * 5) {
                return false;
            }
        }

        return count($bins) >= 3;
    }

    /** @param  list<string>  $sorted */
    public static function summarise(array $sorted, string $metric, string $country = 'BE'): ?array
    {
        $n = count($sorted);
        $step = ReleasePolicy::increment($metric, $country);
        if ($n < ReleasePolicy::MINIMUM || ! self::diverse($sorted, $step)) {
            return null;
        }

        $summary = self::EMPTY;
        $summary['sample'] = ReleasePolicy::sample($n);
        $percentiles = match (true) {
            $n >= ReleasePolicy::DECILES => [10, 25, 50, 75, 90],
            $n >= ReleasePolicy::DETAIL => [25, 50, 75],
            default => [50],
        };
        foreach ($percentiles as $p) {
            $summary['p'.$p] = self::rounded(self::percentile($sorted, $p), $step);
        }

        return $summary;
    }

    public static function adoption(int $yes, int $known): int
    {
        // Integer half-up rounding to the nearest five percentage points.
        return 5 * intdiv(40 * $yes + $known, 2 * $known);
    }
}
