<?php

declare(strict_types=1);

use App\Domain\Entries\Compensation\Compensation;
use App\Domain\Entries\Compensation\UnreconciledDeposit;

function employeeCalculation(array $values): array
{
    return Compensation::calculate($values + [
        'country' => 'BE', 'track' => 'employee', 'effective_month' => '2026-03',
        'age' => '25_34', 'experience' => '6_10', 'weekly_hours' => '38.00',
        'full_time_hours' => '38.00', 'gross' => '4000.00', 'period' => 'month',
    ]);
}

it('normalises ordinary gross with a single rounding at each final amount', function (
    string $period, string $gross, string $hours, string $norm, string $monthly, string $annual, string $fte,
) {
    $result = employeeCalculation([
        'gross' => $gross, 'period' => $period, 'weekly_hours' => $hours, 'full_time_hours' => $norm,
    ]);

    expect($result['metrics'])->toBe([
        'gross_month' => $monthly, 'gross_year' => $annual, 'gross_fte_month' => $fte,
    ]);
})->with([
    'monthly half time' => ['month', '1800.00', '19.00', '38.00', '1800.00', '21600.00', '3600.00'],
    'weekly' => ['week', '750.00', '36.00', '36.00', '3250.00', '39000.00', '3250.00'],
    'four-weekly' => ['four_weeks', '4000.00', '36.00', '36.00', '4333.33', '52000.00', '4333.33'],
    'annual base' => ['year', '50001.23', '19.00', '38.00', '4166.77', '50001.23', '8333.54'],
    'half cent, no intermediate rounding' => ['year', '48000.06', '19.50', '38.00', '4000.01', '48000.06', '7794.88'],
    'fractional hours' => ['hour', '21.47', '37.25', '38.50', '3465.62', '41587.39', '3581.91'],
]);

it('uses only cash included in this deposit exactly once', function () {
    $cash = [
        'net_basis' => 'deposit', 'net_amount' => '3100.00',
        'included_expenses' => '100.00', 'included_mobility' => '300.00', 'included_other' => '0.00',
        'benefits' => [
            'company_car' => ['present' => true, 'monthly_cost' => '700.00'],
            'expenses' => ['present' => true, 'monthly_amount' => '100.00'],
        ],
    ];
    $result = employeeCalculation($cash);
    expect($result['metrics']['net_month'])->toBe('2700.00')
        ->and($result['metrics']['net_year'])->toBe('32400.00')
        ->and($result['receipt'])->toBe([
            'basis' => 'deposit', 'amount' => '3100.00',
            'deductions' => ['included_expenses' => '100.00', 'included_mobility' => '300.00', 'included_other' => '0.00'],
            'net' => '2700.00',
        ]);

    $separate = employeeCalculation(['included_mobility' => '0.00'] + $cash);
    $direct = employeeCalculation(['net_amount' => '2700.00', 'net_basis' => 'salary_only'] + $cash);
    $unknown = employeeCalculation(['net_basis' => 'unknown'] + $cash);

    expect($separate['metrics']['net_month'])->toBe('3000.00')
        ->and($direct['metrics']['net_month'])->toBe('2700.00')
        ->and($direct['receipt']['deductions'])->toBe([])
        ->and($unknown['receipt']['net'])->toBeNull()
        ->and($unknown['metrics'])->not->toHaveKeys(['net_month', 'net_year']);
});

it('does not scale net or the value of a vehicle to full time', function () {
    $result = employeeCalculation([
        'weekly_hours' => '19.00', 'gross' => '1800.00', 'net_amount' => '1499.99', 'net_basis' => 'salary_only',
        'package_complete' => true, 'benefits' => ['company_car' => ['present' => true, 'monthly_cost' => '600.00']],
    ]);

    expect($result['metrics']['gross_fte_month'])->toBe('3600.00')
        ->and($result['metrics']['net_month'])->toBe('1499.99')
        ->and($result['metrics']['tc_year'])->toBe('28800.00');
});

it('rejects a deposit entirely consumed by or smaller than the included extras', function (string $other) {
    employeeCalculation([
        'net_basis' => 'deposit', 'net_amount' => '1000.00',
        'included_expenses' => '99.75', 'included_mobility' => '900.00', 'included_other' => $other,
    ]);
})->with(['0.25', '0.26'])->throws(UnreconciledDeposit::class);

it('distinguishes known subtotals from paired complete packages', function () {
    $incomplete = employeeCalculation([
        'benefits' => ['year_end' => ['present' => true, 'annual_amount' => '4000.00']],
    ]);
    $unpriced = employeeCalculation([
        'package_complete' => true,
        'benefits' => [
            'bonus' => ['present' => true, 'annual_amount' => '2000.00'],
            'company_car' => ['present' => true, 'energy' => 'hybrid'],
        ],
    ]);
    $none = employeeCalculation(['package_complete' => true]);
    $onlyExpenses = employeeCalculation([
        'package_complete' => true,
        'benefits' => ['home_office' => ['present' => true], 'expenses' => ['present' => true, 'monthly_amount' => '200.00']],
    ]);

    foreach ([$incomplete, $unpriced] as $entry) {
        expect($entry['metrics'])->not->toHaveKeys(['tc_year', 'tc_without_mobility_year']);
    }

    expect($incomplete['breakdown']['known_tc_year'])->toBe('52000.00')
        ->and($unpriced['breakdown']['known_tc_year'])->toBe('50000.00')
        ->and($unpriced['breakdown']['unpriced'])->toBe(['company_car'])
        ->and($unpriced['warnings'])->toBe(['incomplete_package'])
        ->and($none['metrics']['tc_year'])->toBe('48000.00')
        ->and($onlyExpenses['metrics'])->toBe($none['metrics']);
});

it('values actual Belgian vouchers with no invented workday count or assumed holiday pay', function () {
    $voucher = ['present' => true, 'face_value' => '10.00', 'employee_share' => '1.09'];
    $options = ['gross' => '3500.00', 'package_complete' => true];
    $unpriced = employeeCalculation($options + ['benefits' => ['meal_vouchers' => $voucher]]);
    $priced = employeeCalculation($options + ['benefits' => [
        'meal_vouchers' => $voucher + ['count' => 210],
        'year_end' => ['present' => true, 'annual_amount' => '3500.00'],
        'holiday_pay' => ['present' => true, 'annual_amount' => '3220.00'],
    ]]);

    expect($unpriced['metrics'])->not->toHaveKey('tc_year')
        ->and($priced['breakdown']['components']['meal_vouchers'])->toBe('1871.10')
        ->and($priced['breakdown']['gross_cash_year'])->toBe('48720.00')
        ->and($priced['metrics']['tc_year'])->toBe('50591.10')
        ->and($priced['metrics']['gross_year'])->toBe('42000.00');
});

it('treats a dated voucher share prompt as reviewable without capping the reported figure', function () {
    $item = ['benefits' => [
        'meal_vouchers' => ['present' => true, 'employer_share' => '9.00', 'count' => 210],
    ]];
    $result = employeeCalculation($item);
    expect($result['warnings'])->toContain('voucher_share')
        ->and($result['breakdown']['components']['meal_vouchers'])->toBe('1890.00')
        ->and(employeeCalculation(['effective_month' => '2027-01'] + $item)['warnings'])->toBe([]);
});

it('counts consumed Belgian mobility pillars once, keeping the cash deposit independent', function () {
    $result = employeeCalculation([
        'package_complete' => true,
        'benefits' => [
            'company_car' => ['present' => true, 'monthly_cost' => '400.00'],
            'mobility_budget' => [
                'present' => true, 'annual_budget' => '9000.00',
                'pillar_1' => '4800.00', 'pillar_2' => '3200.00', 'pillar_3' => '1000.00',
            ],
        ],
        'net_basis' => 'deposit', 'net_amount' => '3619.30',
        'included_expenses' => '0.00', 'included_mobility' => '619.30', 'included_other' => '0.00',
    ]);

    expect($result['warnings'])->toBe([])
        ->and($result['breakdown']['excluded'])->toBe(['company_car'])
        ->and($result['breakdown']['gross_cash_year'])->toBe('49000.00')
        ->and($result['metrics']['gross_year'])->toBe('48000.00')
        ->and($result['metrics']['net_month'])->toBe('3000.00')
        ->and($result['metrics']['tc_year'])->toBe('57000.00')
        ->and($result['metrics']['tc_without_mobility_year'])->toBe('48000.00');
});

it('withholds both TC measures on contradictory car values or unbalanced budget allocations', function (
    string $car, string $allocation, string $warning,
) {
    $result = employeeCalculation([
        'package_complete' => true,
        'benefits' => [
            'company_car' => ['present' => true, 'monthly_cost' => $car],
            'mobility_budget' => [
                'present' => true, 'annual_budget' => '9000.00',
                'pillar_1' => '4800.00', 'pillar_2' => $allocation, 'pillar_3' => '1000.00',
            ],
        ],
    ]);

    expect($result['warnings'])->toContain($warning)
        ->and($result['breakdown'])->not->toHaveKey('gross_cash_year')
        ->and($result['breakdown']['known_tc_year'])->toBe('48000.00')
        ->and($result['metrics'])->not->toHaveKeys(['tc_year', 'tc_without_mobility_year']);
})->with([
    ['600.00', '3200.00', 'mobility_overlap'],
    ['400.00', '4200.00', 'budget_split'],
    ['400.00', '3199.99', 'budget_split'],
]);

it('withholds partial mobility splits and distinguishes missing allocations from explicit zeroes', function () {
    $budget = ['present' => true, 'annual_budget' => '6100.20', 'pillar_1' => '0.00', 'pillar_3' => '6100.20'];
    $base = ['package_complete' => true];
    $missing = employeeCalculation($base + ['benefits' => ['mobility_budget' => $budget]]);
    $paid = employeeCalculation($base + ['benefits' => ['mobility_budget' => $budget + ['pillar_2' => '0.00']]]);

    expect($missing['breakdown']['unpriced'])->toBe(['mobility_budget'])
        ->and($missing['breakdown'])->not->toHaveKey('gross_cash_year')
        ->and($missing['metrics'])->not->toHaveKeys(['tc_year', 'tc_without_mobility_year'])
        ->and($paid['breakdown']['gross_cash_year'])->toBe('54100.20')
        ->and($paid['metrics']['tc_year'])->toBe('54100.20')
        ->and($paid['metrics']['tc_without_mobility_year'])->toBe('48000.00');
});

it('does not price Dutch IKB entitlements, bought leave or unspent balances as cash', function () {
    $ikb = [
        'present' => true, 'annual_budget' => '7920.00', 'cash' => '6920.00',
        'leave' => '1000.00', 'other' => '0.00', 'unspent' => '0.00',
    ];

    $base = ['country' => 'NL', 'package_complete' => true];
    $spent = employeeCalculation($base + ['benefits' => ['ikb' => $ikb]]);
    $held = employeeCalculation($base + ['benefits' => ['ikb' => ['leave' => '0.00', 'unspent' => '1000.00'] + $ikb]]);
    $mixed = employeeCalculation($base + ['benefits' => ['ikb' => ['leave' => '200.00', 'other' => '800.00'] + $ikb]]);

    expect($spent['metrics']['tc_year'])->toBe('54920.00')
        ->and($held['metrics']['tc_year'])->toBe('54920.00')
        ->and($mixed['metrics']['tc_year'])->toBe('55720.00')
        ->and($mixed['breakdown']['gross_cash_year'])->toBe('54920.00');
});

it('requires a separate funding basis before adding a holiday or year-end payment to IKB', function () {
    $ikb = [
        'present' => true, 'annual_budget' => '7680.00', 'cash' => '7680.00',
        'leave' => '0.00', 'other' => '0.00', 'unspent' => '0.00',
    ];
    $base = ['country' => 'NL', 'package_complete' => true];
    $holiday = ['holiday_pay' => ['present' => true, 'annual_amount' => '3840.00']];
    $ambiguous = employeeCalculation($base + ['benefits' => $holiday + ['ikb' => $ikb]]);
    $separate = employeeCalculation($base + ['benefits' => $holiday + ['ikb' => $ikb + ['separate_extras' => true]]]);

    expect($ambiguous['warnings'])->toContain('ikb_overlap')
        ->and($ambiguous['metrics'])->not->toHaveKey('tc_year')
        ->and($ambiguous['breakdown']['known_tc_year'])->toBe('55680.00')
        ->and($separate['metrics']['tc_year'])->toBe('59520.00');
});

it('uses the unrounded daily rate for a private scenario and preserves reported annual revenue', function () {
    $business = [
        'country' => 'NL', 'experience' => '3_5', 'age' => '25_34', 'track' => 'freelance_sole_trader',
        'rate' => '83.67', 'rate_unit' => 'hour', 'hours_per_day' => '7.83', 'billable_days' => '178.50',
    ];
    $onlyRate = Compensation::calculate($business);
    $reported = Compensation::calculate(['turnover' => '118500.15'] + $business);

    expect($onlyRate['metrics'])->toBe(['hour_rate' => '83.67', 'day_rate' => '655.14'])
        ->and($onlyRate['breakdown']['revenue_scenario'])->toBe('116941.79')
        ->and($reported['metrics']['annual_revenue'])->toBe('118500.15')
        ->and($reported['breakdown']['revenue_scenario'])->toBe('116941.79');
});
