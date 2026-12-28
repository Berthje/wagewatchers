<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\Catalog\Places;
use App\Domain\Entries\Catalog\Roles;
use Normalizer;

/** Exact, punctuation-aware aliases. Ambiguity resolves to a coarser choice. */
final class LegacyAliases
{
    private static array $lookup = [];

    public static function fold(?string $text): string
    {
        $normalized = Normalizer::normalize($text ?? '', Normalizer::FORM_KC);

        return mb_convert_case(trim(preg_replace('/\s+/u', ' ', $normalized)), MB_CASE_FOLD, 'UTF-8');
    }

    public static function country(?string $name): ?string
    {
        return match (self::fold($name)) {
            'be', 'belgië', 'belgie', 'belgium', 'belgique', 'belgien' => 'BE',
            'nl', 'nederland', 'netherlands', 'the netherlands', 'pays-bas', 'niederlande' => 'NL',
            default => null,
        };
    }

    public static function role(?string $name): ?string
    {
        return self::find('roles', $name, static fn () => array_map(
            static fn (array $role): array => [...$role[1], ...$role[2]], Roles::all()
        ));
    }

    public static function sector(?string $name): ?string
    {
        return self::find('sector', $name, static fn () => Choices::GROUPS['sector']);
    }

    public static function education(?string $name): ?string
    {
        return match (self::fold($name)) {
            'bsc', 'b.sc.', 'ba', 'bachelor’s', 'bachelors' => 'bachelor',
            'msc', 'm.sc.', 'ma', 'master’s', 'masters' => 'master',
            'phd', 'ph.d.', 'doctoraat', 'doctorat' => 'doctorate',
            'mbo', 'beroepsopleiding' => 'vocational',
            'high school', 'secondair', 'secundair', 'secondaire' => 'secondary',
            default => self::find('education', $name, static fn () => Choices::GROUPS['education']),
        };
    }

    public static function region(string $country, ?string $name): ?string
    {
        if ($country === 'BE') {
            $broad = match (self::fold($name)) {
                'antwerpen', 'anvers', 'antwerp', 'west-vlaanderen', 'oost-vlaanderen',
                'vlaams-brabant', 'flemish brabant', 'limburg', 'east flanders', 'west flanders' => 'flanders',
                'brabant wallon', 'walloon brabant', 'liège', 'liege', 'luik',
                'hainaut', 'henegouwen', 'namur', 'namen', 'luxembourg' => 'wallonia',
                'brussel', 'bruxelles', 'brussels', 'brüssel' => 'brussels',
                default => null,
            };
            if ($broad !== null) {
                return $broad;
            }
        }

        return self::find('regions_'.$country, $name, static fn () => Places::COUNTRIES[$country]['regions']);
    }

    public static function province(string $country, string $region, ?string $name): ?string
    {
        $choices = Locations::details($country, 0);
        $match = self::find('provinces_'.$country, $name, static fn () => $choices['provinceAliases']);

        return $match !== null && $choices['parents'][$match] === $region ? $match : null;
    }

    public static function city(string $country, string $region, ?string $name): ?string
    {
        $curated = self::find('principal_'.$country, $name, static fn () => array_map(
            static fn (array $place): array => [...$place[1], ...$place[2]], Places::COUNTRIES[$country]['cities']
        ));
        if ($curated !== null) {
            return Places::COUNTRIES[$country]['cities'][$curated][0] === $region ? $curated : null;
        }

        return self::find('cities_'.$country.'_'.$region, $name, static fn () => array_map(
            static fn (array $place): array => $place['aliases'],
            array_filter(Locations::cities($country), static fn (array $city): bool => $city['region'] === $region)
        ));
    }

    public static function size(?string $value): ?string
    {
        $value = self::fold($value);
        if (isset(Choices::GROUPS['company_size'][$value])) {
            return $value;
        }
        if (! preg_match('/\A([1-9]\d{0,7})(?:\s*[-–]\s*([1-9]\d{0,7})|(\+))?\z/u', $value, $match)) {
            return null;
        }
        $min = (int) $match[1];
        $max = isset($match[3]) ? PHP_INT_MAX : (int) ($match[2] ?? $min);
        foreach (['1_9' => [1, 9], '10_49' => [10, 49], '50_249' => [50, 249],
            '250_999' => [250, 999], '1000_plus' => [1000, PHP_INT_MAX]] as $key => [$low, $high]) {
            if ($low <= $min && $min <= $max && $max <= $high) {
                return $key;
            }
        }

        return null;
    }

    public static function boolean(?string $value): ?bool
    {
        return match (self::fold($value)) {
            'ja', 'oui', 'yes', 'true', '1' => true,
            'nee', 'non', 'no', 'nein', 'false', '0' => false,
            default => null,
        };
    }

    private static function find(string $group, ?string $value, callable $rows): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! isset(self::$lookup[$group])) {
            $dictionary = [];
            foreach ($rows() as $key => $labels) {
                foreach ([$key, ...$labels] as $alias) {
                    $folded = self::fold($alias);
                    $dictionary[$folded][$key] = true;
                }
            }
            self::$lookup[$group] = $dictionary;
        }

        $candidates = self::$lookup[$group][self::fold($value)] ?? [];

        return count($candidates) === 1 ? array_key_first($candidates) : null;
    }
}
