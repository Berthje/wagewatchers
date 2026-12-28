<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Catalog\PersonalProfile;
use App\Domain\Entries\Compensation\Compensation;
use App\Domain\Entries\Validation\EntryValidator;
use App\Domain\Entries\Validation\LegacyPayrollGaps;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** All time-sensitive choices are pinned to the approved snapshot cutoff. */
final readonly class LegacyMapper
{
    private BenefitMapper $benefits;

    public function __construct(
        private LegacyEnvironment $env,
        private Conventions $policy,
        private SourceSnapshot $source,
        private CarbonImmutable $cutoff,
        private EntryValidator $validator = new EntryValidator,
    ) {
        $this->benefits = new BenefitMapper($env, $policy, $source, $cutoff);
    }

    public function map(array $row, bool $suppressed): Candidate
    {
        $id = $row['id'];
        $key = $this->env->sourceKey('SalaryEntry', $id);
        $children = $this->source->children[$id] ?? [];
        $dependencies = [];
        foreach ($children as $child) {
            $dependencies[] = [$child, $this->source->definitions[$child['benefitKey']] ?? []];
        }
        $digest = $this->env->digest('input_row', [$row, $dependencies, $this->source->degrees[$row['degreeId']] ?? null]);
        $review = in_array($row['reviewStatus'], ['APPROVED', 'PENDING', 'REJECTED', 'NEEDS_REVIEW'], true)
            ? $row['reviewStatus'] : 'UNKNOWN';
        $candidate = new Candidate($key, $digest, $row['entryVersion'], $review, $row['createdAt']);
        $evidence = $this->policy->rows[$id] ?? [];

        try {
            RowProblem::require(! $suppressed && ! ($evidence['suppressed'] ?? false), 'id', 'suppression', 'suppressed');
            $this->manual($candidate, $row, $evidence);
            RowProblem::require($review === 'APPROVED', 'reviewStatus', 'historical_visibility');
            RowProblem::require($row['createdAt'] !== null && CarbonImmutable::parse($row['createdAt'])->lte($this->cutoff),
                'createdAt', 'outside_snapshot', 'quarantined');

            $version = $this->policy->versions[$row['entryVersion'] ?? 'unversioned'] ?? null;
            RowProblem::require($version !== null, 'entryVersion', 'unverified_version');
            $country = LegacyAliases::country($row['country']);
            RowProblem::require($country !== null, 'country', 'work_country_unknown');
            $currency = $row['currency'] ?? $version['default_currency'] ?? null;
            RowProblem::require(is_string($currency) && strtoupper(trim($currency)) === 'EUR', 'currency', 'currency_unresolved');

            if (isset($evidence['effective_month'])) {
                $month = $evidence['effective_month'];
                $candidate->monthEvidence = 'verified';
            } else {
                RowProblem::require($version['month_from_submission'] ?? false, 'createdAt', 'effective_period_unknown');
                $month = CarbonImmutable::parse($row['createdAt'])->setTimezone('Europe/Brussels')->format('Y-m');
                $candidate->monthEvidence = 'submitted_proxy';
                $candidate->issue('createdAt', 'submission_month_proxy', 'info');
            }

            $context = $evidence['payroll_context'] ?? null;
            RowProblem::require($context !== null || ! ($version['require_salary_review'] ?? false),
                'workerType', 'payroll_context_unreviewed');
            if ($context !== null && $context !== 'salary') {
                throw new RowProblem('workerType', $context);
            }

            $pay = PayMapper::map($candidate, $row, $version, $evidence, $country);
            if ($context === 'salary') {
                RowProblem::require($pay['track'] === 'employee' && ($pay['period'] ?? null) === 'month'
                    && isset($pay['gross'], $pay['weekly_hours']) && ($version['weekly_hours'] ?? false)
                    && ! in_array($row['workerType'], ['intern', 'phdResearcher'], true)
                    && $row['contractType'] !== 'internship' && $row['virtualGrossSalary'] === null,
                    'workerType', 'relationship_conflict');
                $candidate->issue('workerType', 'payroll_context_reviewed');
            }
            $profile = $this->profile($candidate, $row, $country, $version, $evidence, $pay);
            $input = ['effective_month' => $month, 'country' => $country] + $profile + $pay;
            $input['benefits'] = $this->benefits->map($candidate, $row, $children, $version, $input);

            $latestMonth = $this->cutoff->setTimezone('Europe/Brussels')->format('Y-m');
            $normalized = $candidate->payrollGaps === null
                ? $this->validator->normalize($input, $latestMonth)
                : $this->validator->normalizeReviewedPayroll($input, $latestMonth, $candidate->payrollGaps);
            $candidate->preview = Compensation::calculate($normalized);
            foreach ($candidate->preview['warnings'] as $warning) {
                $candidate->issue('validation', $warning);
            }
            $candidate->disposition = 'imported';
        } catch (RowProblem $problem) {
            $candidate->disposition = $problem->disposition;
            $candidate->issue($problem->field, $problem->reason,
                in_array($problem->disposition, ['excluded', 'suppressed'], true) ? 'info' : 'blocking');
        } catch (ValidationException $validation) {
            $candidate->disposition = 'quarantined';
            foreach (array_keys($validation->errors()) as $field) {
                $candidate->issue($field, 'canonical_validation', 'blocking');
            }
        }

        if ($candidate->disposition !== 'imported') {
            $candidate->payrollGaps = null;
            $candidate->children = [];
            $candidate->reference = [];
            $candidate->preview = null;
            $excluded = in_array($candidate->disposition, ['excluded', 'suppressed'], true);
            foreach ($children as $child) {
                $candidate->children[] = $this->benefits->child($child, $excluded ? 'excluded' : 'held',
                    $excluded ? null : 'parent_unresolved');
            }
        }

        return $candidate;
    }

    private function manual(Candidate $candidate, array $row, array $evidence): void
    {
        if ($row['isManualEntry'] === false) {
            $candidate->manual = 'non_manual';
            throw new RowProblem('isManualEntry', 'non_manual', 'excluded');
        }
        $source = LegacyAliases::fold($row['source']);
        $verified = in_array($source, ['website', 'manual', 'manual_entry', 'manual form', 'manual submission', 'wagewatchers'], true)
            || ($source === '' && ($evidence['manual_verified'] ?? false));
        RowProblem::require($row['isManualEntry'] === true && $verified && ! $row['url_present'] && ! $row['external_activity'],
            'source', 'provenance_conflict');

        $candidate->manual = 'manual';
        $candidate->ownership = match (true) {
            ! $row['owner_present'] => 'missing',
            $row['editableUntil'] === null => 'unknown_expiry',
            CarbonImmutable::parse($row['editableUntil'])->lte($this->cutoff) => 'expired',
            default => 'unverified',
        };
        if ($row['reportCount'] > 0) {
            $candidate->issue('reportCount', 'historical_reports_require_review');
        }
    }

    /** Both exceptions require verified monthly fixed gross and a concrete employment relationship. */
    private function payrollGaps(Candidate $candidate, array $row, array $version, array $pay, string $role): ?LegacyPayrollGaps
    {
        $normMissing = $pay['track'] === 'employee' && ! isset($pay['full_time_hours']);
        $roleMissing = $role === 'other';
        if (! $normMissing && ! $roleMissing) {
            return null;
        }

        $eligible = $pay['track'] === 'employee' && isset($pay['gross'], $pay['weekly_hours'])
            && ($pay['period'] ?? null) === 'month' && ($version['gross_period'] ?? null) === 'month'
            && isset($version['gross_basis']) && ($version['weekly_hours'] ?? false)
            && ($candidate->classification === 'verified' || PayMapper::payrollEvidence($row)
                || ($candidate->classification === 'inferred' && isset($candidate->issues['workerType|payroll_context_reviewed'])));
        if ($normMissing) {
            RowProblem::require($eligible && ($version['allow_unknown_norm'] ?? false), 'officialHours', 'full_time_norm_unknown');
            $candidate->issue('officialHours', 'full_time_norm_unknown');
        }
        if ($roleMissing) {
            RowProblem::require($eligible && ($version['allow_unmatched_role'] ?? false), 'jobTitle', 'role_unmatched');
            $candidate->issue('jobTitle', 'role_unmatched');
        }

        return match (true) {
            $normMissing && $roleMissing => LegacyPayrollGaps::Both,
            $normMissing => LegacyPayrollGaps::Norm,
            default => LegacyPayrollGaps::Role,
        };
    }

    private function profile(Candidate $candidate, array $row, string $country, array $version, array $evidence, array $pay): array
    {
        $age = $row['age'];
        RowProblem::require($age === null || ($age >= 0 && $age <= 120), 'age', 'invalid_age', 'quarantined');
        RowProblem::require(($age === null && ($evidence['adult'] ?? false)) || $age >= 18, 'age', 'adult_unverified');
        $years = $row['workExperience'];
        RowProblem::require(($version['experience_years'] ?? false) && $years !== null, 'workExperience', 'experience_unknown');
        RowProblem::require($years >= 0 && $years <= 110, 'workExperience', 'invalid_experience', 'quarantined');
        $facets = ReportedFacets::map($row, $country);
        $role = $facets['role'] ?? 'other';
        $candidate->payrollGaps = $this->payrollGaps($candidate, $row, $version, $pay, $role);

        // An explicitly withheld level must remain withheld even if a linked
        // degree could otherwise have supplied the missing level.
        $education = $facets['education'] ?? LegacyAliases::education($row['education']);
        if ($row['degreeId'] !== null) {
            $degree = $this->source->degrees[$row['degreeId']] ?? null;
            $level = match ($degree['level'] ?? null) {
                'bachelor' => 'bachelor', 'master' => 'master', 'phd' => 'doctorate', default => null,
            };
            if ($level !== null && ($degree['countries'] === null || in_array($country, $degree['countries'], true))
                && ($education === null || $education === $level)) {
                $education = $level;
            } else {
                $candidate->issue('degreeId', 'degree_unresolved');
            }
        }
        if ($education === null && $row['education'] !== null) {
            $candidate->issue('education', 'education_unmatched');
        }

        $profile = [
            'role' => $role,
            'age' => $facets['age'] ?? 'withheld',
            'age_years' => $age,
            'experience_years' => $years,
            'experience' => PersonalProfile::band($years, PersonalProfile::EXPERIENCE),
            'education' => $education ?? 'withheld',
            'region' => $facets['region'] ?? 'country_only',
            'sector' => $facets['sector'] ?? null,
            'company_size' => $facets['company_size'] ?? null,
        ];

        foreach (['employeeCount' => 'company_size', 'sector' => 'sector'] as $from => $to) {
            if ($row[$from] !== null && $profile[$to] === null) {
                $candidate->issue($from, 'optional_alias_unmatched');
            }
        }
        if (in_array($row['locationGranularity'], ['province', 'city'], true) && ! isset($facets['region'])) {
            $candidate->issue('workProvince', 'region_unresolved');
        }
        if ($row['locationGranularity'] === 'province') {
            $profile['province'] = LegacyAliases::province($country, $profile['region'], $row['workProvince']);
        }
        // A city label can establish a broad region for older records. Only
        // an explicit city choice permits the more precise catalogue key.
        if ($row['locationGranularity'] === 'city') {
            $profile['city'] = LegacyAliases::city($country, $profile['region'], $row['workCity']);
            if ($profile['city'] === null) {
                $candidate->issue('workCity', 'city_coarsened');
            }
        }

        if ($row['vacationDays'] !== null) {
            try {
                RowProblem::require($version['separate_leave_days'] ?? false, 'vacationDays', 'combined_leave_unknown');
                $profile['leave_days'] = LegacyNumbers::quantity($row['vacationDays'], 'vacationDays', 366);
            } catch (RowProblem $problem) {
                $candidate->issue($problem->field, $problem->reason);
            }
        }
        if ($version['commute_one_way'] ?? false) {
            $commute = LegacyNumbers::commute($row['commuteDistance'], $row['commuteUnit']);
            if ($commute === null && $row['commuteDistance'] !== null) {
                $candidate->issue('commuteDistance', 'ambiguous_unit');
            }
            $profile += $commute ?? [];
            $minutes = $row['commuteTimeMinutes'];
            if ($minutes !== null && $minutes >= 0 && $minutes <= 1440) {
                if (isset($profile['commute_minutes']) && $profile['commute_minutes'] !== $minutes) {
                    $candidate->issue('commuteTimeMinutes', 'typed_minutes_preferred');
                }
                $profile['commute_minutes'] = $minutes;
            } elseif ($minutes !== null) {
                $candidate->issue('commuteTimeMinutes', 'invalid_minutes');
            }
        }

        return $profile;
    }
}
