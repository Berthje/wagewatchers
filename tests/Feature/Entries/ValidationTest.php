<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;

it('previews without database access or external requests', function () {
    Http::preventStrayRequests();
    DB::enableQueryLog();
    $service = new EntryService;
    $result = $service->preview(Example::PACKAGE);
    expect(DB::getQueryLog())->toBe([])
        ->and($result['metrics']['net_month'])->toBe('2700.00')
        ->and($service->preview($result['input']))->toBe($result);
    DB::disableQueryLog();
});

it('collects field errors for a missing profile without reflecting any untrusted keys', function () {
    try {
        (new EntryService)->preview(['private-company-identifier' => 'private-title']);
        $this->fail('Missing profile should be rejected.');
    } catch (ValidationException $error) {
        expect($error->errors())->toHaveKeys([
            'country', 'track', 'role', 'age', 'experience', 'education', 'region', 'effective_month', 'input',
        ])->and(json_encode($error->errors()))->not->toContain('private-company-identifier', 'private-title');
    }
});

it('rejects invalid employee values with actionable field errors and no writes', function (array $patch, string $field) {
    try {
        (new EntryService)->save($patch + Example::EMPLOYEE);
        $this->fail('Invalid value accepted for '.$field);
    } catch (ValidationException $error) {
        expect($error->errors())->toHaveKey($field);
    }
    $this->assertDatabaseCount('entry_series', 0);
})->with([
    'unsupported country' => [['country' => 'UK'], 'country'],
    'array in choice' => [['track' => ['employee']], 'track'],
    'client computed values' => [['metrics' => ['gross_month' => '6000']], 'input'],
    'client owner id' => [['series_id' => 'broken'], 'input'],
    'foreign currency' => [['currency' => 'USD'], 'input'],
    'unknown job' => [['role' => 'software engineer'], 'role'],
    'unclassified job requires private title' => [['role' => 'other'], 'raw_title'],
    'unbanded age' => [['age' => 28], 'age'],
    'invalid education' => [['education' => 'phd'], 'education'],
    'future month' => [['effective_month' => '9999-12'], 'effective_month'],
    'day supplied' => [['effective_month' => '2026-03-01'], 'effective_month'],
    'month thirteen' => [['effective_month' => '2026-13'], 'effective_month'],
    'city in wrong region' => [['region' => 'wallonia'], 'city'],
    'country granularity cannot include city' => [['region' => 'country_only'], 'city'],
    'unknown city' => [['city' => 'somewhere'], 'city'],
    'Dutch status in Belgian record' => [['status' => 'fixed_term'], 'status'],
    'number as label' => [['sector' => 1], 'sector'],
    'zero hours' => [['weekly_hours' => '0.00'], 'weekly_hours'],
    'impossible norm' => [['full_time_hours' => '169'], 'full_time_hours'],
    'missing gross period' => [['period' => ''], 'period'],
    'invalid period' => [['period' => 'day'], 'period'],
    'negative gross' => [['gross' => '-100'], 'gross'],
    'third decimal' => [['gross' => '4100.011'], 'gross'],
    'group separator' => [['gross' => '4,100.00'], 'gross'],
    'scientific notation' => [['gross' => '4.1e3'], 'gross'],
    'non-finite' => [['gross' => 'NaN'], 'gross'],
    'binary floating point amount' => [['gross' => 4100.99], 'gross'],
    'over field precision' => [['gross' => '1234567890123.00'], 'gross'],
    'object as amount' => [['gross' => ['amount' => '3000']], 'gross'],
    'missing pay' => [['gross' => null], 'gross'],
    'unknown deposit is not salary' => [['gross' => null, 'net_amount' => '2500', 'net_basis' => 'unknown'], 'gross'],
    'monthly net without basis' => [['net_amount' => '2400'], 'net_basis'],
    'basis without salary' => [['net_basis' => 'salary_only'], 'net_amount'],
    'missing zero in deposit' => [['included_other' => ''] + Example::DEPOSIT, 'included_other'],
    'deductions larger than deposit' => [['net_amount' => '399.99'] + Example::DEPOSIT, 'net_amount'],
    'fractional minute' => [['commute_minutes' => '10.5'], 'commute_minutes'],
    'invalid leave' => [['leave_days' => 367], 'leave_days'],
    'text too long' => [['notes' => str_repeat('é', 1501)], 'notes'],
    'null byte in private text' => [['company_name' => "Hidden\0name"], 'company_name'],
    'line break in title' => [['raw_title' => "First\nSecond"], 'raw_title'],
    'false as string' => [['package_complete' => 'false'], 'package_complete'],
    'foreign pack item' => [['benefits' => ['ikb' => ['present' => true]]], 'benefits'],
    'nonobject benefit' => [['benefits' => ['bonus' => 1200]], 'benefits.bonus'],
    'benefit without presence' => [['benefits' => ['bonus' => ['annual_amount' => '1200']]], 'benefits.bonus.present'],
    'non-boolean presence' => [['benefits' => ['bonus' => ['present' => 1]]], 'benefits.bonus.present'],
    'absent benefit with field' => [['benefits' => ['bonus' => ['present' => false, 'annual_amount' => '10']]], 'benefits.bonus.present'],
    'arbitrary benefit field' => [['benefits' => ['company_car' => ['present' => true, 'plate' => 'none']]], 'benefits.company_car.present'],
    'unknown choice' => [['benefits' => ['company_car' => ['present' => true, 'energy' => 'invalid']]], 'benefits.company_car.energy'],
    'voucher count must be integer' => [['benefits' => ['meal_vouchers' => ['present' => true, 'count' => '20.5']]], 'benefits.meal_vouchers.count'],
    'voucher shares do not sum' => [['benefits' => ['meal_vouchers' => [
        'present' => true, 'face_value' => '10', 'employee_share' => '1.09', 'employer_share' => '9.00',
    ]]], 'benefits.meal_vouchers.employer_share'],
    'negative implied share' => [['benefits' => ['meal_vouchers' => [
        'present' => true, 'face_value' => '8.00', 'employee_share' => '9.00',
    ]]], 'benefits.meal_vouchers.employee_share'],
]);

it('rejects an incompatible basis or benefit outside employee pay', function (array $pay, string $field) {
    try {
        (new EntryService)->preview(Example::PROFILE + $pay);
        $this->fail('Invalid pay accepted for '.$field);
    } catch (ValidationException $error) {
        expect($error->errors())->toHaveKey($field);
    }
})->with([
    [['track' => 'freelance_sole_trader'], 'rate'],
    [['track' => 'freelance_company', 'rate' => '90'], 'rate_unit'],
    [['track' => 'freelance_company', 'rate' => '90', 'rate_unit' => 'case'], 'rate_unit'],
    [['track' => 'freelance_company', 'turnover' => '100000', 'legal_form' => 'eenmanszaak'], 'legal_form'],
    [['track' => 'freelance_sole_trader', 'turnover' => '100000', 'hours_per_day' => '24.01'], 'hours_per_day'],
    [['track' => 'regulated_fee', 'rate' => '2500', 'rate_unit' => 'day'], 'rate_unit'],
    [['track' => 'stipend_fellowship', 'award' => '2000', 'basis' => 'virtual'], 'basis'],
    [['track' => 'student', 'rate' => '18', 'basis' => 'paid'], 'basis'],
    [['track' => 'student', 'rate' => '18', 'basis' => 'gross', 'weekly_hours' => '38'], 'input'],
    [['track' => 'student', 'rate' => '18', 'basis' => 'net', 'benefits' => ['company_car' => ['present' => false]]], 'benefits.company_car'],
]);

it('normalises optional values without rewriting ambiguous net or subtracting stale deductions', function () {
    $service = new EntryService;
    $base = [
        'region' => 'country_only', 'city' => '', 'age' => 'withheld', 'education' => 'withheld',
        'notes' => "  Sample\ncontext  ", 'company_name' => '   ', 'leave_days' => 19.5,
        'commute_minutes' => '0', 'adv_days' => 0, 'weekly_hours' => 38, 'gross' => '  004000.1  ',
    ] + Example::EMPLOYEE;
    $entry = $service->preview(['net_basis' => 'salary_only', 'net_amount' => '2700'] + $base + Example::DEPOSIT);

    expect($entry['input']['age'])->toBe('withheld')
        ->and($entry['input']['gross'])->toBe('4000.10')
        ->and($entry['input']['leave_days'])->toBe('19.50')
        ->and($entry['input']['adv_days'])->toBe('0.00')
        ->and($entry['input']['commute_minutes'])->toBe(0)
        ->and($entry['input']['notes'])->toBe("Sample\ncontext")
        ->and($entry['input'])->not->toHaveKeys(['city', 'company_name', 'included_mobility', 'included_expenses', 'included_other'])
        ->and($entry['metrics']['net_month'])->toBe('2700.00');
});

it('keeps unusual, well-formed observations while issuing specific review prompts', function () {
    $service = new EntryService;
    $result = $service->save([
        'gross' => '999999999999.99', 'experience' => '11_plus', 'age' => 'under_25',
        'weekly_hours' => '40.00', 'full_time_hours' => '38',
    ] + Example::EMPLOYEE);

    expect($result['metrics']['gross_year'])->toBe('11999999999999.88')
        ->and($result['warnings'])->toBe(['check_experience', 'check_hours', 'check_monthly_pay'])
        ->and($service->history($result['series_id']))->toBe([$result]);

    expect($service->preview(['net_basis' => 'salary_only', 'net_amount' => '4000.01'] + Example::EMPLOYEE)['warnings'])
        ->toBe(['net_over_gross'])
        ->and($service->preview(['period' => 'year'] + Example::EMPLOYEE)['warnings'])->toContain('check_annual_pay')
        ->and($service->preview(Example::PROFILE + [
            'track' => 'freelance_company', 'rate' => '7500', 'rate_unit' => 'day', 'billable_days' => '262',
        ])['warnings'])->toBe(['check_billable_days', 'check_rate']);
});
