<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Packs\LaunchPack;

/** Reviewed evidence lives outside source control and is bound into a manifest by digest. */
final readonly class Conventions
{
    private const array VERSION_FLAGS = [
        'experience_years', 'month_from_submission', 'weekly_hours', 'hourly_wage',
        'provider_ex_vat', 'meal_face', 'eco_annual', 'commute_one_way', 'separate_leave_days',
        'untyped_employee', 'allow_unknown_norm', 'allow_unmatched_role', 'require_salary_review', 'mixed_insurance',
    ];

    private const array ROW_FLAGS = ['adult', 'manual_verified', 'suppressed', 'fee_ex_vat'];

    public array $versions;

    public array $rows;

    public array $benefits;

    public function __construct(array $policy, string $asOf)
    {
        self::allow($policy, ['versions', 'rows', 'benefits']);
        $this->versions = $policy['versions'] ?? [];
        $this->rows = $policy['rows'] ?? [];
        $this->benefits = $policy['benefits'] ?? [];

        foreach ($this->versions as $version => $options) {
            self::valid($version === 'unversioned' || (is_int($version) && $version > 0));
            self::allow($options, [...self::VERSION_FLAGS, 'reviewed_on', 'gross_period', 'gross_basis', 'net_basis', 'award_basis', 'default_currency']);
            self::flags($options, self::VERSION_FLAGS);
            $review = $options['reviewed_on'] ?? '';
            self::valid(is_string($review) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $review)
                && checkdate((int) substr($review, 5, 2), (int) substr($review, 8), (int) substr($review, 0, 4))
                && $review <= substr($asOf, 0, 10));
            self::choice($options, 'gross_period', ['month', 'year', 'week', 'four_weeks']);
            self::choice($options, 'gross_basis', ['fixed', 'fixed_plus_variable']);
            self::choice($options, 'net_basis', ['unknown', 'salary_only']);
            self::choice($options, 'award_basis', ['net', 'gross', 'paid']);
            self::choice($options, 'default_currency', ['EUR']);
        }
        foreach ($this->rows as $id => $row) {
            self::valid(is_int($id) && $id > 0);
            self::allow($row, [...self::ROW_FLAGS, 'full_time_hours', 'track', 'effective_month', 'legal_form', 'student_basis', 'fee_unit', 'payroll_context']);
            self::flags($row, self::ROW_FLAGS);
            self::choice($row, 'track', array_keys(Choices::GROUPS['tracks']));
            self::choice($row, 'payroll_context', [
                'salary', 'relationship_conflict', 'pay_period_conflict', 'hours_unresolved',
                'gross_unresolved', 'employer_unresolved', 'currency_unresolved',
            ]);
            self::choice($row, 'student_basis', ['gross', 'net']);
            self::choice($row, 'fee_unit', ['hour', 'month']);
            foreach (['full_time_hours' => '/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/',
                'effective_month' => '/\A\d{4}-(0[1-9]|1[0-2])\z/', 'legal_form' => '/\A[a-z_]{1,32}\z/'] as $name => $pattern) {
                if (array_key_exists($name, $row)) {
                    self::valid(is_string($row[$name]) && (bool) preg_match($pattern, $row[$name]));
                }
            }
        }
        foreach ($this->benefits as $key => $rule) {
            self::valid(is_string($key) && (bool) preg_match('/\A[a-zA-Z0-9_.-]{1,80}\z/', $key));
            self::allow($rule, ['versions', 'countries', 'category', 'type', 'component', 'field', 'unit']);
            self::valid(count($rule) === 7 && is_array($rule['versions']) && $rule['versions'] !== []
                && is_array($rule['countries']) && $rule['countries'] !== []);
            foreach ($rule['versions'] as $version) {
                self::valid(is_string($version) && isset($this->versions[$version]));
            }
            self::choice($rule, 'type', ['amount', 'boolean', 'enum']);
            foreach ($rule['countries'] as $country) {
                self::valid(in_array($country, LaunchPack::COUNTRIES, true));
                $definition = LaunchPack::definitions($country)[$rule['component']] ?? null;
                self::valid($definition !== null);
                self::valid($rule['category'] === match ($rule['component']) {
                    'pension' => 'retirement',
                    'insurance' => 'insurance',
                    'equity' => 'equity',
                    'employer_bike', 'company_car', 'mobility_budget', 'commute' => 'mobility',
                    default => 'cash',
                });
                if ($rule['unit'] === 'selected') {
                    self::valid($rule['field'] === 'present'
                        && in_array($rule['type'], ['boolean', 'amount'], true)
                        && ! isset(BenefitMapper::MIRRORS[$key]));

                    continue;
                }
                if ($rule['unit'] === 'mirror') {
                    self::valid($country === 'BE' && $rule['field'] === 'present'
                        && (BenefitMapper::MIRRORS[$key] ?? null) === [$rule['component'], $rule['type']]);

                    continue;
                }
                $kind = $rule['field'] === 'present' ? 'boolean' : ($definition[3][$rule['field']][0] ?? null);
                self::valid($kind === match ($rule['type']) {
                    'amount' => 'money',
                    'boolean' => 'boolean',
                    'enum' => 'choice',
                });
                $unit = match ($rule['field']) {
                    'present' => 'presence',
                    'annual_amount' => 'eur_incremental_year',
                    'face_value', 'employee_share', 'employer_share' => 'eur_per_voucher',
                    'monthly_cost' => 'eur_employer_private_month',
                    'monthly_amount' => 'eur_reimbursed_month',
                    'energy', 'card_scope' => 'option',
                    default => null,
                };
                self::valid($rule['unit'] === $unit && $unit !== null);
            }
        }
    }

    private static function allow(mixed $row, array $keys): void
    {
        self::valid(is_array($row) && array_diff_key($row, array_flip($keys)) === []);
    }

    private static function flags(array $options, array $keys): void
    {
        foreach ($keys as $key) {
            self::valid(! array_key_exists($key, $options) || is_bool($options[$key]));
        }
    }

    private static function choice(array $options, string $key, array $choices): void
    {
        self::valid(! array_key_exists($key, $options) || in_array($options[$key], $choices, true));
    }

    private static function valid(bool $condition): void
    {
        LegacyFailure::unless($condition, 'invalid_conventions');
    }
}
