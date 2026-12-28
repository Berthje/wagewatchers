<?php

declare(strict_types=1);

namespace App\Domain\Entries\Validation;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\Catalog\PersonalProfile;
use App\Domain\Entries\Models\PrivateContext;
use App\Domain\Entries\Models\PrivateDetails;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;

final class EntryValidator
{
    /** No database, session or remote lookups are needed to validate a draft. */
    public function normalize(array $input, string $latestMonth): array
    {
        return $this->parse($input, $latestMonth, null);
    }

    /** A reviewed monthly payroll gap never relaxes ordinary form validation. */
    public function normalizeReviewedPayroll(array $input, string $latestMonth, LegacyPayrollGaps $gaps): array
    {
        if (array_intersect_key($input, array_flip([...PrivateDetails::FIELDS, ...PrivateContext::FIELDS])) !== []) {
            EntryErrors::fail('input', 'unknown');
        }
        $normalized = $this->parse($input, $latestMonth, $gaps);
        if ($normalized['track'] !== 'employee' || ! isset($normalized['gross']) || $normalized['period'] !== 'month'
            || $gaps->missingRole() !== ($normalized['role'] === 'other')
            || $gaps->missingNorm() === isset($normalized['full_time_hours'])) {
            EntryErrors::fail('input', 'unknown');
        }

        return $normalized;
    }

    private function parse(array $input, string $latestMonth, ?LegacyPayrollGaps $gaps): array
    {
        $fields = new Fields($input);
        $catalog = Catalog::options();
        $country = $fields->choice('country', $catalog['countries'], true);
        $track = $fields->choice('track', $catalog['tracks'], true);
        $pack = $catalog['packs'][$country] ?? [];
        $places = $catalog['countries'][$country] ?? [];

        $role = $fields->choice('role', $catalog['roles'], true);
        $fields->text('raw_title', 120, $role === 'other' && ! $gaps?->missingRole());
        $this->background($fields, $catalog);

        $region = $fields->choice('region', $places['regions'] ?? [], true);
        $province = $fields->choice('province', $places['provinces'] ?? []);
        if ($province !== null && ($places['parents'][$province] ?? null) !== $region) {
            $fields->error('province', 'city');
        }
        $cities = isset($input['city']) && $country !== null ? ($places['cities'] ?: Locations::cities($country)) : [];
        $city = $fields->choice('city', $cities);
        if ($city !== null) {
            $parent = $cities[$city]['province'];
            if ($cities[$city]['region'] !== $region || ($province !== null && $province !== $parent)) {
                $fields->error('city', 'city');
            } elseif ($parent !== null) {
                $fields->set('province', $parent);
            }
        }

        $month = $fields->take('effective_month', true);
        if (! is_string($month) || ! preg_match('/\A[0-9]{4}-(0[1-9]|1[012])\z/', $month)
            || $month < ($pack['from'] ?? '1900-01') || $month > $latestMonth) {
            $fields->error('effective_month', 'month');
        } else {
            $fields->set('effective_month', $month);
        }

        foreach (['seniority', 'sector', 'work_mode', 'company_size'] as $name) {
            $fields->choice($name, $catalog[$name]);
        }
        $fields->choice('status', $track === 'employee' ? $pack['status'] ?? [] : []);
        $fields->text('company_name', 120);
        $fields->text('notes', 1500, multiline: true);
        $fields->quantity('leave_days', 366);
        $fields->quantity('adv_days', 366);
        $fields->quantity('commute_km', 40075);
        $fields->integer('commute_minutes', 1440);
        $this->privateContext($fields, $track);

        // Only a separately supplied answer can enter comparisons. A private
        // schedule or work-mode label never supplies a default.
        if ($track === 'employee' && $gaps === null) {
            $telework = $fields->quantity('telework_days', 7);
            if ($telework !== null && $fields->get('remote_days') !== null && $telework !== $fields->get('remote_days')) {
                $fields->error('telework_days', 'telework_mismatch');
            }
        } elseif ($fields->take('telework_days') !== null) {
            $fields->error('telework_days', 'unknown');
        }

        match ($track) {
            'employee' => $this->employee($fields, $catalog, $gaps),
            'freelance_sole_trader', 'freelance_company' => $this->business($fields, $catalog, $pack, $track),
            'stipend_fellowship' => $this->award($fields, $catalog),
            'regulated_fee' => $this->fee($fields, $catalog),
            'student' => $this->student($fields, $catalog),
            default => null,
        };

        $this->benefits($fields, $pack, $track);

        return $fields->validated();
    }

    /** Bands are derived from supplied years. No exact year is inferred from a band. */
    private function background(Fields $fields, array $catalog): void
    {
        foreach (['experience' => PersonalProfile::EXPERIENCE, 'age' => PersonalProfile::AGES] as $name => $ranges) {
            $key = $name.'_years';
            $fields->integer($key, max($ranges));
            $exact = $fields->get($key);
            $band = $fields->choice($name, $catalog[$name], $exact === null);
            if ($exact === null) {
                continue;
            }
            if ($name === 'age' && $exact < 18) {
                $fields->error($key, 'adult_age');

                continue;
            }
            $derived = PersonalProfile::band($exact, $ranges);
            if ($band !== null && $band !== $derived) {
                $fields->error($key, 'choice');
            }
            $fields->set($name, $derived);
        }
        if ($fields->get('age_years') !== null && $fields->get('experience_years') > $fields->get('age_years')) {
            $fields->error('experience_years', 'years_age');
        }

        $education = $fields->choice('education', $catalog['education'], true);
        $study = $fields->choice('study', $catalog['study']);
        $additional = $fields->take('additional_degrees');
        if ($education === 'withheld' && $study !== null) {
            $fields->error('study', 'unknown');
        }
        if ($additional === null || $additional === []) {
            return;
        }
        if (! is_array($additional) || ! array_is_list($additional) || count($additional) > 12 || $education === 'withheld') {
            $fields->error('additional_degrees', 'choice');

            return;
        }

        $degrees = [];
        foreach ($additional as $position => $item) {
            if (! is_array($item) || array_diff_key($item, ['education' => true, 'study' => true]) !== []) {
                $fields->error('additional_degrees', 'choice');

                continue;
            }
            $line = new Fields($item, 'additional_degrees.'.$position.'.');
            $line->choice('education', array_diff_key($catalog['education'], ['withheld' => true]), true);
            $line->choice('study', $catalog['study']);
            $degrees[] = $fields->child($line);
        }
        $fields->set('additional_degrees', $degrees);
    }

    private function privateContext(Fields $fields, ?string $track): void
    {
        $working = $fields->quantity('working_days', 7, positive: true);
        $remote = $fields->quantity('remote_days', 7);
        if (($working === null) !== ($remote === null)) {
            $fields->error($working === null ? 'working_days' : 'remote_days', 'days_pair');
        } elseif ($remote !== null && BigDecimal::of($remote)->isGreaterThan($working)) {
            $fields->error('remote_days', 'remote_days');
        }

        $rating = $fields->take('work_life');
        if ($rating !== null) {
            if ((! is_int($rating) && ! is_string($rating)) || ! preg_match('/\A[1-5]\z/', (string) $rating)) {
                $fields->error('work_life', 'work_life');
            } else {
                $fields->set('work_life', (int) $rating);
            }
        }

        foreach (['agreement', 'pay_scale'] as $name) {
            if ($track === 'employee') {
                $fields->text($name, 80);
            } elseif ($fields->take($name) !== null) {
                $fields->error($name, 'unknown');
            }
        }
        if ($track === 'freelance_company') {
            $fields->money('director_gross_month');
        } elseif ($fields->take('director_gross_month') !== null) {
            $fields->error('director_gross_month', 'unknown');
        }
    }

    private function employee(Fields $fields, array $catalog, ?LegacyPayrollGaps $gaps): void
    {
        $gross = $fields->money('gross', positive: true);
        $fields->choice('period', $catalog['period'], $gross !== null);
        $fields->quantity('weekly_hours', 168, required: true, positive: true);
        $fields->quantity('full_time_hours', 168, required: ! $gaps?->missingNorm(), positive: true);
        $basis = $fields->choice('net_basis', $catalog['net_basis']);
        $identified = in_array($basis, ['salary_only', 'deposit'], true);
        $amount = $fields->money('net_amount', required: $identified, positive: true);

        if ($amount !== null && $basis === null) {
            $fields->error('net_basis', 'required');
        }
        if ($gross === null && ! $identified) {
            $fields->error('gross', 'pay');
        }

        // A previous deposit draft can still contain these keys when switching
        // basis. Detach all three together so none affects direct salary.
        foreach (['included_expenses', 'included_mobility', 'included_other'] as $name) {
            if ($basis === 'deposit') {
                $fields->money($name, required: true);
            } else {
                $fields->take($name);
            }
        }
        $fields->flag('package_complete');
    }

    private function business(Fields $fields, array $catalog, array $pack, string $track): void
    {
        $rate = $fields->money('rate', positive: true);
        $turnover = $fields->money('turnover', positive: true);
        if ($rate === null && $turnover === null) {
            $fields->error('rate', 'rate');
        }
        if ($rate !== null) {
            $fields->choice('rate_unit', Arr::only($catalog['rate_unit'], ['hour', 'day']), true);
        } else {
            $fields->take('rate_unit');
        }
        $fields->quantity('hours_per_day', 24, positive: true);
        $fields->quantity('billable_days', 366);
        $fields->choice('legal_form', $pack['legal_forms'][$track] ?? []);
    }

    private function award(Fields $fields, array $catalog): void
    {
        $fields->money('award', required: true, positive: true);
        $fields->choice('basis', $catalog['basis'], true);
    }

    private function fee(Fields $fields, array $catalog): void
    {
        $fields->money('rate', required: true, positive: true);
        $fields->choice('rate_unit', Arr::only($catalog['rate_unit'], ['month', 'hour', 'case']), true);
    }

    private function student(Fields $fields, array $catalog): void
    {
        $fields->money('rate', required: true, positive: true);
        $fields->choice('basis', Arr::only($catalog['basis'], ['gross', 'net']), true);
    }

    private function benefits(Fields $fields, array $pack, ?string $track): void
    {
        $answers = $fields->take('benefits');
        if ($answers === null || $answers === []) {
            return;
        }
        $definitions = $pack['benefits'] ?? [];
        if (! is_array($answers) || array_diff_key($answers, $definitions) !== []) {
            $fields->error('benefits', 'unknown');

            return;
        }

        $normalized = [];
        foreach ($definitions as $code => $definition) {
            if (! array_key_exists($code, $answers)) {
                continue;
            }

            $answer = $answers[$code];
            if (! is_array($answer) || ! in_array($track, $definition['tracks'], true)) {
                $fields->error("benefits.{$code}", 'unknown');

                continue;
            }

            $line = new Fields($answer, "benefits.{$code}.");
            if ($line->flag('present', true)) {
                foreach ($definition['fields'] as $name => $field) {
                    match ($field['type']) {
                        'money' => $line->money($name),
                        'integer' => $line->integer($name, 999999),
                        'decimal' => $line->quantity($name, 999999),
                        'boolean' => $line->flag($name),
                        'choice' => $line->choice($name, $field['options']),
                    };
                }

                if ($code === 'meal_vouchers') {
                    $this->checkVoucher($line);
                }
            }

            $normalized[$code] = $fields->child($line);
        }
        $fields->set('benefits', $normalized);
    }

    private function checkVoucher(Fields $line): void
    {
        if ($line->get('face_value') === null) {
            return;
        }
        $face = BigDecimal::of($line->get('face_value'));
        $worker = $line->get('employee_share');
        $employer = $line->get('employer_share');
        if ($worker !== null && $face->isLessThan($worker)) {
            $line->error('employee_share', 'voucher');
        }
        if ($employer !== null && ($face->isLessThan($employer)
            || ($worker !== null && ! $face->minus($worker)->isEqualTo($employer)))) {
            $line->error('employer_share', 'voucher');
        }
    }
}
