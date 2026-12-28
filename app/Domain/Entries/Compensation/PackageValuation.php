<?php

declare(strict_types=1);

namespace App\Domain\Entries\Compensation;

use App\Domain\Entries\Packs\MarketPack;
use Brick\Math\BigDecimal;

/** Annual employer-funded values. No benefit can alter a salary receipt. */
final class PackageValuation
{
    public static function apply(Calculation $result, ?BigDecimal $base): void
    {
        $benefits = $result->input['benefits'] ?? [];
        $complete = $result->input['package_complete'] ?? false;
        $rules = MarketPack::definitions($result->input['country']);
        $cash = $withoutMobility = $base;
        $mobility = BigDecimal::zero();

        foreach ($benefits as $code => $line) {
            if (! $line['present']) {
                continue;
            }

            [, $category, $operation] = $rules[$code];
            if ($operation === 'exclude' || ($code === 'company_car' && self::carInBudget($benefits))) {
                $result->breakdown['excluded'][] = $code;

                continue;
            }

            $value = match ($operation) {
                'annual' => self::annual($result, $code, $line),
                'monthly_cost' => isset($line['monthly_cost']) ? BigDecimal::of($line['monthly_cost'])->multipliedBy(12) : null,
                'per_voucher' => self::vouchers($result, $line),
                'pillars' => self::pillars($result, $line),
                'ikb' => self::ikb($result, $line),
            };
            if ($value === null) {
                $result->breakdown['unpriced'][] = $code;

                continue;
            }

            $result->breakdown['components'][$code] = Calculation::money($value);
            // Cash is a breakdown of the package. Only take a budget's cash
            // portion after the entire split has reconciled above.
            $cashPart = match ($operation) {
                'ikb' => $line['cash'],
                'pillars' => $line['pillar_3'],
                default => $category === 'cash' ? $value : null,
            };
            if ($cashPart !== null) {
                $cash = $cash?->plus($cashPart);
            }

            // The UK car allowance and Liechtenstein parking payment are
            // gross cash, and also drop out when comparing without mobility.
            if ($category === 'mobility' || in_array($code, ['car_allowance', 'parking_waiver'], true)) {
                $mobility = $mobility->plus($value);
            } else {
                $withoutMobility = $withoutMobility?->plus($value);
            }
        }

        $total = $withoutMobility?->plus($mobility);
        if ($total !== null) {
            $result->breakdown['known_tc_year'] = Calculation::money($total);
        }
        if (! $complete) {
            return;
        }
        if ($total === null || $result->breakdown['unpriced'] !== []) {
            $result->warn('incomplete_package');

            return;
        }

        // Both views have identical observation eligibility. An unpriced car
        // cannot be treated as zero in the comparison without mobility.
        $result->breakdown['gross_cash_year'] = Calculation::money($cash);
        $result->metric('tc_without_mobility_year', $withoutMobility);
        $result->metric('tc_year', $total);
    }

    private static function annual(Calculation $result, string $code, array $line): ?BigDecimal
    {
        $ikb = $result->input['benefits']['ikb'] ?? [];
        if (($ikb['present'] ?? false) && in_array($code, ['holiday_pay', 'year_end'], true)
            && ! ($ikb['separate_extras'] ?? false)) {
            $result->warn('ikb_overlap');

            return null;
        }

        return isset($line['annual_amount']) ? BigDecimal::of($line['annual_amount']) : null;
    }

    private static function vouchers(Calculation $result, array $line): ?BigDecimal
    {
        if (isset($line['employer_share'])) {
            $share = BigDecimal::of($line['employer_share']);
        } elseif (isset($line['face_value'], $line['employee_share'])) {
            $share = BigDecimal::of($line['face_value'])->minus($line['employee_share']);
        } else {
            return null;
        }

        // A dated review prompt only. The reported amount remains unchanged.
        if (str_starts_with($result->input['effective_month'], '2026-') && $share->isGreaterThan('8.91')) {
            $result->warn('voucher_share');
        }

        return isset($line['count']) ? $share->multipliedBy($line['count']) : null;
    }

    private static function carInBudget(array $benefits): bool
    {
        return isset($benefits['mobility_budget']['pillar_1'])
            && BigDecimal::of($benefits['mobility_budget']['pillar_1'])->isPositive();
    }

    private static function pillars(Calculation $result, array $line): ?BigDecimal
    {
        $benefits = $result->input['benefits'];
        $car = $benefits['company_car'] ?? [];
        if (self::carInBudget($benefits) && (($car['present'] ?? true) === false
            || (isset($car['monthly_cost'])
                && ! BigDecimal::of($car['monthly_cost'])->multipliedBy(12)->isEqualTo($line['pillar_1'])))) {
            $result->warn('mobility_overlap');

            return null;
        }

        return self::reconcile($result, $line, ['pillar_1', 'pillar_2', 'pillar_3']);
    }

    private static function ikb(Calculation $result, array $line): ?BigDecimal
    {
        if (self::reconcile($result, $line, ['cash', 'leave', 'other', 'unspent']) === null) {
            return null;
        }

        return BigDecimal::of($line['cash'])->plus($line['other']);
    }

    /** The envelope is a control total. Only delivered dispositions can be valued. */
    private static function reconcile(Calculation $result, array $line, array $allocations): ?BigDecimal
    {
        if (! isset($line['annual_budget'])) {
            return null;
        }

        $sum = BigDecimal::zero();
        foreach ($allocations as $name) {
            if (! isset($line[$name])) {
                return null;
            }
            $sum = $sum->plus($line[$name]);
        }

        if (! $sum->isEqualTo($line['annual_budget'])) {
            $result->warn('budget_split');

            return null;
        }

        return $sum;
    }
}
