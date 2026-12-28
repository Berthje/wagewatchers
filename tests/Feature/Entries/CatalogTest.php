<?php

declare(strict_types=1);

use App\Domain\Entries\Catalog;
use App\Domain\Entries\EntryService;
use App\Domain\Entries\Packs\MarketPack;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;

it('localises labels across all four locales without changing the supported dimensions', function () {
    app()->setLocale('en');
    $baseline = Catalog::options();
    foreach (['nl' => 'België', 'fr' => 'Belgique', 'de' => 'Belgien', 'nl-BE' => 'België', 'xx' => 'Belgium'] as $locale => $name) {
        app()->setLocale($locale);
        $catalog = Catalog::options();
        expect($catalog['countries']['BE']['label'])->toBe($name)
            ->and(array_map('array_keys', $catalog))->toBe(array_map('array_keys', $baseline));

        $labels = [];
        foreach ($catalog as $key => $choices) {
            if (! in_array($key, ['roles', 'countries', 'packs'], true)) {
                array_push($labels, ...array_values($choices));
            }
        }
        foreach ($catalog['roles'] as $role) {
            $labels[] = $role['label'];
            if (! isset($catalog['families'][$role['family']])) {
                $this->fail('A role lacks a valid family');
            }
        }
        foreach ($catalog['countries'] as $country => $data) {
            array_push($labels, $data['label'], ...array_values($data['regions']));
            foreach ($data['cities'] as $city) {
                $labels[] = $city['label'];
                if (! isset($data['regions'][$city['region']])) {
                    $this->fail('A work city lacks a valid region');
                }
            }

            $pack = $catalog['packs'][$country];
            foreach ($pack['benefits'] as $benefit) {
                $labels[] = $benefit['label'];
                foreach ($benefit['fields'] as $field) {
                    array_push($labels, $field['label'], ...array_values($field['options'] ?? []));
                }
            }
        }
        expect(array_filter($labels, static fn ($value) => ! is_string($value) || trim($value) === ''))->toBe([]);
    }

    app()->setLocale('en');
    expect(Catalog::options())->toBe($baseline);
});

it('supports regional search aliases without accepting a foreign place or arbitrary title as a code', function () {
    $catalog = Catalog::options();
    expect($catalog['roles']['process_operator']['aliases'])->toContain('Procesoperator')
        ->and($catalog['roles']['software_engineer']['aliases'])->toContain('Softwareontwikkelaar')
        ->and($catalog['countries']['BE']['cities']['antwerp']['aliases'])->toContain('Antwerpen', 'Anvers')
        ->and($catalog['countries']['BE']['cities']['ghent']['aliases'])->toContain('Gent', 'Gand')
        ->and($catalog['countries']['NL']['cities']['the_hague']['aliases'])->toContain('Den Haag', "'s-Gravenhage")
        ->and($catalog['countries']['NL']['cities']['den_bosch']['aliases'])->toContain("'s-Hertogenbosch")
        ->and($catalog['packs']['BE']['benefits'])->toHaveKeys(['meal_vouchers', 'company_car', 'mobility_budget'])
        ->and($catalog['packs']['NL']['benefits'])->toHaveKeys(['ikb', 'company_car'])
        ->and($catalog['packs']['NL']['benefits'])->not->toHaveKey('meal_vouchers');
});

it('sends field feedback in the selected language without caching another visitor’s text', function () {
    $errors = [];
    foreach (['en', 'fr', 'nl', 'de'] as $locale) {
        app()->setLocale($locale);
        try {
            (new EntryService)->preview(['gross' => '1.234'] + Example::EMPLOYEE);
            $this->fail('Invalid precision accepted.');
        } catch (ValidationException $error) {
            $errors[] = $error->errors()['gross'][0];
        }
    }
    expect(array_unique($errors))->toHaveCount(4);
});

it('matches published fields to the frozen pack and can persist every field type', function () {
    $service = new EntryService;
    foreach (MarketPack::countries() as $iso) {
        $pack = Catalog::options()['packs'][$iso];
        $definitions = MarketPack::definitions($iso);
        $this->assertDatabaseHas('pack_versions', [
            'country' => $iso,
            'version' => $pack['version'],
            'currency' => $pack['currency'],
            'content_checksum' => hash('sha256', json_encode($definitions, JSON_THROW_ON_ERROR)),
        ]);

        $answers = [];
        foreach ($pack['benefits'] as $code => $description) {
            $answers[$code] = ['present' => true];
            foreach ($description['fields'] as $field => $metadata) {
                $answers[$code][$field] = match ($metadata['type']) {
                    'money', 'decimal' => '0.00',
                    'integer' => 0,
                    'boolean' => true,
                    'choice' => array_key_first($metadata['options']),
                };
            }
        }
        $entry = $service->save([
            'country' => $iso, 'region' => 'country_only', 'city' => null, 'package_complete' => true, 'benefits' => $answers,
        ] + Example::EMPLOYEE);
        expect($entry['warnings'])->toBe([])
            ->and($entry['metrics']['tc_year'])->toBe('48000.00')
            ->and($service->history($entry['series_id']))->toBe([$entry]);
    }

    expect(DB::table('components')->count())->toBe(DB::table('component_definitions')->where('pack_version', MarketPack::VERSION)->count())
        ->and(DB::table('component_values')->count())->toBe(DB::table('component_fields')->where('pack_version', MarketPack::VERSION)->count());
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});
