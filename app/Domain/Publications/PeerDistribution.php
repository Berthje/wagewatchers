<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/**
 * Sorted log amounts support exact leave-one-series-out quantiles. Omitting
 * one observation creates at most three alternate medians, so cache each
 * sorted absolute-deviation vector once instead of sorting n times.
 */
final class PeerDistribution
{
    private array $values;

    private array $ranks;

    private array $deviations = [];

    /** @param  array<string,float>  $logs */
    public function __construct(array $logs)
    {
        asort($logs, SORT_NUMERIC);
        $this->values = array_values($logs);
        $this->ranks = array_flip(array_keys($logs));
    }

    public function others(string $series): int
    {
        return count($this->values) - (int) isset($this->ranks[$series]);
    }

    public function fit(string $series, float $amount, string $level): ?OutlierScore
    {
        $n = $this->others($series);
        if ($n < ReleasePolicy::PEERS || ! is_finite($amount) || $amount <= 0) {
            return null;
        }

        $skip = $this->ranks[$series] ?? null;
        $m = self::quantile($this->values, $skip, 0.5);
        $key = pack('d', $m);
        if (! isset($this->deviations[$key])) {
            $deviations = [];
            foreach ($this->values as $rank => $value) {
                $deviations[$rank] = abs($value - $m);
            }
            asort($deviations, SORT_NUMERIC);
            $this->deviations[$key] = [array_values($deviations), array_flip(array_keys($deviations))];
        }
        [$deviations, $ranks] = $this->deviations[$key];
        $mad = self::quantile($deviations, $skip === null ? null : $ranks[$skip], 0.5);
        $floor = log1p(0.01 / exp($m));
        $log = log($amount);
        if ($mad > $floor) {
            $z = 0.67448975 * ($log - $m) / $mad;

            return new OutlierScore('mad', $n, $level, $m, $mad, $z, abs($z) > 3.5);
        }

        $q1 = self::quantile($this->values, $skip, 0.25);
        $q3 = self::quantile($this->values, $skip, 0.75);
        $iqr = $q3 - $q1;
        if ($iqr <= $floor) {
            return null;
        }
        $lower = $q1 - 3 * $iqr;
        $upper = $q3 + 3 * $iqr;

        return new OutlierScore('iqr', $n, $level, $m, $iqr, null, $log < $lower || $log > $upper, $lower, $upper);
    }

    private static function quantile(array $sorted, ?int $skip, float $probability): float
    {
        $position = (count($sorted) - 1 - (int) ($skip !== null)) * $probability;
        $low = (int) floor($position);
        $high = (int) ceil($position);
        $fraction = $position - $low;
        $a = $sorted[$low + (int) ($skip !== null && $low >= $skip)];
        $b = $sorted[$high + (int) ($skip !== null && $high >= $skip)];

        return $a + $fraction * ($b - $a);
    }
}
