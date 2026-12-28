<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Legacy\LegacyAliases;
use App\Domain\Legacy\LegacyFailure;
use SensitiveParameter;

/** Deterministic, closed vocabulary. It never uses salary, age or work experience to infer any category. */
final class ProfileReview
{
    private const array STUDIES = [
        'engineering' => 'engineering', 'sciences' => 'sciences', 'computerScience' => 'computing',
        'business' => 'business', 'economics' => 'economics', 'socialSciences' => 'social_sciences',
        'arts' => 'arts', 'humanities' => 'humanities', 'law' => 'law', 'healthcare' => 'health',
        'medicine' => 'medicine', 'education' => 'education',
    ];

    /** Only approximate size intervals reported on the actual forms. */
    private static function size(?string $value): ?string
    {
        return match (LegacyAliases::fold($value)) {
            '1-10' => '1_10', '11-50' => '11_50', '51-200' => '51_200', '201-500' => '201_500',
            '501-1k', '501-1000' => '501_plus',
            '1000+', '1k-5k', '5k-10k', '10k-50k', '50k-100k', '100k-500k', '500k+' => '1000_plus',
            default => null,
        };
    }

    /** At most a province from an explicitly entered place, never an address, postcode or residence. */
    private static function province(array $row, object $original): ?string
    {
        if ($original->province !== null || $original->region === 'country_only') {
            return $original->province;
        }
        // Unversioned submissions asked for the city of work directly. A later
        // location-detail choice, refusal or unknown convention takes precedence.
        if (($row['entryVersion'] ?? null) !== null || ($row['locationGranularity'] ?? null) !== null
            || empty($row['workCity'])) {
            return null;
        }
        $code = LegacyAliases::city($original->country, $original->region, $row['workCity']);
        if ($code === null) {
            return null;
        }
        $city = Locations::cities($original->country)[$code] ?? null;

        return ($city['region'] ?? null) === $original->region ? ($city['province'] ?? null) : null;
    }

    /** Only named degrees matching the submitted level and country carry a subject. */
    private static function study(?array $degree, ?string $field, string $country, ?string $education): ?string
    {
        if ($degree === null || (($degree['countries'] ?? null) !== null && ! in_array($country, $degree['countries'], true))) {
            return null;
        }
        $level = match ($degree['level'] ?? null) {
            'bachelor' => 'bachelor', 'master' => 'master', 'phd' => 'doctorate', default => null,
        };

        return $level !== null && $education === $level ? (self::STUDIES[$field] ?? null) : null;
    }

    public static function classify(
        #[SensitiveParameter] array $row,
        #[SensitiveParameter] object $original,
        #[SensitiveParameter] ?array $degree,
        ?string $field,
        ?string $telework,
        #[SensitiveParameter] ?string $description = null,
    ): array {
        $country = $original->country;
        $catalog = Catalog::options();
        $sector = $original->sector ?? match (LegacyAliases::fold($row['sector'] ?? null)) {
            'realestate', 'real estate' => 'real_estate',
            'entertainment' => 'entertainment',
            'port' => 'logistics',
            default => null,
        };
        $education = $original->education;
        if ($education === 'withheld' && LegacyAliases::fold($row['education'] ?? null) === 'professional') {
            $education = 'professional_degree';
        }
        if (in_array($education, ['withheld', 'other'], true)) {
            $education = null;
        }
        $occupation = OccupationReview::classify($row['jobTitle'] ?? null, $country, $sector, $original->role);
        $profile = [
            'role' => $occupation['role'], 'family' => $occupation['family'] ?? OccupationReview::describedFamily($row['jobTitle'] ?? null, $description),
            'sector' => $sector === 'other' ? null : $sector,
            'company_size' => self::size($row['employeeCount'] ?? null) ?? $original->company_size,
            'seniority' => $original->seniority ?? $occupation['seniority'],
            'telework_days' => $telework !== null && preg_match('/\A(?:[0-6](?:\.\d{1,2})?|7(?:\.0{1,2})?)\z/', $telework)
                ? number_format((float) $telework, 2, '.', '') : null,
            'education' => $education,
            'study' => $original->study ?? self::study($degree, $field, $country, $education),
            'province' => self::province($row, $original),
        ];

        foreach ($profile as $name => $value) {
            if ($value === null || $name === 'telework_days') {
                continue;
            }
            $allowed = match ($name) {
                'role' => $catalog['roles'],
                'family' => $catalog['families'],
                'province' => $catalog['countries'][$country]['provinces'],
                default => $catalog[$name],
            };
            LegacyFailure::unless(isset($allowed[$value]), 'unknown_classification');
        }
        LegacyFailure::unless($profile['role'] === null || $catalog['roles'][$profile['role']]['family'] === $profile['family'], 'conflicting_family');
        LegacyFailure::unless($profile['province'] === null || $catalog['countries'][$country]['parents'][$profile['province']] === $original->region, 'conflicting_region');

        return $profile;
    }
}
