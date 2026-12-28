<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Packs\LaunchPack;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Resolve child identity, scope and units before merging redundant disclosures. */
final readonly class BenefitMapper
{
    public function __construct(
        private LegacyEnvironment $env,
        private Conventions $policy,
        private SourceSnapshot $source,
        private CarbonImmutable $cutoff,
    ) {}

    public function child(array $row, string $action, ?string $reason, ?string $component = null): array
    {
        return [
            'source_key' => $this->env->sourceKey('EntryBenefit', $row['id']),
            'parent_key' => $this->env->sourceKey('SalaryEntry', $row['salaryEntryId']),
            'source_digest' => $this->env->digest('input_child', $row),
            'disposition' => $action,
            'component' => $component,
            'reason' => $reason,
        ];
    }

    public function map(Candidate $candidate, array $row, array $children, array $version, array $input): array
    {
        $answers = $input['track'] === 'employee' ? $this->columns($candidate, $row, $version, $input['country']) : [];
        $groups = [];
        foreach ($children as $child) {
            try {
                RowProblem::require($input['track'] === 'employee', 'workerType', 'child_track_mismatch');
                [$code, $fields] = $this->resolve($child, $row, $input['country']);
                $groups[$code][] = [$child, $fields];
            } catch (RowProblem $problem) {
                $candidate->children[] = $this->child($child, 'held', $problem->reason);
            }
        }

        foreach ($groups as $code => $items) {
            $line = $answers[$code] ?? [];
            $conflicts = [];
            $merged = [];
            foreach ($items as [$child, $fields]) {
                $duplicate = true;
                foreach ($fields as $field => $value) {
                    if (isset($line[$field]) && $line[$field] !== $value) {
                        $conflicts[$field] = true;
                    }
                    if (! isset($line[$field])) {
                        $duplicate = false;
                    }
                    $line[$field] = $value;
                }
                $merged[] = $this->child($child, $duplicate ? 'merged' : 'mapped', null, $code);
            }
            if ($code === 'meal_vouchers' && ! $this->consistentVoucher($line)) {
                $conflicts['voucher'] = true;
            }
            if ($conflicts !== []) {
                $candidate->issue('EntryBenefit', 'benefit_conflict');
                foreach ($items as [$child]) {
                    $candidate->children[] = $this->child($child, 'held', 'conflicting_component');
                }
                if (isset($conflicts['present'])) {
                    unset($answers[$code]);
                } else {
                    $answers[$code] = ['present' => true];
                }

                continue;
            }

            array_push($candidate->children, ...$merged);
            $answers[$code] = $line;
        }

        return $answers;
    }

    private function columns(Candidate $candidate, array $row, array $version, string $country): array
    {
        $answers = [];
        foreach (['hasCompanyCar' => 'company_car', 'hasEquity' => 'equity'] as $name => $code) {
            if ($row[$name] !== null) {
                $answers[$code] = ['present' => $row[$name]];
            }
        }
        foreach (['thirteenthMonth' => 'year_end', 'groupInsurance' => 'pension', 'otherInsurances' => 'insurance'] as $name => $code) {
            $answer = LegacyAliases::boolean($row[$name]);
            if ($answer !== null) {
                $answers[$code] = ['present' => $answer];
            } elseif ($row[$name] !== null) {
                $candidate->issue($name, 'unresolved_benefit_text');
            }
        }

        if ($row['hasCompanyCar']) {
            $fuel = $row['companyCarFuelType'];
            if (in_array($fuel, ['hybrid', 'electric'], true)) {
                $answers['company_car']['energy'] = $fuel;
            } elseif ($fuel !== null) {
                $candidate->issue('companyCarFuelType', 'energy_unspecified');
            }
            $card = $row['companyCarCardScope'];
            if ($card === 'belgium' && $country === 'BE') {
                $answers['company_car']['card_scope'] = 'domestic';
            } elseif (in_array($card, ['benelux', 'europe'], true)) {
                $answers['company_car']['card_scope'] = $card;
            } elseif ($card !== null) {
                $candidate->issue('companyCarCardScope', 'card_scope_unknown');
            }
        }

        foreach ([
            ['mealVouchers', 'meal_face', 'meal_vouchers', 'face_value'],
            ['ecoCheques', 'eco_annual', 'eco_vouchers', 'annual_amount'],
        ] as [$column, $flag, $code, $field]) {
            if ($row[$column] === null) {
                continue;
            }
            try {
                RowProblem::require($country === 'BE' && ($version[$flag] ?? false), $column, 'benefit_unit_unverified');
                $amount = LegacyNumbers::decimal($row[$column], $column);
                $answers[$code] = $amount === '0.00' ? ['present' => false] : ['present' => true, $field => $amount];
            } catch (RowProblem $problem) {
                $candidate->issue($column, $problem->reason);
            }
        }

        return $answers;
    }

    private function resolve(array $child, array $row, string $country): array
    {
        $key = $child['benefitKey'];
        $definitions = $this->source->definitions[$key] ?? [];
        $rule = $this->policy->benefits[$key] ?? null;
        RowProblem::require($rule !== null && count($definitions) === 1, 'benefitKey', 'unverified_benefit_key');
        $definition = $definitions[0];
        RowProblem::require($child['createdAt'] !== null && $definition['createdAt'] !== null
            && CarbonImmutable::parse($child['createdAt'])->lte($this->cutoff)
            && CarbonImmutable::parse($definition['createdAt'])->lte(CarbonImmutable::parse($child['createdAt'])),
            'createdAt', 'benefit_date_conflict');
        RowProblem::require(in_array((string) ($row['entryVersion'] ?? 'unversioned'), $rule['versions'], true)
            && in_array($country, $rule['countries'], true)
            && ($definition['countries'] === null || in_array($country, $definition['countries'], true))
            && ($definition['workerTypes'] === null || in_array($row['workerType'], $definition['workerTypes'], true)),
            'benefitKey', 'benefit_scope_conflict');
        RowProblem::require($rule['type'] === $definition['valueType'] && $rule['category'] === $definition['category'],
            'benefitKey', 'benefit_type_conflict');

        $number = $child['valueNumeric'];
        $text = $child['valueText'];
        $code = $rule['component'];
        $field = $rule['field'];
        RowProblem::require(($number === null) !== ($text === null), 'valueNumeric', 'ambiguous_child_value');

        if ($rule['type'] === 'boolean') {
            $presence = LegacyAliases::boolean($number ?? $text);
            RowProblem::require($presence !== null && $child['currency'] === null, 'valueText', 'boolean_unresolved');

            return [$code, ['present' => $presence]];
        }
        if ($rule['type'] === 'enum') {
            $choices = LaunchPack::definitions($country)[$code][3][$field][2];
            RowProblem::require($text !== null && isset($choices[$text]) && $child['currency'] === null, 'valueText', 'option_unresolved');

            return [$code, ['present' => true, $field => $text]];
        }

        RowProblem::require($child['currency'] === 'EUR' && $number !== null, 'currency', 'child_currency_or_amount_unknown');
        $value = LegacyNumbers::decimal($number, 'valueNumeric');
        RowProblem::require($value !== '0.00', 'valueNumeric', 'child_presence_unknown');

        return [$code, ['present' => true, $field => $value]];
    }

    private function consistentVoucher(array $line): bool
    {
        if (! isset($line['face_value'])) {
            return true;
        }

        $face = BigDecimal::of($line['face_value']);
        $worker = $line['employee_share'] ?? null;
        $employer = $line['employer_share'] ?? null;

        return ($worker === null || $face->isGreaterThanOrEqualTo($worker))
            && ($employer === null || $face->isGreaterThanOrEqualTo($employer))
            && ($worker === null || $employer === null || $face->minus($worker)->isEqualTo($employer));
    }
}
