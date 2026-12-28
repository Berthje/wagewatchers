<?php

declare(strict_types=1);

namespace App\Domain\Entries\Compensation;

use App\Domain\Entries\Packs\MarketPack;
use Brick\Math\BigDecimal;

/** Operates on validated values only. All pay and period conventions are versioned. */
final class Compensation
{
    public const string VERSION = 'native_2';

    public static function calculate(array $input): array
    {
        $result = new Calculation($input);
        if (! in_array($input['experience'], ['0_2', '3_5', '6_10'], true) && $input['age'] === 'under_25') {
            $result->warn('check_experience');
        }

        match ($input['track']) {
            'employee' => self::employee($result),
            'freelance_sole_trader', 'freelance_company' => self::business($result),
            'stipend_fellowship' => $result->metric(match ($input['basis']) {
                'net' => 'award_month',
                'gross' => 'award_gross_month',
                'paid' => 'award_paid_month',
            }, $input['award']),
            'regulated_fee' => $result->metric(match ($input['rate_unit']) {
                'month' => 'retainer_month',
                'hour' => 'fee_hour',
                'case' => 'fee_case',
            }, $input['rate']),
            'student' => $result->metric('student_'.$input['basis'].'_hour', $input['rate']),
        };

        if ($input['track'] === 'student' && BigDecimal::of($input['rate'])->isGreaterThan(100 * MarketPack::scale($input['country']))) {
            $result->warn('check_rate');
        }

        return $result->result();
    }

    private static function employee(Calculation $result): void
    {
        $input = $result->input;
        $hours = BigDecimal::of($input['weekly_hours']);
        $norm = isset($input['full_time_hours']) ? BigDecimal::of($input['full_time_hours']) : null;
        if ($hours->isGreaterThan(60) || ($norm !== null && ($hours->isGreaterThan($norm) || $norm->isGreaterThan(60)))) {
            $result->warn('check_hours');
        }

        $annual = null;
        if (isset($input['gross'])) {
            $base = BigDecimal::of($input['gross']);
            $annual = $base->multipliedBy(match ($input['period']) {
                'year' => 1,
                'month' => 12,
                'four_weeks' => 13,
                'week' => 52,
                'hour' => $hours->multipliedBy(52),
            });
            $result->metric('gross_month', $annual, 12);
            $result->metric('gross_year', $annual);
            if ($norm !== null) {
                $result->metric('gross_fte_month', $annual->multipliedBy($norm), $hours->multipliedBy(12));
            }

            if ($input['period'] === 'month' && $base->isGreaterThanOrEqualTo(20000 * MarketPack::scale($input['country']))) {
                $result->warn('check_monthly_pay');
            }
            if ($input['period'] === 'year' && $base->isLessThan(10000 * MarketPack::scale($input['country'])) && $hours->isGreaterThanOrEqualTo(32)) {
                $result->warn('check_annual_pay');
            }
            if ($input['period'] === 'hour' && $base->isGreaterThan(500 * MarketPack::scale($input['country']))) {
                $result->warn('check_rate');
            }
        }

        if (isset($input['net_basis'])) {
            self::receipt($result, $annual);
        }

        PackageValuation::apply($result, $annual);
    }

    private static function receipt(Calculation $result, ?BigDecimal $annual): void
    {
        $input = $result->input;
        $basis = $input['net_basis'];
        $amount = $input['net_amount'] ?? null;
        $deductions = [];
        $net = null;

        if ($basis !== 'unknown') {
            $salary = BigDecimal::of($amount);
            if ($basis === 'deposit') {
                foreach (['included_expenses', 'included_mobility', 'included_other'] as $name) {
                    $deductions[$name] = $input[$name];
                    $salary = $salary->minus($input[$name]);
                }
                if (! $salary->isPositive()) {
                    throw new UnreconciledDeposit;
                }
            }

            $net = Calculation::money($salary);
            $regular = $salary->multipliedBy(12);
            $result->metric('net_month', $salary);
            $result->metric('net_year', $regular);
            if ($annual !== null && $regular->isGreaterThan($annual)) {
                $result->warn('net_over_gross');
            }
            if ($salary->isGreaterThanOrEqualTo(20000 * MarketPack::scale($input['country']))) {
                $result->warn('check_monthly_pay');
            }
        }

        $result->receipt = compact('basis', 'amount', 'deductions', 'net');
    }

    private static function business(Calculation $result): void
    {
        $input = $result->input;
        if (isset($input['turnover'])) {
            $result->metric('annual_revenue', $input['turnover']);
        }
        if (isset($input['billable_days']) && BigDecimal::of($input['billable_days'])->isGreaterThan(260)) {
            $result->warn('check_billable_days');
        }
        if (! isset($input['rate'])) {
            return;
        }

        $rate = BigDecimal::of($input['rate']);
        $hours = isset($input['hours_per_day']) ? BigDecimal::of($input['hours_per_day']) : null;
        $day = null;

        if ($input['rate_unit'] === 'hour') {
            $result->metric('hour_rate', $rate);
            if ($hours !== null) {
                $day = $rate->multipliedBy($hours);
            }
            if ($rate->isGreaterThan(500 * MarketPack::scale($input['country']))) {
                $result->warn('check_rate');
            }
        } else {
            $day = $rate;
            if ($hours !== null) {
                $result->metric('hour_rate', $rate, $hours);
            }
            if ($rate->isGreaterThan(5000 * MarketPack::scale($input['country']))) {
                $result->warn('check_rate');
            }
        }

        if ($day !== null) {
            $result->metric('day_rate', $day);
            if (isset($input['billable_days'])) {
                // A scenario is private and can never replace reported revenue.
                $result->breakdown['revenue_scenario'] = Calculation::money($day->multipliedBy($input['billable_days']));
            }
        }
    }
}
