<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Packs\LaunchPack;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Resolve child identity, scope and units before merging redundant disclosures. */
final readonly class BenefitMapper
{
    /** Reviewed BE child keys that copy an existing parent column verbatim. */
    public const array MIRRORS = [
        'mealVouchers' => ['meal_vouchers', 'amount'],
        'ecoCheques' => ['eco_vouchers', 'amount'],
        'thirteenthMonth' => ['year_end', 'enum'],
        'groupInsurance' => ['pension', 'boolean'],
    ];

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
                [$code, $fields, $mismatch] = $this->resolve($child, $row, $input['country'], $answers);
                $groups[$code][] = [$child, $fields, $mismatch];
            } catch (RowProblem $problem) {
                $candidate->children[] = $this->child($child, 'held', $problem->reason);
            }
        }

        foreach ($groups as $code => $items) {
            $line = $answers[$code] ?? [];
            $conflicts = [];
            $merged = [];
            foreach ($items as [$child, $fields, $mismatch]) {
                if ($mismatch) {
                    $conflicts['mirror'] = true;
                }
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
                    $answers[$code] = ['present' => $line['present']];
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
            if ($name === 'groupInsurance' && ($version['mixed_insurance'] ?? false)) {
                if ($row[$name] !== null) {
                    $candidate->issue($name, 'insurance_scope_unknown');
                }

                continue;
            }
            $answer = self::presence($name, $row[$name]);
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

    /** @return array{string, array, bool} Component, canonical fields and any mirror disagreement. */
    /** A partial payment establishes presence, never a monthly or annual value. */
    private static function presence(string $key, ?string $raw): ?bool
    {
        $value = LegacyAliases::fold($raw);
        if ($key === 'thirteenthMonth' && in_array($value, ['full', 'partial'], true)) {
            return true;
        }

        return $value === 'none' ? false : LegacyAliases::boolean($raw);
    }

    private function resolve(array $child, array $row, string $country, array $answers): array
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
        if ($rule['unit'] === 'selected') {
            return [$code, ['present' => $this->selected($child, $rule['type'])], false];
        }

        RowProblem::require(($number === null) !== ($text === null), 'valueNumeric', 'ambiguous_child_value');
        if ($rule['unit'] === 'mirror') {
            RowProblem::require($child['currency'] === 'EUR', 'currency', 'child_currency_or_amount_unknown');
            RowProblem::require(isset($answers[$code]['present']), 'benefitKey', 'missing_canonical_benefit');
            if ($rule['type'] === 'amount') {
                RowProblem::require($number !== null, 'valueNumeric', 'mirror_amount_required');
                LegacyNumbers::decimal($number, 'valueNumeric');
                // Never compare rounded amounts. The source may contain two
                // distinct values that round to the same cent.
                $value = BigDecimal::of($number);
                $same = $value->isEqualTo($row[$key]);
                $presence = $same ? $answers[$code]['present'] : $value->isPositive();
            } else {
                $presence = self::presence($key, $text);
                RowProblem::require($presence !== null, 'valueText', 'boolean_unresolved');
                $same = $text === $row[$key];
            }

            return [$code, ['present' => $presence], ! $same];
        }

        if ($rule['type'] === 'boolean') {
            $presence = LegacyAliases::boolean($number ?? $text);
            RowProblem::require($presence !== null && $child['currency'] === null, 'valueText', 'boolean_unresolved');

            return [$code, ['present' => $presence], false];
        }
        if ($rule['type'] === 'enum') {
            $choices = LaunchPack::definitions($country)[$code][3][$field][2];
            RowProblem::require($text !== null && isset($choices[$text]) && $child['currency'] === null, 'valueText', 'option_unresolved');

            return [$code, ['present' => true, $field => $text], false];
        }

        RowProblem::require($child['currency'] === 'EUR' && $number !== null, 'currency', 'child_currency_or_amount_unknown');
        $value = LegacyNumbers::decimal($number, 'valueNumeric');
        RowProblem::require($value !== '0.00', 'valueNumeric', 'child_presence_unknown');

        return [$code, ['present' => true, $field => $value], false];
    }

    /** The checked-box form writes EUR even when the answer has no amount. */
    private function selected(array $child, string $type): bool
    {
        RowProblem::require($child['currency'] === 'EUR', 'currency', 'child_currency_or_amount_unknown');
        $number = $child['valueNumeric'];
        $text = $child['valueText'];
        RowProblem::require($number === null || $text === null, 'valueNumeric', 'ambiguous_child_value');
        if ($text !== null) {
            $presence = LegacyAliases::boolean($text);
            RowProblem::require($presence !== null, 'valueText', 'boolean_unresolved');

            return $presence;
        }
        if ($number === null) {
            return true;
        }
        LegacyNumbers::decimal($number, 'valueNumeric');
        $value = BigDecimal::of($number);
        RowProblem::require($type === 'amount' || $value->isZero() || $value->isEqualTo(1),
            'valueNumeric', 'boolean_unresolved');

        return $value->isPositive();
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
