<?php

declare(strict_types=1);

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\EntryService;
use App\Domain\Entries\Packs\MarketPack;
use App\Domain\Publications\Selection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;

it('offers all European work countries including the UK with verified native money and local terms', function () {
    $reference = explode(' ', 'AD AL AM AT AZ BA BE BG BY CH CY CZ DE DK EE ES FI FR GB GE GR HR HU IE IS IT KZ LI LT LU LV MC MD ME MK MT NL NO PL PT RO RS RU SE SI SK SM TR UA VA XK');
    $markets = MarketPack::countries();
    sort($markets);
    expect($markets)->toEqual($reference);
    $catalog = Catalog::options();
    $codes = ['GB' => 'GBP', 'BG' => 'EUR', 'CH' => 'CHF', 'KZ' => 'KZT', 'CZ' => 'CZK', 'DK' => 'DKK', 'XK' => 'EUR', 'TR' => 'TRY', 'UA' => 'UAH', 'PL' => 'PLN'];
    expect(count($catalog['roles']))->toBeGreaterThan(3000)
        ->and($catalog['roles']['dentist']['label'])->toBe('Dentist')
        ->and($catalog['roles'])->not->toHaveKey('esco_2261_1')
        ->and($catalog['countries']['GB']['aliases'])->toContain('UK')
        ->and($catalog['countries']['BE']['cities'])->toHaveCount(565)
        ->and($catalog['countries']['NL']['cities'])->toHaveCount(342)
        ->and($catalog['packs']['GB']['period'])->toBe('year')
        ->and($catalog['packs']['GB']['benefits'])->toHaveKeys(['london_weighting', 'pension', 'season_ticket_loan'])
        ->and($catalog['packs']['PT']['benefits'])->toHaveKeys(['holiday_pay', 'year_end', 'lunch'])
        ->and($catalog['packs']['DE']['benefits'])->toHaveKeys(['savings_plan', 'year_end']);
    foreach ($markets as $code) {
        $country = $catalog['countries'][$code];
        $pack = $catalog['packs'][$code];
        expect($country['label'])->not->toBe('')
            ->and($pack['currency'])->toBe($codes[$code] ?? $country['currency'])
            ->and($pack['benefits'])->toHaveKeys(['equity', 'share_purchase', 'stock_options', 'future_equity'])
            ->and($country['regions'])->toHaveKey('country_only');
        if ($source = MarketPack::source($code)) {
            foreach ($source['benefits'] as $name => $item) {
                expect($pack['benefits'][$name]['local'])->toBe($item['local'])
                    ->and($source['sources'][$item['source']]['url'])->toStartWith('https://')
                    ->and($item['labels'])->toHaveCount(4)
                    ->and($item['help'])->toHaveCount(4);
            }
        }
        foreach (Locations::cities($code) as $key => $city) {
            if (! isset($country['regions'][$city['region']]) || $city['province'] &&
                ($country['parents'][$city['province']] ?? null) !== $city['region']) {
                $this->fail("Broken geography in {$code}/{$key}");
            }
        }
    }
});

it('preserves personal details and prices only delivered stock and country extras, in pounds', function () {
    $service = new EntryService;
    $entry = $service->save([
        'country' => 'GB', 'region' => 'r6269131', 'city' => 'c2643743', 'role' => 'dentist',
        'experience' => null, 'age' => null, 'age_years' => 47, 'experience_years' => '25',
        'education' => 'bachelor', 'study' => 'health',
        'additional_degrees' => [['education' => 'master', 'study' => 'business'], ['education' => 'doctorate']],
        'period' => 'year', 'gross' => '77000', 'package_complete' => true,
        'benefits' => [
            'equity' => ['present' => true, 'annual_amount' => '2000.50', 'units' => '17.25'],
            'share_purchase' => ['present' => true, 'annual_amount' => '500'],
            'stock_options' => ['present' => true, 'annual_amount' => '730.80', 'units' => '10'],
            'future_equity' => ['present' => true, 'grant' => '90000', 'years' => '3.5'],
            'london_weighting' => ['present' => true, 'annual_amount' => '2500'],
            'season_ticket_loan' => ['present' => true],
            'expenses' => ['present' => true, 'monthly_amount' => '100'],
        ],
    ] + Example::EMPLOYEE + Example::DEPOSIT);
    expect($entry['input']['age'])->toBe('45_54')
        ->and($entry['input']['age_years'])->toBe(47)
        ->and($entry['input']['experience'])->toBe('25_29')
        ->and($entry['input']['experience_years'])->toBe(25)
        ->and($entry['input']['province'])->toBe('p2648110')
        ->and($entry['metrics']['gross_month'])->toBe('6416.67')
        ->and($entry['metrics']['net_month'])->toBe('2700.00')
        ->and($entry['metrics']['tc_year'])->toBe('82731.30')
        ->and($entry['breakdown']['gross_cash_year'])->toBe('79500.00')
        ->and($entry['breakdown']['excluded'])->toContain('expenses', 'future_equity', 'season_ticket_loan')
        ->and($entry['input']['additional_degrees'])->toHaveCount(2)
        ->and($service->history($entry['series_id']))->toBe([$entry])
        ->and(DB::table('revisions')->value('currency'))->toBe('GBP')
        ->and(DB::table('component_values')->where('kind', 'money')->distinct()->pluck('currency')->all())->toBe(['GBP']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('accepts a range without fabricating a precise number or completing an unpriced stock award', function () {
    $service = new EntryService;
    $example = $service->preview([
        'experience' => '25_29', 'age' => 'withheld', 'package_complete' => true,
        'benefits' => ['equity' => ['present' => true, 'units' => '25']],
    ] + Example::EMPLOYEE);
    expect($example['input'])->not->toHaveKeys(['experience_years', 'age_years'])
        ->and($example['breakdown']['unpriced'])->toContain('equity')
        ->and($example['metrics'])->not->toHaveKey('tc_year')
        ->and($example['metrics']['gross_year'])->toBe('48000.00');
});

it('separates mobility from gross cash and the net deposit across markets', function (
    string $country, string $component, string $amount, string $cash, string $total,
) {
    $entry = (new EntryService)->preview([
        'country' => $country, 'region' => 'country_only', 'city' => null,
        'period' => 'year', 'gross' => '50000', 'package_complete' => true,
        'benefits' => [$component => ['present' => true, 'annual_amount' => $amount]],
    ] + Example::EMPLOYEE + Example::DEPOSIT);

    expect($entry['metrics']['gross_year'])->toBe('50000.00')
        ->and($entry['metrics']['net_month'])->toBe('2700.00')
        ->and($entry['breakdown']['gross_cash_year'])->toBe($cash)
        ->and($entry['metrics']['tc_year'])->toBe($total)
        ->and($entry['metrics']['tc_without_mobility_year'])->toBe('50000.00');
})->with([
    'UK car allowance' => ['GB', 'car_allowance', '4000', '54000.00', '54000.00'],
    'Liechtenstein parking waiver' => ['LI', 'parking_waiver', '450', '50450.00', '50450.00'],
    'Swiss travelcard' => ['CH', 'travelcard', '2000', '50000.00', '52000.00'],
    'German employer bike' => ['DE', 'employer_bike', '640.40', '50000.00', '50640.40'],
]);

it('keeps distinct stock and savings awards of equal value without treating them as cash', function () {
    $entry = (new EntryService)->preview([
        'country' => 'FR', 'region' => 'country_only', 'city' => null, 'package_complete' => true,
        'benefits' => [
            'savings_plan' => ['present' => true, 'annual_amount' => '500'],
            'share_purchase' => ['present' => true, 'annual_amount' => '500'],
            'equity' => ['present' => true, 'annual_amount' => '500'],
            'stock_options' => ['present' => true, 'annual_amount' => '500'],
            'future_equity' => ['present' => true, 'grant' => '2000'],
        ],
    ] + Example::EMPLOYEE);

    expect($entry['metrics']['tc_year'])->toBe('50000.00')
        ->and($entry['metrics']['tc_without_mobility_year'])->toBe('50000.00')
        ->and($entry['breakdown']['gross_cash_year'])->toBe('48000.00')
        ->and($entry['breakdown']['excluded'])->toBe(['future_equity']);
});

it('does not accept inconsistent profile details, currency transitions or invalid geography', function (array $invalid) {
    expect(fn () => (new EntryService)->preview($invalid + Example::EMPLOYEE))->toThrow(ValidationException::class);
})->with([
    'incorrect experience band' => [['experience_years' => 25]],
    'under age' => [['age' => null, 'age_years' => 17]],
    'implausible history' => [['age' => null, 'age_years' => 18, 'experience' => null, 'experience_years' => 25]],
    'years must be whole' => [['age' => null, 'age_years' => '38.5']],
    'unknown field' => [['study' => 'some school']],
    'hidden primary degree' => [['education' => 'withheld', 'additional_degrees' => [['education' => 'bachelor']]]],
    'embedded unstructured details' => [['additional_degrees' => [['education' => 'master', 'name' => 'Private']]]],
    'missing degree' => [['additional_degrees' => [['study' => 'health']]]],
    'unbounded qualifications' => [['additional_degrees' => array_fill(0, 13, ['education' => 'master'])]],
    'Brussels city in Antwerp' => [['province' => 'brussels']],
    'London in Belgium' => [['city' => 'c2643743']],
    'Bulgarian currency before changeover' => [['country' => 'BG', 'region' => 'country_only', 'city' => null, 'effective_month' => '2025-12']],
]);

it('keeps vocabulary links anonymous, accepts aliases locally and rejects inconsistent public filters', function () {
    $this->getJson('/api/vocabulary/fr/GB')->assertOk()->assertJsonPath('countries.GB.label', 'Royaume-Uni')
        ->assertJsonPath('countries.GB.cities.c2643743.label', 'Londres')->assertJsonMissingPath('roles');
    $this->getJson('/api/vocabulary/nl/jobs')->assertOk()->assertJsonPath('roles.dentist.label', 'Tandarts');
    $this->getJson('/api/vocabulary/en/terms-GB')->assertOk()->assertJsonMissingPath('countries');
    $this->getJson('/api/vocabulary/en/terms-XX')->assertNotFound();
    $this->getJson('/api/vocabulary/de/GB-unknown')->assertNotFound();
    $client = Catalog::client(['country' => 'GB', 'city' => 'c2643743']);
    expect($client['countries']['GB']['cities'])->toHaveCount(1)
        ->and($client['countries']['BE']['cities'])->toBeEmpty()
        ->and(count($client['roles']))->toBeLessThan(150)
        ->and(Selection::parse(['country' => 'GB', 'city' => 'c2643743', 'experience_years' => 'y25', 'age_years' => 'y47'])[1])->toBeTrue()
        ->and(Selection::parse(['country' => 'DE', 'city' => 'c2643743'])[1])->toBeFalse()
        ->and(Selection::parse(['experience' => '3_5', 'experience_years' => 'y25'])[1])->toBeFalse()
        ->and(Selection::parse(['age_years' => 'y17'])[1])->toBeFalse();
});
