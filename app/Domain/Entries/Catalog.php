<?php

declare(strict_types=1);

namespace App\Domain\Entries;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\Catalog\PersonalProfile;
use App\Domain\Entries\Catalog\Roles;
use App\Domain\Entries\Catalog\RoleTitles;
use App\Domain\Entries\Packs\MarketPack;

final class Catalog
{
    /** Localised, public form metadata. Contains no submitted labels or private values. */
    public static function options(): array
    {
        static $cache = [];

        $index = self::localeIndex();

        return $cache[$index] ??= self::build($index);
    }

    /** Translation columns are English, Dutch, French, German, in that order. */
    public static function localeIndex(): int
    {
        $language = strtolower(explode('-', str_replace('_', '-', app()->getLocale()))[0]);

        return ['en' => 0, 'nl' => 1, 'fr' => 2, 'de' => 3][$language] ?? 0;
    }

    public static function labels(array $rows, int $index): array
    {
        return array_map(static fn (array $row): string => $row[$index], $rows);
    }

    private static function build(int $index): array
    {
        $options = [];
        foreach (Choices::GROUPS as $dimension => $rows) {
            $options[$dimension] = self::labels($rows, $index);
        }

        $options['study'] = self::labels(PersonalProfile::STUDIES, $index);
        $options['age_years'] = PersonalProfile::exact(18, 120, $index);
        $options['experience_years'] = PersonalProfile::exact(0, 110, $index);

        foreach (Roles::all() as $key => [$family, $labels, $aliases]) {
            $options['roles'][$key] = [
                'family' => $family,
                'label' => $labels[$index],
                'aliases' => array_values(array_unique([...$aliases, ...$labels])),
            ];
        }

        foreach (MarketPack::countries() as $iso) {
            $options['countries'][$iso] = Locations::details($iso, $index) + [
                'cities' => in_array($iso, ['BE', 'NL'], true) ? Locations::cities($iso, $index) : [],
            ];
            $options['packs'][$iso] = MarketPack::options($iso, $index);
            $options['status'] = ($options['status'] ?? []) + $options['packs'][$iso]['status'];
        }

        return $options;
    }

    /** All large vocabularies are fetched by fixed, anonymous paths. Never submit the search text. */
    public static function directory(string $part): array
    {
        $catalog = self::options();
        if ($part === 'jobs') {
            return ['roles' => $catalog['roles']];
        }
        if (str_starts_with($part, 'terms-')) {
            $country = substr($part, 6);
            abort_unless(isset($catalog['countries'][$country]), 404);

            return ['terms' => Roles::terms($country, self::localeIndex())];
        }
        abort_unless(isset($catalog['countries'][$part]), 404);

        return [
            'countries' => [$part => ['cities' => Locations::cities($part)] + $catalog['countries'][$part]],
            'packs' => [$part => $catalog['packs'][$part]],
        ];
    }

    /** No private vocabulary or follow-up request per post, including on mixed-country pages. */
    public static function posts(array $posts, array $filters = [], array $available = []): array
    {
        $all = self::options();
        $roles = array_filter([...array_column($posts, 'role'), ...($available['role'] ?? [])]);
        $options = self::client($filters, ['options' => ['role' => $roles]]);
        $countries = array_column($posts, 'country');
        if (isset($filters['country'])) {
            $countries[] = $filters['country'];
        }
        $options['packs'] = array_intersect_key($all['packs'], array_fill_keys($countries, true));

        return $options;
    }

    /** Send just the labels required for the initial HTML, including deep links and published rows. */
    public static function client(array $filters = [], array $report = [], array $rows = []): array
    {
        $options = self::options();
        $iso = $filters['country'] ?? 'BE';
        $roles = array_diff_key(Roles::ALL, RoleTitles::ADDITIONAL)
            + array_fill_keys($report['options']['role'] ?? [], true);
        $cities = [$iso => array_fill_keys($report['options']['city'] ?? [], true)];
        foreach ([$filters, ...($report['alternatives'] ?? []), ...array_column($rows, 'filters')] as $entry) {
            $roles[$entry['role'] ?? ''] = true;
            if (isset($entry['city'])) {
                $cities[$entry['country'] ?? $iso][$entry['city']] = true;
            }
        }
        foreach ($report['locations'] ?? [] as $point) {
            if ($point['kind'] === 'city') {
                $cities[$point['country']][$point['code']] = true;
            }
        }
        $options['roles'] = array_intersect_key($options['roles'], $roles);
        // Keep full search terms for visible role comparisons. Contributions
        // fetch the complete public directory, independent of the typed title.
        foreach (array_intersect_key(RoleTitles::ACCEPTED, $options['roles']) as $key => $terms) {
            if (! in_array($key, $report['options']['role'] ?? [], true)) {
                $options['roles'][$key]['aliases'] = array_values(array_diff($options['roles'][$key]['aliases'], $terms));
            }
        }
        foreach ($options['countries'] as $key => $country) {
            $selectedCities = empty($cities[$key]) ? [] : array_intersect_key(Locations::cities($key), $cities[$key]);
            if ($key !== $iso) {
                $country = array_intersect_key($country, array_flip(['label', 'currency', 'aliases', 'centre']));
                $country += ['regions' => [], 'provinces' => [], 'parents' => [], 'centres' => []];
                if (! empty($report['countries'][$key]['benefits'])) {
                    $codes = $report['countries'][$key]['benefits'];
                    $options['packs'][$key]['benefits'] = array_intersect_key($options['packs'][$key]['benefits'], $codes);
                } else {
                    unset($options['packs'][$key]);
                }
            }
            $country['cities'] = $selectedCities;
            $options['countries'][$key] = $country;
        }
        foreach ($report['locations'] ?? [] as $point) {
            if ($point['kind'] !== 'region' || $point['country'] === $iso) {
                continue;
            }
            $key = $point['country'];
            $region = $point['code'];
            $details = self::options()['countries'][$key];
            $options['countries'][$key]['regions'][$region] = $details['regions'][$region] ?? null;
            $options['countries'][$key]['centres'][$region] = $details['centres'][$region] ?? null;
        }

        return $options;
    }
}
