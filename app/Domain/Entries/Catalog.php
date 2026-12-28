<?php

declare(strict_types=1);

namespace App\Domain\Entries;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Places;
use App\Domain\Entries\Catalog\Roles;
use App\Domain\Entries\Packs\LaunchPack;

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

        foreach (Roles::ALL as $key => [$family, $labels, $aliases]) {
            $options['roles'][$key] = [
                'family' => $family,
                'label' => $labels[$index],
                'aliases' => array_values(array_unique([...$aliases, ...$labels])),
            ];
        }

        foreach (Places::COUNTRIES as $iso => $country) {
            $cities = [];
            foreach ($country['cities'] as $key => [$region, $labels, $aliases]) {
                $cities[$key] = [
                    'label' => $labels[$index],
                    'region' => $region,
                    'aliases' => array_values(array_unique([...$aliases, ...$labels])),
                ];
            }
            $options['countries'][$iso] = [
                'label' => $country['label'][$index],
                'regions' => self::labels($country['regions'], $index),
                'cities' => $cities,
            ];
            $options['packs'][$iso] = LaunchPack::options($iso, $index);
            if (isset($options['packs'][$iso]['benefits']['expenses'])) {
                $options['packs'][$iso]['benefits']['expenses']['label'] = [
                    'Onkostenvergoeding · Other net allowances', 'Overige netto-onkostenvergoedingen',
                    'Autres indemnités nettes de frais', 'Weitere Netto-Aufwandsentschädigungen',
                ][$index];
            }
            $options['status'] = ($options['status'] ?? []) + $options['packs'][$iso]['status'];
        }

        return $options;
    }
}
