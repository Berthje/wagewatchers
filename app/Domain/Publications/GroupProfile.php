<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Catalog\Choices;

/** Group-only detail. Never combine these independent statistics into a representative person's record. */
final class GroupProfile
{
    /** A median bracket uses the entire already admitted cohort. No missing-value subset is released. */
    public static function typical(array $rows): array
    {
        $n = count($rows);
        $margin = ReleasePolicy::MINIMUM - 1;
        if ($n < ReleasePolicy::DETAIL + $margin) {
            return [];
        }
        $typical = [];
        foreach (['experience', 'weekly_hours', 'age', 'telework_days'] as $name) {
            $frequencies = array_fill_keys(array_keys(Choices::GROUPS[$name]), 0);
            foreach ($rows as $record) {
                $value = $record->dimensions[$name] ?? null;
                if ($value === null || $value === 'withheld' || ! isset($frequencies[$value])) {
                    continue 2;
                }
                $frequencies[$value]++;
            }
            $left = 0;
            foreach ($frequencies as $code => $count) {
                $right = $n - $left - $count;
                if (max($left, $right) <= intdiv($n - 1, 2) - $margin) {
                    $typical[$name] = $code;
                    break;
                }
                $left += $count;
            }
        }

        return $typical;
    }

    /** At most one fixed quarter of the scale. Both outcomes must survive nine changes. */
    public static function range(int $yes, int $known): ?array
    {
        $margin = ReleasePolicy::MINIMUM - 1;
        if ($known < ReleasePolicy::DECILES + $margin || min($yes, $known - $yes) < ReleasePolicy::MINIMUM + $margin) {
            return null;
        }
        // Substitutions at fixed n are at least as adverse as additions or removals.
        // Inclusive lower, exclusive upper. Integer comparisons avoid boundary drift.
        $low = intdiv(4 * ($yes - $margin), $known);
        $high = intdiv(4 * ($yes + $margin), $known);

        return $low === $high ? [$low * 25, ($low + 1) * 25] : null;
    }

    public static function benefitRanges(array $rows, array $approved): array
    {
        if (count($rows) < ReleasePolicy::DECILES + ReleasePolicy::MINIMUM - 1) {
            return [];
        }
        $known = $yes = [];
        foreach ($rows as $record) {
            foreach ($record->benefits as $code => $answer) {
                if (! is_bool($answer) || isset($approved[$code])) {
                    continue;
                }
                $known[$code] = ($known[$code] ?? 0) + 1;
                $yes[$code] = ($yes[$code] ?? 0) + (int) $answer;
            }
        }
        $ranges = [];
        ksort($known, SORT_STRING);
        foreach ($known as $code => $total) {
            $band = self::range($yes[$code], $total);
            if ($band !== null) {
                $ranges[$code] = $band;
            }
        }

        return $ranges;
    }
}
