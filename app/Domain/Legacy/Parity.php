<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Protected, like-for-like checks by country, legal track, year and reported unit. */
final class Parity
{
    private array $groups = [];

    public static function canonicalPay(array $fields): array
    {
        if ($fields['track'] === 'employee') {
            $amounts = [];
            if (isset($fields['gross'])) {
                $amounts['wage_'.$fields['period']] = $fields['gross'];
            }
            if (($fields['net_basis'] ?? null) === 'salary_only') {
                $amounts['wage_net_month'] = $fields['net_amount'];
            }

            return $amounts;
        }

        return match ($fields['track']) {
            'freelance_sole_trader', 'freelance_company' => ['provider_'.$fields['rate_unit'] => $fields['rate']],
            'stipend_fellowship' => ['award_'.$fields['basis'].'_month' => $fields['award']],
            'regulated_fee' => ['fee_'.$fields['rate_unit'] => $fields['rate']],
            'student' => ['student_'.$fields['basis'].'_hour' => $fields['rate']],
        };
    }

    public function add(Candidate $candidate, array $actual): void
    {
        $input = $candidate->preview['input'];
        LegacyFailure::unless($actual !== [] && count($candidate->reference) === count($actual), 'pay_basis_mismatch');
        foreach ($candidate->reference as $basis => $source) {
            $group = implode('|', [$input['country'], $input['track'], substr($input['effective_month'], 0, 4), $basis, 'EUR']);
            $original = BigDecimal::of($source['source']);
            $rounded = (string) $original->toScale(2, RoundingMode::HalfUp);
            $target = $actual[$basis] ?? null;

            LegacyFailure::unless($target !== null && $target === $source['amount'] && $rounded === $target, 'monetary_parity_failed');
            $old = $this->groups[$group] ?? ['source' => [], 'target' => [], 'adjusted' => 0, 'max_delta' => '0'];
            $delta = $original->minus($rounded)->abs();
            if (! $delta->isZero()) {
                $old['adjusted']++;
                if ($delta->isGreaterThan($old['max_delta'])) {
                    $old['max_delta'] = (string) $delta;
                }
            }
            $old['source'][] = $rounded;
            $old['target'][] = $target;
            $this->groups[$group] = $old;
        }
    }

    public function report(): array
    {
        $report = [];
        foreach ($this->groups as $group => $values) {
            $before = self::distribution($values['source']);
            $after = self::distribution($values['target']);
            LegacyFailure::unless($before === $after, 'distribution_parity_failed');
            $report[$group] = [
                'source' => $before, 'target' => $after, 'matched' => $before['count'],
                'unexplained_changes' => 0, 'median_change' => '0.00', 'median_change_percent' => '0.00',
                'rounded_source_rows' => $values['adjusted'], 'max_rounding_delta_eur' => $values['max_delta'],
            ];
        }
        ksort($report);

        return $report;
    }

    public static function distribution(array $values): array
    {
        LegacyFailure::unless($values !== [], 'empty_distribution');
        usort($values, static fn (string $a, string $b): int => bccomp($a, $b, 2));
        $count = count($values);
        $bins = ['under_100' => 0, '100_999' => 0, '1000_2999' => 0, '3000_4999' => 0, '5000_9999' => 0, '10000_plus' => 0];
        $sum = '0.00';
        foreach ($values as $amount) {
            $bin = match (true) {
                bccomp($amount, '100', 2) < 0 => 'under_100',
                bccomp($amount, '1000', 2) < 0 => '100_999',
                bccomp($amount, '3000', 2) < 0 => '1000_2999',
                bccomp($amount, '5000', 2) < 0 => '3000_4999',
                bccomp($amount, '10000', 2) < 0 => '5000_9999',
                default => '10000_plus',
            };
            $bins[$bin]++;
            $sum = bcadd($sum, $amount, 2);
        }
        $report = [
            'count' => $count, 'sum' => $sum, 'min' => $values[0], 'max' => $values[$count - 1], 'bins' => $bins,
        ];
        foreach ([10, 25, 50, 75, 90] as $percentile) {
            $index = ($count - 1) * $percentile;
            $left = intdiv($index, 100);
            $fraction = $index % 100;
            $first = BigDecimal::of($values[$left])->multipliedBy(100 - $fraction);
            $last = BigDecimal::of($values[min($left + 1, $count - 1)])->multipliedBy($fraction);
            $report['p'.$percentile] = (string) $first->plus($last)->dividedBy(100, 2, RoundingMode::HalfUp);
        }

        return $report;
    }
}
