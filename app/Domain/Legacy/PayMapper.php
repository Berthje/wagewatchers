<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Resolve payment relationship before deciding what a number means. */
final class PayMapper
{
    public static function map(Candidate $candidate, array $row, array $version, array $evidence, string $country): array
    {
        $worker = $row['workerType'];
        $contract = $row['contractType'];
        $basis = $row['salaryBasis'];
        $verified = $evidence['track'] ?? null;
        RowProblem::require(in_array($worker, [null, 'whiteCollar', 'blueCollar', 'freelancer', 'intern', 'phdResearcher'], true),
            'workerType', 'unknown_worker');
        RowProblem::require(in_array($contract, [null, 'permanent', 'fixedTerm', 'interim', 'internship', 'freelance'], true),
            'contractType', 'unknown_contract');
        RowProblem::require(in_array($basis, [null, 'gross', 'net', 'both'], true), 'salaryBasis', 'unknown_basis');

        $independent = $worker === 'freelancer' || $contract === 'freelance';
        $payroll = self::payrollEvidence($row);
        $businessSignal = $row['dayRate'] !== null || $row['clientDayBudget'] !== null || $row['agencyCutPercent'] !== null;
        $wage = $row['grossSalary'] !== null || $row['fixedGrossSalary'] !== null
            || $row['variableGrossSalary'] !== null || $row['netSalary'] !== null;
        $grant = $row['bursaryAmount'] !== null;
        $placement = $worker === 'intern' || $contract === 'internship';
        $candidate->classification = $verified === null ? 'structured' : 'verified';

        if ($grant || $verified === 'stipend_fellowship') {
            RowProblem::require($grant && ! $payroll && ! $wage && ! $independent && ! $businessSignal && $row['hourlyRate'] === null,
                'bursaryAmount', 'funding_conflict');
            RowProblem::require(($worker === 'phdResearcher' || $verified === 'stipend_fellowship')
                && ($verified === null || $verified === 'stipend_fellowship') && isset($version['award_basis']),
                'bursaryAmount', 'award_basis_missing');
            $amount = LegacyNumbers::decimal($row['bursaryAmount'], 'bursaryAmount', true);
            $candidate->compare('award_'.$version['award_basis'].'_month', 'bursaryAmount', $row['bursaryAmount'], $amount);

            return ['track' => 'stipend_fellowship', 'basis' => $version['award_basis'], 'award' => $amount];
        }

        if ($verified === 'regulated_fee') {
            $unit = $evidence['fee_unit'] ?? null;
            RowProblem::require(! $payroll && ! $placement && ! $businessSignal && $basis === null
                && ($evidence['fee_ex_vat'] ?? false) && $unit !== null, 'workerType', 'fee_basis_missing');
            $field = $unit === 'month' ? 'grossSalary' : 'hourlyRate';
            RowProblem::require($row[$field] !== null && ($unit === 'month'
                ? ($row['hourlyRate'] === null && $row['fixedGrossSalary'] === null && $row['variableGrossSalary'] === null && $row['netSalary'] === null)
                : ! $wage), $field, 'fee_conflict');
            $rate = LegacyNumbers::decimal($row[$field], $field, true);
            $candidate->compare('fee_'.$unit, $field, $row[$field], $rate);

            return ['track' => $verified, 'rate' => $rate, 'rate_unit' => $unit];
        }

        if ($independent || $businessSignal || in_array($verified, ['freelance_sole_trader', 'freelance_company'], true)) {
            RowProblem::require(! $wage && ! $payroll && ! $placement && ($independent || $verified !== null),
                'workerType', 'employment_invoice_conflict');
            RowProblem::require(in_array($verified, ['freelance_sole_trader', 'freelance_company'], true),
                'workerType', 'invoice_entity_unknown');
            RowProblem::require(($version['provider_ex_vat'] ?? false) && ($row['hourlyRate'] === null) !== ($row['dayRate'] === null),
                'dayRate', 'provider_rate_unresolved');
            $unit = $row['hourlyRate'] === null ? 'day' : 'hour';
            $field = $unit === 'day' ? 'dayRate' : 'hourlyRate';
            $rate = LegacyNumbers::decimal($row[$field], $field, true);
            $candidate->compare('provider_'.$unit, $field, $row[$field], $rate);
            if ($row['clientDayBudget'] !== null || $row['agencyCutPercent'] !== null) {
                $candidate->issue('agencyCutPercent', 'client_budget_excluded', 'info');
            }

            return [
                'track' => $verified, 'rate' => $rate, 'rate_unit' => $unit, 'legal_form' => $evidence['legal_form'] ?? null,
            ];
        }

        if ($verified === 'student') {
            $studentBasis = $evidence['student_basis'] ?? $basis;
            RowProblem::require(! $wage && $row['hourlyRate'] !== null && in_array($studentBasis, ['net', 'gross'], true)
                && ($basis === null || $basis === $studentBasis), 'hourlyRate', 'student_wage_unresolved');
            $rate = LegacyNumbers::decimal($row['hourlyRate'], 'hourlyRate', true);
            $candidate->compare('student_'.$studentBasis.'_hour', 'hourlyRate', $row['hourlyRate'], $rate);

            return ['track' => $verified, 'rate' => $rate, 'basis' => $studentBasis];
        }

        RowProblem::require($verified === null || $verified === 'employee', 'workerType', 'track_conflict');
        RowProblem::require(! $placement || $verified === 'employee', 'workerType', 'placement_unresolved');
        if ($verified === null && ! $payroll && $worker !== 'phdResearcher') {
            RowProblem::require(($version['untyped_employee'] ?? false) && $wage, 'workerType', 'relationship_unknown');
            $candidate->classification = 'inferred';
            $candidate->issue('workerType', 'version_based_employee', 'info');
        }

        return self::employee($candidate, $row, $version, $evidence, $country);
    }

    public static function payrollEvidence(array $row): bool
    {
        return in_array($row['workerType'], ['whiteCollar', 'blueCollar'], true)
            || in_array($row['contractType'], ['permanent', 'fixedTerm', 'interim'], true);
    }

    private static function employee(Candidate $candidate, array $row, array $version, array $evidence, string $country): array
    {
        RowProblem::require(($version['weekly_hours'] ?? false) && $row['officialHours'] !== null,
            'officialHours', 'paid_hours_unknown');
        RowProblem::require(isset($evidence['full_time_hours']) || ($version['allow_unknown_norm'] ?? false),
            'officialHours', 'full_time_norm_unknown');
        $pay = [
            'track' => 'employee',
            'weekly_hours' => LegacyNumbers::quantity($row['officialHours'], 'officialHours', 168, true),
            'status' => $country === 'BE'
                ? (['whiteCollar' => 'white_collar', 'blueCollar' => 'blue_collar'][$row['workerType']] ?? null)
                : (['permanent' => 'permanent', 'fixedTerm' => 'fixed_term', 'interim' => 'agency'][$row['contractType']] ?? null),
        ];
        if (isset($evidence['full_time_hours'])) {
            $pay['full_time_hours'] = LegacyNumbers::quantity($evidence['full_time_hours'], 'full_time_hours', 168, true);
        }

        $grossField = $row['fixedGrossSalary'] !== null ? 'fixedGrossSalary' : 'grossSalary';
        $hasSalary = $row[$grossField] !== null;
        if ($row['hourlyRate'] !== null || $hasSalary) {
            RowProblem::require($row['salaryBasis'] !== 'net', 'salaryBasis', 'gross_conflict');
            RowProblem::require(! ($row['hourlyRate'] !== null && $hasSalary), 'hourlyRate', 'multiple_gross_units');
            if ($hasSalary) {
                RowProblem::require(isset($version['gross_period'], $version['gross_basis']), $grossField, 'gross_terms_unknown');
                $pay['period'] = $version['gross_period'];
                self::reconcileSalary($candidate, $row, $version);
            } else {
                RowProblem::require($version['hourly_wage'] ?? false, 'hourlyRate', 'hourly_basis_unknown');
                $grossField = 'hourlyRate';
                $pay['period'] = 'hour';
            }
            $pay['gross'] = LegacyNumbers::decimal($row[$grossField], $grossField, true);
            $candidate->compare('wage_'.$pay['period'], $grossField, $row[$grossField], $pay['gross']);
        }

        if ($row['netSalary'] !== null) {
            try {
                RowProblem::require($row['salaryBasis'] !== 'gross' && isset($version['net_basis']),
                    'netSalary', 'net_basis_unknown');
                $pay['net_amount'] = LegacyNumbers::decimal($row['netSalary'], 'netSalary', true);
                $pay['net_basis'] = $version['net_basis'];
                if ($pay['net_basis'] === 'salary_only') {
                    $candidate->compare('wage_net_month', 'netSalary', $row['netSalary'], $pay['net_amount']);
                } else {
                    $candidate->issue('netSalary', 'deposit_inclusion_unknown');
                }
            } catch (RowProblem $problem) {
                if (! isset($pay['gross'])) {
                    throw $problem;
                }
                $candidate->issue($problem->field, $problem->reason);
            }
        }
        if ($row['netCompensation'] !== null) {
            $candidate->issue('netCompensation', 'allowance_unpriced', 'info');
        }
        RowProblem::require(isset($pay['gross']) || ($pay['net_basis'] ?? null) === 'salary_only',
            'salaryBasis', 'no_identifiable_wage');

        return $pay;
    }

    private static function reconcileSalary(Candidate $candidate, array $row, array $version): void
    {
        $fixed = $row['fixedGrossSalary'];
        $variable = $row['variableGrossSalary'];
        $gross = $row['grossSalary'];
        if ($variable !== null) {
            LegacyNumbers::decimal($variable, 'variableGrossSalary');
            $candidate->issue('variableGrossSalary', 'variable_period_only', 'info');
        }
        if ($gross === null) {
            return;
        }

        $reported = LegacyNumbers::decimal($gross, 'grossSalary', true);
        if ($fixed === null) {
            RowProblem::require($version['gross_basis'] === 'fixed' || ($variable !== null && BigDecimal::of($variable)->isZero()),
                'grossSalary', 'fixed_base_unknown');

            return;
        }

        $expected = BigDecimal::of($fixed);
        if ($version['gross_basis'] === 'fixed_plus_variable') {
            $expected = $expected->plus($variable ?? '0');
        }
        RowProblem::require($expected->toScale(2, RoundingMode::HalfUp)->isEqualTo($reported), 'grossSalary', 'gross_split_conflict');
    }
}
