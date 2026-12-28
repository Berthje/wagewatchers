<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Entries\Example;

it('round trips a full, typed package and preserves explicit zero and false', function () {
    $service = app(EntryService::class);
    $saved = $service->save(Example::PACKAGE);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

    expect($saved['metrics'])->toBe([
        'gross_month' => '4000.00',
        'gross_year' => '48000.00',
        'gross_fte_month' => '4000.00',
        'net_month' => '2700.00',
        'net_year' => '32400.00',
        'tc_without_mobility_year' => '60662.00',
        'tc_year' => '67862.00',
    ])->and($saved['breakdown']['gross_cash_year'])->toBe('57680.00')
        ->and($saved['breakdown']['excluded'])->toBe(['expenses'])
        ->and($saved['warnings'])->toBe([])
        ->and($service->history($saved['series_id']))->toBe([$saved]);

    $this->assertDatabaseCount('receipt_lines', 3);
    $this->assertDatabaseCount('components', 8);
    $this->assertDatabaseCount('metric_facts', 7);
    $this->assertDatabaseHas('component_values', ['field' => 'employee_share', 'decimal_value' => '1.09', 'currency' => 'EUR']);
    $this->assertDatabaseHas('component_values', ['field' => 'count', 'integer_value' => 200, 'currency' => null]);
    $this->assertDatabaseHas('component_values', ['field' => 'energy', 'option_code' => 'electric']);
});

it('keeps private text encrypted and limits analytics to classified dimensions and explicit boolean answers', function () {
    $service = new EntryService;
    $entry = $service->save(['weekly_hours' => '19'] + Example::PACKAGE);
    $private = (array) DB::table('entry_private_details')->first();
    $facts = DB::table('metric_facts')->get();

    foreach (['company_name', 'raw_title', 'notes'] as $name) {
        expect($private[$name])->not->toBe(Example::PACKAGE[$name])
            ->and(json_encode($facts))->not->toContain(Example::PACKAGE[$name], $name);
    }
    $answers = json_decode($facts[0]->benefits, true, flags: JSON_THROW_ON_ERROR);
    expect($answers)->toEqual([
        'company_car' => true, 'meal_vouchers' => true, 'year_end' => true, 'holiday_pay' => true,
        'bonus' => true, 'pension' => true, 'expenses' => true, 'insurance' => false,
    ])->and($answers)->not->toHaveKey('eco_vouchers')
        ->and($facts[0]->hours_band)->toBe('part_time')
        ->and($facts[0]->family)->toBe('operations')
        ->and($facts->pluck('metric')->unique())->toHaveCount(count($entry['metrics']))
        ->and($facts->pluck('benefits')->unique())->toHaveCount(1);

    $unmatched = $service->save(['role' => 'other'] + Example::PACKAGE,
        'website', $entry['series_id'], $entry['observation_id'], 1);
    expect($service->history($entry['series_id']))->toBe([$unmatched]);
    $this->assertDatabaseCount('metric_facts', 0);
    $this->assertDatabaseHas('derived_amounts', ['revision_id' => $unmatched['revision_id'], 'metric' => 'net_month']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('stores a net-only salary and keeps ambiguous deposits private when gross is available', function () {
    $service = new EntryService;
    $net = $service->save(Example::PROFILE + [
        'track' => 'employee', 'net_basis' => 'salary_only', 'net_amount' => '2400.10',
        'weekly_hours' => '32', 'full_time_hours' => '40',
    ]);
    $unknown = $service->save(['net_basis' => 'unknown', 'net_amount' => '3100'] + Example::EMPLOYEE);
    $noAmount = $service->save(['net_basis' => 'unknown'] + Example::EMPLOYEE);

    expect($net['metrics'])->toBe(['net_month' => '2400.10', 'net_year' => '28801.20'])
        ->and($unknown['receipt']['amount'])->toBe('3100.00')
        ->and($unknown['receipt']['net'])->toBeNull()
        ->and($noAmount['receipt']['amount'])->toBeNull()
        ->and($unknown['metrics'])->not->toHaveKeys(['net_month', 'net_year']);

    foreach ([$net, $unknown, $noAmount] as $entry) {
        expect($service->history($entry['series_id']))->toBe([$entry]);
    }
    $this->assertDatabaseCount('receipt_lines', 0);
    $this->assertDatabaseMissing('metric_facts', ['revision_id' => $unknown['revision_id'], 'metric' => 'net_month']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('stores Dutch typed budget answers and excludes cash extras already in a transfer', function () {
    $service = new EntryService;
    $entry = $service->save([
        'country' => 'NL', 'region' => 'north_holland', 'city' => 'amsterdam',
        'role' => 'software_engineer', 'status' => 'permanent',
        'net_basis' => 'deposit', 'net_amount' => '4100',
        'included_expenses' => '600', 'included_mobility' => '300', 'included_other' => '200',
        'benefits' => [
            'ikb' => [
                'present' => true, 'annual_budget' => '7920', 'cash' => '6920', 'leave' => '1000',
                'other' => '0', 'unspent' => '0', 'separate_extras' => false,
            ],
            'expat_allowance' => ['present' => true, 'monthly_amount' => '500'],
        ],
        'package_complete' => true,
    ] + Example::EMPLOYEE);

    expect($entry['metrics']['net_month'])->toBe('3000.00')
        ->and($entry['metrics']['tc_year'])->toBe('54920.00')
        ->and($entry['metrics']['tc_without_mobility_year'])->toBe('54920.00')
        ->and($service->history($entry['series_id']))->toBe([$entry]);

    $this->assertDatabaseHas('component_values', [
        'component' => 'ikb', 'field' => 'separate_extras', 'kind' => 'boolean',
        'boolean_value' => false, 'currency' => null,
    ]);
    $this->assertDatabaseMissing('components', ['component' => 'meal_vouchers']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('retains the original dimensions, units and basis in every nonemployee pay table', function (
    array $pay, array $metrics, string $table,
) {
    $service = new EntryService;
    $entry = $service->save(Example::PROFILE + $pay, source: 'demo');

    expect($entry['metrics'])->toBe($metrics)
        ->and($entry)->not->toHaveKey('receipt')
        ->and($service->history($entry['series_id']))->toBe([$entry]);

    $this->assertDatabaseCount($table, 1);
    $this->assertDatabaseCount('employee_pay', 0);
    $this->assertDatabaseCount('metric_facts', count($metrics));
    foreach ($metrics as $metric => $amount) {
        $this->assertDatabaseHas('metric_facts', [
            'metric' => $metric, 'amount' => $amount, 'source' => 'demo',
            'track' => $pay['track'], 'hours_band' => null, 'country' => 'BE',
        ]);
    }

    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
})->with([
    'sole trader, no hours' => [
        ['track' => 'freelance_sole_trader', 'rate' => '90', 'rate_unit' => 'hour', 'legal_form' => 'eenmanszaak'],
        ['hour_rate' => '90.00'], 'business_pay',
    ],
    'independent company' => [
        ['track' => 'freelance_company', 'rate' => '680', 'rate_unit' => 'day', 'hours_per_day' => '8',
            'billable_days' => '190', 'turnover' => '140000', 'legal_form' => 'bv'],
        ['annual_revenue' => '140000.00', 'hour_rate' => '85.00', 'day_rate' => '680.00'], 'business_pay',
    ],
    'turnover alone' => [
        ['track' => 'freelance_sole_trader', 'turnover' => '123456.78', 'rate_unit' => 'day'],
        ['annual_revenue' => '123456.78'], 'business_pay',
    ],
    'net award' => [
        ['track' => 'stipend_fellowship', 'award' => '2300', 'basis' => 'net'], ['award_month' => '2300.00'], 'award_pay',
    ],
    'gross award' => [
        ['track' => 'stipend_fellowship', 'award' => '2300', 'basis' => 'gross'], ['award_gross_month' => '2300.00'], 'award_pay',
    ],
    'paid award' => [
        ['track' => 'stipend_fellowship', 'award' => '2300', 'basis' => 'paid'], ['award_paid_month' => '2300.00'], 'award_pay',
    ],
    'retainer' => [
        ['track' => 'regulated_fee', 'rate' => '2400', 'rate_unit' => 'month'], ['retainer_month' => '2400.00'], 'professional_pay',
    ],
    'professional hour' => [
        ['track' => 'regulated_fee', 'rate' => '85', 'rate_unit' => 'hour'], ['fee_hour' => '85.00'], 'professional_pay',
    ],
    'professional case' => [
        ['track' => 'regulated_fee', 'rate' => '250', 'rate_unit' => 'case'], ['fee_case' => '250.00'], 'professional_pay',
    ],
    'student gross' => [
        ['track' => 'student', 'rate' => '15.25', 'basis' => 'gross'], ['student_gross_hour' => '15.25'], 'student_pay',
    ],
    'student net' => [
        ['track' => 'student', 'rate' => '14.99', 'basis' => 'net'], ['student_net_hour' => '14.99'], 'student_pay',
    ],
]);

it('round trips a timeline that changes track, country and pricing coverage', function () {
    $service = new EntryService;
    $first = $service->save([
        'package_complete' => false, 'benefits' => [
            'company_car' => ['present' => true], 'expenses' => ['present' => true], 'bonus' => ['present' => false],
        ],
    ] + Example::EMPLOYEE);
    $second = $service->save([
        'effective_month' => '2026-04', 'country' => 'NL', 'region' => 'south_holland', 'city' => 'the_hague',
        'track' => 'freelance_company', 'rate' => '900', 'rate_unit' => 'day', 'hours_per_day' => '7.5', 'legal_form' => 'bv',
    ] + Example::PROFILE, seriesId: $first['series_id']);

    expect($service->history($first['series_id']))->toBe([$second, $first])
        ->and($first['breakdown']['unpriced'])->toBe(['company_car'])
        ->and($first['breakdown']['excluded'])->toBe(['expenses']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});
