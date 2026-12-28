<?php

declare(strict_types=1);

use App\Domain\Legacy\Candidate;
use App\Domain\Legacy\Conventions;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyFailure;
use App\Domain\Legacy\LegacyMapper;
use App\Domain\Legacy\SourceReader;
use Carbon\CarbonImmutable;
use Tests\Feature\Legacy\LegacyFixture;

function reviewedBenefit(string $component, string $category, string $type, string $unit = 'selected', string $country = 'BE'): array
{
    return [
        'versions' => ['2'], 'countries' => [$country], 'category' => $category, 'type' => $type,
        'component' => $component, 'field' => 'present', 'unit' => $unit,
    ];
}

function reviewedMirrors(): array
{
    return [
        'mealVouchers' => reviewedBenefit('meal_vouchers', 'cash', 'amount', 'mirror'),
        'ecoCheques' => reviewedBenefit('eco_vouchers', 'cash', 'amount', 'mirror'),
        'thirteenthMonth' => reviewedBenefit('year_end', 'cash', 'enum', 'mirror'),
        'groupInsurance' => reviewedBenefit('pension', 'retirement', 'boolean', 'mirror'),
    ];
}

/** The data exists only on the synthetic fixture's isolated temporary connection. */
function mapReviewedBenefits(array $rules, array $children, array $parent = [], array $flags = [], array $definitions = []): Candidate
{
    $fixture = new LegacyFixture;
    try {
        $fixture->salary($parent);
        $id = 0;
        foreach ($rules as $key => $rule) {
            $fixture->source->table('BenefitDefinition')->insert(($definitions[$key] ?? []) + [
                'id' => ++$id, 'key' => $key, 'category' => $rule['category'], 'valueType' => $rule['type'],
                'countries' => '{'.implode(',', $rule['countries']).'}', 'workerTypes' => '{blueCollar,whiteCollar}',
                'createdAt' => '2025-01-01',
            ]);
        }
        foreach ($children as $i => $item) {
            $fixture->source->table('EntryBenefit')->insert(($item[1] ?? []) + [
                'id' => $i + 1, 'salaryEntryId' => 1, 'benefitKey' => $item[0],
                'currency' => 'EUR', 'createdAt' => '2026-03-16',
            ]);
        }

        $env = LegacyEnvironment::configured(false);
        $snapshot = (new SourceReader)->read($env);
        $policy = ['benefits' => $rules, 'versions' => ['2' => $flags + LegacyFixture::VERSION]] + LegacyFixture::POLICY;
        $mapper = new LegacyMapper($env, new Conventions($policy, LegacyFixture::CUTOFF), $snapshot,
            CarbonImmutable::parse(LegacyFixture::CUTOFF));

        return $mapper->map($snapshot->parents[1], false);
    } finally {
        $fixture->close();
    }
}

it('imports selected BE benefits as presence alone, including unpriced checked boxes', function () {
    $candidate = mapReviewedBenefits([
        'hospitalizationInsurance' => reviewedBenefit('insurance', 'insurance', 'boolean'),
        'bikeLease' => reviewedBenefit('employer_bike', 'mobility', 'boolean'),
        'homeworkingAllowance' => reviewedBenefit('home_office', 'cash', 'amount'),
        'bonus' => reviewedBenefit('bonus', 'cash', 'amount'),
        'mobilityBudget' => reviewedBenefit('mobility_budget', 'mobility', 'amount'),
        'pensionPlan' => reviewedBenefit('pension', 'retirement', 'amount'),
    ], [
        ['hospitalizationInsurance'], ['bikeLease', ['valueText' => 'ja']], ['homeworkingAllowance'],
        ['bonus', ['valueNumeric' => '2500']], ['bonus'], ['mobilityBudget', ['valueNumeric' => '900']],
        ['pensionPlan', ['valueNumeric' => '80']],
    ]);

    expect($candidate->disposition)->toBe('imported')
        ->and($candidate->preview['input']['benefits'])->toEqual(array_fill_keys(
            ['insurance', 'employer_bike', 'home_office', 'bonus', 'mobility_budget', 'pension'], ['present' => true]))
        ->and($candidate->preview['breakdown']['components'])->toBe([])
        ->and($candidate->preview['metrics'])->not->toHaveKey('tc_year')
        ->and(array_count_values(array_column($candidate->children, 'disposition')))->toEqual(['mapped' => 6, 'merged' => 1]);
});

it('preserves reviewed Dutch tick boxes without assigning any amount or percentage', function () {
    $candidate = mapReviewedBenefits([
        'pensioenregeling' => reviewedBenefit('pension', 'retirement', 'boolean', country: 'NL'),
        'vakantiegeld8pct' => reviewedBenefit('holiday_pay', 'cash', 'boolean', country: 'NL'),
        'thuiswerkvergoeding' => reviewedBenefit('home_office', 'cash', 'amount', country: 'NL'),
        'thirtyPercentRuling' => reviewedBenefit('expat_allowance', 'cash', 'boolean', country: 'NL'),
    ], [
        ['pensioenregeling'], ['vakantiegeld8pct'], ['thuiswerkvergoeding', ['valueNumeric' => '35']],
        ['thirtyPercentRuling', ['valueNumeric' => '1']],
    ], [
        'country' => 'NL', 'workerType' => 'whiteCollar', 'contractType' => 'permanent',
        'workProvince' => null, 'workCity' => null, 'locationGranularity' => null,
    ]);

    expect($candidate->disposition)->toBe('imported')
        ->and($candidate->preview['input']['benefits'])->toEqual(array_fill_keys(
            ['pension', 'holiday_pay', 'home_office', 'expat_allowance'], ['present' => true]))
        ->and($candidate->preview['breakdown']['components'])->toBe([])
        ->and($candidate->preview['metrics'])->not->toHaveKey('tc_year');
});

it('keeps negative answers, rejects ambiguous, untyped or non-euro selections and ignores free text', function () {
    $candidate = mapReviewedBenefits([
        'hospitalizationInsurance' => reviewedBenefit('insurance', 'insurance', 'boolean'),
        'bikeLease' => reviewedBenefit('employer_bike', 'mobility', 'boolean'),
        'bonus' => reviewedBenefit('bonus', 'cash', 'amount'),
        'mobilityBudget' => reviewedBenefit('mobility_budget', 'mobility', 'amount'),
    ], [
        ['hospitalizationInsurance', ['valueText' => 'false']], ['bikeLease', ['valueNumeric' => '0']],
        ['bonus', ['valueNumeric' => '0.00']], ['mobilityBudget', ['valueText' => 'private prose']],
        ['mobilityBudget', ['valueNumeric' => '20', 'valueText' => 'no']], ['mobilityBudget', ['currency' => null]],
        ['mobilityBudget', ['currency' => 'USD']], ['bikeLease', ['valueNumeric' => '2']],
        ['mobilityBudget', ['valueNumeric' => '-1']], ['mobilityBudget', ['valueText' => '']],
    ]);

    expect($candidate->preview['input']['benefits'])->toEqual(array_fill_keys(
        ['insurance', 'employer_bike', 'bonus'], ['present' => false]))
        ->and(array_count_values(array_column($candidate->children, 'disposition')))->toEqual(['mapped' => 3, 'held' => 7])
        ->and(json_encode($candidate))->not->toContain('private prose');
});

it('merges the four exact Belgian mirrors once and never prices copied strings', function () {
    $candidate = mapReviewedBenefits(reviewedMirrors(), [
        ['mealVouchers', ['valueNumeric' => '8.50']], ['ecoCheques', ['valueNumeric' => '200.00']],
        ['ecoCheques', ['valueNumeric' => '200']], ['thirteenthMonth', ['valueText' => 'ja']],
        ['groupInsurance', ['valueText' => 'nee']],
    ], ['mealVouchers' => '8.5', 'ecoCheques' => '200', 'thirteenthMonth' => 'ja', 'groupInsurance' => 'nee']);

    expect($candidate->disposition)->toBe('imported')
        ->and($candidate->preview['input']['benefits'])->toEqual([
            'meal_vouchers' => ['present' => true, 'face_value' => '8.50'],
            'eco_vouchers' => ['present' => true, 'annual_amount' => '200.00'],
            'year_end' => ['present' => true], 'pension' => ['present' => false],
        ])->and($candidate->preview['breakdown']['components'])->toBe(['eco_vouchers' => '200.00'])
        ->and(array_column($candidate->children, 'disposition'))->toBe(array_fill(0, 5, 'merged'))
        ->and(array_unique(array_column($candidate->children, 'source_key')))->toHaveCount(5);
});

it('holds mismatches before rounding and removes disputed presence regardless of child order', function () {
    $rules = reviewedMirrors() + ['pensionPlan' => reviewedBenefit('pension', 'retirement', 'amount')];
    $children = [
        ['mealVouchers', ['valueNumeric' => '8.011']], ['ecoCheques', ['valueNumeric' => '0']],
        ['thirteenthMonth', ['valueText' => 'true']], ['groupInsurance', ['valueText' => 'no']],
        ['pensionPlan', ['valueNumeric' => '12']],
    ];
    foreach ([$children, array_reverse($children)] as $ordered) {
        $candidate = mapReviewedBenefits($rules, $ordered, [
            'mealVouchers' => '8.009', 'ecoCheques' => '200', 'thirteenthMonth' => 'yes', 'groupInsurance' => 'no',
        ]);
        expect($candidate->preview['input']['benefits'])->toEqual([
            'meal_vouchers' => ['present' => true], 'year_end' => ['present' => true],
        ])->and($candidate->preview['breakdown']['components'])->toBe([])
            ->and(array_column($candidate->children, 'disposition'))->toBe(array_fill(0, 5, 'held'))
            ->and(array_column($candidate->issues, 'reason'))->toContain('benefit_conflict');
    }
});

it('refuses mirror-only claims when a column, version evidence or recognized answer is missing', function () {
    $candidate = mapReviewedBenefits(reviewedMirrors(), [
        ['mealVouchers', ['valueNumeric' => '8']], ['ecoCheques', ['valueNumeric' => '200']],
        ['thirteenthMonth', ['valueText' => 'unknown payout']], ['groupInsurance', ['valueText' => 'yes']],
    ], [
        'mealVouchers' => '8', 'ecoCheques' => '200', 'thirteenthMonth' => 'unknown payout',
    ], ['meal_face' => false, 'eco_annual' => false]);

    expect($candidate->disposition)->toBe('imported')
        ->and($candidate->preview['input'])->not->toHaveKey('benefits')
        ->and(array_column($candidate->children, 'disposition'))->toBe(array_fill(0, 4, 'held'))
        ->and(json_encode($candidate))->not->toContain('unknown payout');
});

it('requires the reviewed mirror value channel, date and currency and suppresses opposite answers', function () {
    $candidate = mapReviewedBenefits(reviewedMirrors(), [
        ['mealVouchers', ['valueText' => '8']], ['ecoCheques', ['valueNumeric' => '200', 'currency' => 'USD']],
        ['thirteenthMonth', ['valueText' => 'no']], ['groupInsurance', ['valueNumeric' => '1']],
        ['mealVouchers', ['valueNumeric' => '8', 'createdAt' => '2026-12-01']],
    ], ['mealVouchers' => '8', 'ecoCheques' => '200', 'thirteenthMonth' => 'yes', 'groupInsurance' => 'yes']);

    expect($candidate->preview['input']['benefits'])->not->toHaveKey('year_end')
        ->and(array_column($candidate->children, 'disposition'))->toBe(array_fill(0, 5, 'held'))
        ->and(array_column($candidate->children, 'reason'))->toContain('benefit_date_conflict', 'conflicting_component');
});

it('checks the actual definition, worker and country before applying checkbox semantics', function () {
    $candidate = mapReviewedBenefits([
        'insurance' => reviewedBenefit('insurance', 'insurance', 'boolean'),
        'bike' => reviewedBenefit('employer_bike', 'mobility', 'boolean'),
        'bonus' => reviewedBenefit('bonus', 'cash', 'amount'),
        'budget' => reviewedBenefit('mobility_budget', 'mobility', 'amount'),
    ], [['insurance'], ['bike'], ['bonus'], ['budget']], definitions: [
        'insurance' => ['valueType' => 'amount'], 'bike' => ['category' => 'cash'],
        'bonus' => ['countries' => '{NL}'], 'budget' => ['workerTypes' => '{whiteCollar}'],
    ]);
    expect($candidate->preview['input'])->not->toHaveKey('benefits')
        ->and(array_count_values(array_column($candidate->children, 'reason')))->toEqual([
            'benefit_type_conflict' => 2, 'benefit_scope_conflict' => 2,
        ]);
});

it('keeps ordinary presence, amount and option rules strict', function () {
    $candidate = mapReviewedBenefits([
        'ordinary' => reviewedBenefit('insurance', 'insurance', 'boolean', 'presence'),
        'bonus' => ['field' => 'annual_amount'] + reviewedBenefit('bonus', 'cash', 'amount', 'eur_incremental_year'),
        'power' => ['field' => 'energy'] + reviewedBenefit('company_car', 'mobility', 'enum', 'option'),
    ], [
        ['ordinary'], ['ordinary', ['valueText' => 'yes']], ['ordinary', ['currency' => null, 'valueText' => 'false']],
        ['bonus'], ['bonus', ['valueNumeric' => '0']], ['bonus', ['valueNumeric' => '250']],
        ['power', ['valueText' => 'electric']], ['power', ['currency' => null, 'valueText' => 'electric']],
    ]);

    expect($candidate->preview['input']['benefits'])->toEqual([
        'insurance' => ['present' => false], 'bonus' => ['present' => true, 'annual_amount' => '250.00'],
        'company_car' => ['present' => true, 'energy' => 'electric'],
    ])->and(array_count_values(array_column($candidate->children, 'disposition')))->toEqual(['mapped' => 3, 'held' => 5]);
});

it('rejects attempts to use new evidence units outside their declarations', function () {
    $meal = reviewedMirrors()['mealVouchers'];
    $bonus = reviewedBenefit('bonus', 'cash', 'amount');
    foreach ([
        ['mealVouchers', ['field' => 'face_value'] + $meal], ['other', $meal],
        ['mealVouchers', ['component' => 'eco_vouchers'] + $meal], ['mealVouchers', ['type' => 'boolean'] + $meal],
        ['mealVouchers', ['unit' => 'selected'] + $meal], ['mealVouchers', ['category' => 'retirement'] + $meal],
        ['groupInsurance', ['countries' => ['NL']] + reviewedMirrors()['groupInsurance']],
        ['bonus', ['field' => 'annual_amount'] + $bonus], ['bonus', ['type' => 'enum'] + $bonus],
        ['bonus', ['category' => 'insurance'] + $bonus], ['bonus', ['unit' => 'presence'] + $bonus],
        ['bonus', ['versions' => ['99']] + $bonus], ['bonus', ['unit' => 'eur_incremental_year'] + $bonus],
    ] as [$key, $rule]) {
        expect(fn () => new Conventions(['benefits' => [$key => $rule]] + LegacyFixture::POLICY,
            LegacyFixture::CUTOFF))->toThrow(LegacyFailure::class, 'invalid_conventions');
    }
});
