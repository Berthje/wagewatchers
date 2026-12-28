<?php

declare(strict_types=1);

use App\Domain\Legacy\Conventions;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyMapper;
use App\Domain\Legacy\SourceReader;
use Carbon\CarbonImmutable;
use Tests\Feature\Legacy\LegacyFixture;

beforeEach(function () {
    $this->fixture = new LegacyFixture;
});
afterEach(function () {
    $this->fixture->close();
});

it('maps only verified monthly base, protects ambiguous net, and keeps origin evidence separate', function () {
    $env = LegacyEnvironment::configured(false);
    $this->fixture->salary([
        'jobTitle' => '  PROCESOPERATOR ', 'mealVouchers' => '10', 'hasCompanyCar' => true,
        'companyCarFuelType' => 'electric', 'companyCarCardScope' => 'belgium',
        'commuteDistance' => '7,50 km', 'commuteTimeMinutes' => 14,
        'ownerToken' => 'synthetic-only', 'editableUntil' => '2026-12-01',
    ]);
    $snapshot = (new SourceReader)->read($env);
    $mapper = new LegacyMapper($env, new Conventions(LegacyFixture::POLICY, LegacyFixture::CUTOFF),
        $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    $candidate = $mapper->map($snapshot->parents[1], false);

    expect($candidate->disposition)->toBe('imported')
        ->and($candidate->ownership)->toBe('unverified')
        ->and($candidate->preview['input'])->toMatchArray([
            'country' => 'BE', 'track' => 'employee', 'gross' => '4000.00', 'net_basis' => 'unknown',
            'region' => 'flanders', 'city' => 'antwerp', 'status' => 'blue_collar', 'age' => '25_34',
            'experience' => '6_10', 'role' => 'process_operator', 'commute_km' => '7.50',
            'commute_minutes' => 14, 'company_size' => '50_249', 'education' => 'bachelor',
        ])->and($candidate->preview['input']['benefits']['meal_vouchers']['face_value'])->toBe('10.00')
        ->and($candidate->preview['input']['benefits']['company_car']['card_scope'])->toBe('domestic')
        ->and($candidate->preview['metrics'])->toBe(['gross_month' => '4000.00', 'gross_year' => '48000.00', 'gross_fte_month' => '4000.00'])
        ->and($candidate->preview['receipt']['net'])->toBeNull()
        ->and($candidate->preview['receipt']['amount'])->toBe('3100.00')
        ->and(json_encode($candidate))->not->toContain('synthetic-only');
});

it('classifies genuine uncertainty, impossibility, missing evidence and withdrawal separately', function () {
    $env = LegacyEnvironment::configured(false);
    $this->fixture->salary();
    $snapshot = (new SourceReader)->read($env);
    $mapper = new LegacyMapper($env, new Conventions(LegacyFixture::POLICY, LegacyFixture::CUTOFF),
        $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    $row = $snapshot->parents[1];

    foreach ([
        [['isManualEntry' => false], 'excluded', 'non_manual'],
        [['isManualEntry' => null], 'held', 'provenance_conflict'],
        [['source' => 'external'], 'held', 'provenance_conflict'],
        [['url_present' => true], 'held', 'provenance_conflict'],
        [['external_activity' => true], 'held', 'provenance_conflict'],
        [['source' => null], 'held', 'provenance_conflict'],
        [['workerType' => 'phdResearcher', 'bursaryAmount' => '2300'], 'held', 'funding_conflict'],
        [['reviewStatus' => 'REJECTED'], 'held', 'historical_visibility'],
        [['entryVersion' => 9], 'held', 'unverified_version'],
        [['currency' => 'USD'], 'held', 'currency_unresolved'],
        [['grossSalary' => 'NaN'], 'quarantined', 'invalid_number'],
        [['age' => -5], 'quarantined', 'invalid_age'],
        [['age' => 17], 'held', 'adult_unverified'],
        [['officialHours' => '0'], 'quarantined', 'outside_amount_range'],
        [['workExperience' => null], 'held', 'experience_unknown'],
        [['workerType' => 'intern'], 'held', 'placement_unresolved'],
        [['workerType' => 'freelancer', 'dayRate' => '750', 'grossSalary' => null, 'netSalary' => null], 'held', 'invoice_entity_unknown'],
    ] as [$changes, $disposition, $issue]) {
        $candidate = $mapper->map($changes + $row, false);
        expect($candidate->disposition)->toBe($disposition)
            ->and(array_column($candidate->issues, 'reason'))->toContain($issue)
            ->and($candidate->preview)->toBeNull();
    }
    expect($mapper->map($row, true)->disposition)->toBe('suppressed')
        ->and($mapper->map(['id' => 2] + $row, false)->disposition)->toBe('held');
});

it('reconciles an explicit fixed-plus-variable split and never sums a total and its parts', function () {
    $env = LegacyEnvironment::configured(false);
    $this->fixture->salary(['fixedGrossSalary' => '3500', 'variableGrossSalary' => '500']);
    $snapshot = (new SourceReader)->read($env);
    $conventions = ['versions' => ['2' => ['gross_basis' => 'fixed_plus_variable'] + LegacyFixture::VERSION]] + LegacyFixture::POLICY;
    $mapper = new LegacyMapper($env, new Conventions($conventions, LegacyFixture::CUTOFF),
        $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    $candidate = $mapper->map($snapshot->parents[1], false);

    expect($candidate->preview['metrics']['gross_month'])->toBe('3500.00')
        ->and($candidate->preview['metrics']['gross_year'])->toBe('42000.00')
        ->and($mapper->map(['grossSalary' => '4001'] + $snapshot->parents[1], false)->disposition)->toBe('held');
});

it('uses one economic line with child lineage, holding conflicts, unpriced keys and wrong currencies', function () {
    $env = LegacyEnvironment::configured(false);
    $fixture = $this->fixture;
    $fixture->salary(['mealVouchers' => '10', 'ecoCheques' => '200']);
    $rules = [];
    foreach ([
        ['meal', 'meal_vouchers', 'face_value', 'eur_per_voucher'],
        ['eco', 'eco_vouchers', 'annual_amount', 'eur_incremental_year'],
        ['bonus', 'bonus', 'annual_amount', 'eur_incremental_year'],
    ] as $i => [$key, $code, $field, $unit]) {
        $rules[$key] = [
            'versions' => ['2'], 'countries' => ['BE'], 'category' => 'cash', 'type' => 'amount',
            'component' => $code, 'field' => $field, 'unit' => $unit,
        ];
        $fixture->source->table('BenefitDefinition')->insert([
            'id' => $i + 1, 'key' => $key, 'category' => 'cash', 'valueType' => 'amount',
            'countries' => '{BE}', 'workerTypes' => '{blueCollar}', 'createdAt' => '2025-01-01',
        ]);
    }

    foreach ([['meal', '10'], ['eco', '250'], ['unknown', '400'], ['bonus', '5000'], ['bonus', '5000'], ['bonus', '2500', 'USD']] as $i => $line) {
        $fixture->source->table('EntryBenefit')->insert([
            'id' => $i + 1, 'salaryEntryId' => 1, 'benefitKey' => $line[0], 'valueNumeric' => $line[1],
            'currency' => $line[2] ?? 'EUR', 'createdAt' => '2026-03-20',
        ]);
    }
    $snapshot = (new SourceReader)->read($env);
    $policy = ['benefits' => $rules] + LegacyFixture::POLICY;
    $mapper = new LegacyMapper($env, new Conventions($policy, LegacyFixture::CUTOFF), $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    $candidate = $mapper->map($snapshot->parents[1], false);

    expect($candidate->disposition)->toBe('imported')
        ->and(array_count_values(array_column($candidate->children, 'disposition')))->toEqual(['mapped' => 1, 'merged' => 2, 'held' => 3])
        ->and($candidate->preview['input']['benefits']['eco_vouchers'])->toBe(['present' => true])
        ->and($candidate->preview['breakdown']['components'])->toBe(['bonus' => '5000.00'])
        ->and($candidate->preview['metrics'])->not->toHaveKey('tc_year');
});
