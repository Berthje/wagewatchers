<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/**
 * An optional range for one broad, predeclared comparison. This code cannot
 * return an interpolated value, descriptive statistics or individual records.
 * The ordinary disclosure partition still gates every detailed result.
 */
final class ProtectedMedian
{
    private const int CHANGES = ReleasePolicy::MINIMUM - 1;

    private const int SUPPORT = ReleasePolicy::DECILES + self::CHANGES;

    public const array AXES = [
        'family', 'role', 'sector', 'experience', 'age', 'education', 'study', 'company_size',
        'hours_band', 'weekly_hours', 'telework_days', 'work_mode', 'seniority', 'status',
        'region', 'province', 'city', 'experience_years', 'age_years', 'benefit',
    ];

    private array $updates = [];

    public function __construct(private readonly array $prior = []) {}

    /**
     * @param  array<string, PayRecord>  $rows  The complete ordered, screened series for the chosen category.
     */
    public function assess(PayScope $scope, array $facets, array $rows): ?array
    {
        if (count($facets) !== 1 || ! in_array(array_key_first($facets), self::AXES, true)
            || $scope->year !== 0 || $scope->inclusive || $scope->track !== 'employee'
            || ! in_array($scope->metric, ['gross_month', 'gross_year'], true)
            || count($rows) < self::SUPPORT) {
            return null;
        }
        // A broad band is never a way to isolate the only remaining role,
        // town or year within its immediate parent or the national headline.
        $remaining = count($scope->rows) - count($rows);
        if ($remaining > 0 && $remaining <= self::CHANGES) {
            return null;
        }
        $parent = match (array_key_first($facets)) {
            'experience_years' => 'experience', 'age_years' => 'age', 'role' => 'family',
            'city' => isset(reset($rows)->dimensions['province']) ? 'province' : 'region',
            'province' => 'region',
            default => null,
        };
        if ($parent !== null) {
            $value = reset($rows)->dimensions[$parent] ?? null;
            $others = 0;
            foreach ($scope->rows as $id => $row) {
                if (! isset($rows[$id]) && ($row->dimensions[$parent] ?? null) === $value && ++$others > self::CHANGES) {
                    break;
                }
            }
            if ($others > 0 && $others <= self::CHANGES) {
                return null;
            }
        }

        $key = $scope->key.'|'.Selection::key($facets);
        $previous = $this->prior[$key] ?? null;
        $amounts = $bins = [];
        $buckets = array_fill(0, 64, 0);
        $step = (int) ReleasePolicy::increment($scope->metric, $scope->country);
        foreach ($rows as $record) {
            $amount = $record->amounts[$scope->metric];
            $amounts[] = $amount;
            $bin = bcdiv($amount, (string) (5 * $step), 0);
            $bins[$bin] = ($bins[$bin] ?? 0) + 1;
            // Each random revision contributes one vote in one of 64 private bins.
            // A collision can only make it harder to prove a change of membership.
            $buckets[hexdec(substr($record->fingerprint, 0, 2)) % 64]++;
        }
        rsort($bins, SORT_NUMERIC);
        $n = count($amounts);
        // Keep three occupied pay bins and <=80% concentration even after nine substitutions.
        if (count($bins) < 3 || $n - $bins[0] - $bins[1] <= self::CHANGES
            || ($bins[0] + self::CHANGES) * 5 > $n * 4) {
            return null;
        }

        // Every insertion, deletion or substitution moves an order statistic by
        // at most one position in either direction. Cover both interpolation
        // endpoints, including for even n, then quantise outwards as one band.
        $median = Statistics::percentile($amounts, 50);
        $low = $amounts[intdiv($n - 1, 2) - self::CHANGES];
        $high = $amounts[intdiv($n, 2) + self::CHANGES];
        if ($previous !== null) {
            $range = [(int) $previous->lower_amount, (int) $previous->upper_amount];
            if (self::covers($range, $low, $high)
                && bccomp($median, (string) (2 * ($range[1] - $range[0])), 8) >= 0) {
                // Anchor the next change test to the last displayed snapshot,
                // even if many arrivals happened to leave this band valid.
                $this->updates[$key] = [
                    'selection' => $key, 'lower_amount' => $range[0], 'upper_amount' => $range[1],
                    'buckets' => json_encode($buckets, JSON_THROW_ON_ERROR),
                ];

                return self::summary($range);
            }
            $old = json_decode($previous->buckets, true, flags: JSON_THROW_ON_ERROR);
            $added = $lost = 0;
            foreach ($buckets as $i => $count) {
                $added += max(0, $count - $old[$i]);
                $lost += max(0, $old[$i] - $count);
            }
            // One substitution can cause one addition AND one loss. Never
            // redraw the last released band after fewer than ten changes.
            if (max($added, $lost) < ReleasePolicy::MINIMUM) {
                return null;
            }
        }

        foreach ([2, 4, 5, 10, 15, 20, 30] as $units) {
            $radius = $units * $step;
            // Suppress overly wide ranges. A range is a bound, never a point estimate.
            if (bccomp($median, (string) (4 * $radius), 8) < 0) {
                break;
            }
            $centre = (int) Statistics::rounded($median, (string) $radius);
            $range = [$centre - $radius, $centre + $radius];
            if (self::covers($range, $low, $high)) {
                $this->updates[$key] = [
                    'selection' => $key, 'lower_amount' => $range[0], 'upper_amount' => $range[1],
                    'buckets' => json_encode($buckets, JSON_THROW_ON_ERROR),
                ];

                return self::summary($range);
            }
        }

        return null;
    }

    private static function covers(array $range, string $low, string $high): bool
    {
        return bccomp($low, (string) $range[0], 6) >= 0 && bccomp($high, (string) $range[1], 6) <= 0;
    }

    private static function summary(array $range): array
    {
        return ['median_band' => $range, 'sample' => ReleasePolicy::DECILES.'+'] + Statistics::EMPTY;
    }

    public function updates(): array
    {
        return array_values($this->updates);
    }
}
