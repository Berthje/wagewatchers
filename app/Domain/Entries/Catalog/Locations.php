<?php

declare(strict_types=1);

namespace App\Domain\Entries\Catalog;

use App\Domain\Entries\Catalog;
use InvalidArgumentException;

/** The public gazetteer contains no place names entered by visitors. */
final class Locations
{
    public static function markets(): array
    {
        static $markets;

        return $markets ??= self::load('europe');
    }

    private static function load(string $file): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/geography/'.$file.'.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function municipalities(string $iso): array
    {
        static $benelux;

        return ($benelux ??= self::load('locations'))[$iso];
    }

    public static function details(string $iso, int $index): array
    {
        $summary = self::markets()[$iso] ?? throw new InvalidArgumentException('Unknown country.');
        $aliases = array_values(array_unique([$iso, ...$summary['labels'], ...$summary['aliases']]));
        $regions = $provinces = $parents = $centres = $regionAliases = $provinceAliases = [];
        if (isset(Places::COUNTRIES[$iso])) {
            $regions = Catalog::labels(Places::COUNTRIES[$iso]['regions'], $index);
            foreach (Places::COUNTRIES[$iso]['regions'] as $key => $labels) {
                $regionAliases[$key] = $labels;
            }
            foreach (self::municipalities($iso)['provinces'] as $key => $row) {
                $provinces[$key] = $row['labels'][$index];
                $parents[$key] = $row['region'];
                $provinceAliases[$key] = $row['labels'];
                if ($iso === 'NL') {
                    $centres[$key] = $row['centre'];
                }
            }
        } else {
            static $directory;
            $state = ($directory ??= self::load('regions'))[$iso];
            $regions['country_only'] = Places::COUNTRIES['BE']['regions']['country_only'][$index];
            foreach ($state['regions'] as $key => [$labels, $other, $point]) {
                $regions[$key] = is_string($labels) ? $labels : $labels[$index];
                $regionAliases[$key] = [...(array) $labels, ...$other];
                if ($point) {
                    $centres[$key] = $point;
                }
            }
            foreach ($state['provinces'] as $key => [$region, $labels, $other]) {
                $provinces[$key] = is_string($labels) ? $labels : $labels[$index];
                $parents[$key] = $region;
                $provinceAliases[$key] = [...(array) $labels, ...$other];
            }
        }

        return [
            'label' => $summary['labels'][$index], 'aliases' => $aliases, 'currency' => $summary['currency'],
            'regions' => $regions, 'provinces' => $provinces, 'parents' => $parents, 'regionAliases' => $regionAliases,
            'provinceAliases' => $provinceAliases, 'centres' => $centres, 'centre' => $summary['centre'] ?? null,
        ];
    }

    /** At most one large country lives in the worker's lookup cache at any time. */
    public static function cities(string $iso, ?int $locale = null): array
    {
        static $last, $cache;
        $locale ??= Catalog::localeIndex();
        if (! isset(self::markets()[$iso])) {
            return [];
        }
        if ($last === $iso.'_'.$locale) {
            return $cache;
        }
        $cities = [];
        if (isset(Places::COUNTRIES[$iso])) {
            foreach (self::municipalities($iso)['cities'] as $key => $row) {
                $cities[$key] = self::city($row['labels'], $row['aliases'], $row['region'], $row['province'], $row['centre'], $locale);
            }
        } else {
            foreach (self::load($iso)['cities'] as $key => [$region, $province, $labels, $aliases, $point]) {
                $cities[$key] = self::city($labels, $aliases, $region, $province, $point, $locale);
            }
        }
        $last = $iso.'_'.$locale;

        return $cache = $cities;
    }

    private static function city(string|array $labels, array $aliases, string $region, ?string $province, array $centre, int $locale): array
    {
        return [
            'label' => is_string($labels) ? $labels : $labels[$locale], 'region' => $region,
            'province' => $province, 'centre' => $centre,
            'aliases' => array_values(array_unique([...$aliases, ...(array) $labels])),
        ];
    }
}
