<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\Catalog\PersonalProfile;

/** Only this finite vocabulary can reach a public cache key or response. */
final class Selection
{
    private const array DEFAULTS = [
        'country' => 'BE', 'track' => 'employee', 'metric' => 'gross_month', 'include_outliers' => false,
    ];

    /**
     * An explicit invalid choice fails closed. Never strip it and accidentally
     * query a broader cohort. Unknown names and free text are not reflected.
     *
     * @return array{array,bool}
     */
    public static function parse(array $raw, ?int $edition = null): array
    {
        $catalog = Catalog::options();
        $filters = self::DEFAULTS;
        $valid = true;
        $country = $raw['country'] ?? 'BE';
        $choices = self::choices(is_string($country) ? $country : '', $catalog);

        if (isset($raw['city']) && is_string($country) && isset($catalog['countries'][$country])) {
            $choices['city'] = $catalog['countries'][$country]['cities'] ?: Locations::cities($country);
        }

        foreach ($raw as $field => $value) {
            if ($field === 'include_outliers') {
                $value = match ($value) {
                    true, 1, '1', 'true' => true,
                    false, 0, '0', 'false' => false,
                    default => null,
                };
                if ($value !== null) {
                    $filters[$field] = $value;

                    continue;
                }
            } elseif ($field === 'year') {
                if ((is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{3}$/D', (string) $value)) {
                    $filters[$field] = (int) $value;

                    continue;
                }
            } elseif (is_string($value) && isset($choices[$field][$value])) {
                $filters[$field] = $value;

                continue;
            }
            $valid = false;
        }

        if ($edition !== null) {
            $valid = $valid && $edition >= 1000 && $edition <= 9999 && ($filters['year'] ?? $edition) === $edition;
            $filters['year'] = $edition;
        }

        return [$filters, $valid && self::compatible($filters, $catalog)];
    }

    public static function compatible(array $filters, array $catalog): bool
    {
        $area = $catalog['countries'][$filters['country']] ?? null;
        if ($area === null || isset($filters['hours_band'], $filters['weekly_hours']) || isset($filters['work_mode'], $filters['telework_days'])
            || ($filters['track'] !== 'employee' && (isset($filters['hours_band']) || isset($filters['weekly_hours']) || isset($filters['telework_days']) || isset($filters['status'])))) {
            return false;
        }
        foreach (['age' => PersonalProfile::AGES, 'experience' => PersonalProfile::EXPERIENCE] as $facet => $ranges) {
            if (isset($filters[$facet.'_years'], $filters[$facet])
                && PersonalProfile::band((int) substr($filters[$facet.'_years'], 1), $ranges) !== $filters[$facet]) {
                return false;
            }
        }
        if (isset($filters['province'], $filters['region']) && ($area['parents'][$filters['province']] ?? null) !== $filters['region']) {
            return false;
        }
        if (isset($filters['city']) && (isset($filters['region']) || isset($filters['province']))) {
            $city = ($area['cities'] ?: Locations::cities($filters['country']))[$filters['city']] ?? [];
            if (array_diff_assoc(array_intersect_key($filters, ['region' => true, 'province' => true]), $city)) {
                return false;
            }
        }

        return in_array($filters['metric'], ReleasePolicy::METRICS[$filters['track']] ?? [], true)
            && (! isset($filters['role'], $filters['family'])
                || ($catalog['roles'][$filters['role']]['family'] ?? null) === $filters['family']);
    }

    /** Mirror one Explore menu action. A change replaces the dependent fields in the same click. */
    public static function replace(array $filters, string $field, string $value): array
    {
        if (in_array($field, ['track', 'region', 'province'], true) && ($filters[$field] ?? null) === $value) {
            return $filters;
        }
        $remove = match ($field) {
            'role' => ['family'], 'family' => ['role'],
            'weekly_hours' => ['hours_band'], 'hours_band' => ['weekly_hours'],
            'telework_days' => ['work_mode'], 'work_mode' => ['telework_days'],
            'age' => ['age_years'], 'age_years' => ['age'],
            'experience' => ['experience_years'], 'experience_years' => ['experience'],
            'region' => ['province', 'city'], 'province' => ['city'],
            'track' => ['status', 'hours_band', 'weekly_hours', 'telework_days', 'benefit'],
            default => [],
        };
        $next = [$field => $value] + array_diff_key($filters, array_flip($remove));
        if ($field === 'track' && ! in_array($next['metric'], ReleasePolicy::METRICS[$value], true)) {
            $next['metric'] = ReleasePolicy::METRICS[$value][0];
        }

        return $next;
    }

    public static function choices(string $country, array $catalog): array
    {
        return [
            ...array_intersect_key($catalog, array_flip(ReleasePolicy::FACETS)),
            'country' => $catalog['countries'],
            'track' => $catalog['tracks'],
            'metric' => $catalog['metrics'],
            'family' => $catalog['families'],
            'role' => $catalog['roles'],
            'region' => $catalog['countries'][$country]['regions'] ?? [],
            'benefit' => $catalog['packs'][$country]['benefits'] ?? [],
            'status' => $catalog['packs'][$country]['status'] ?? [],
            'city' => [],
            'province' => $catalog['countries'][$country]['provinces'] ?? [],
        ];
    }

    public static function root(string $country, string $track, string $metric, int $year, bool $inclusive): string
    {
        return implode('|', [$country, $track, $metric, $year, (int) $inclusive]);
    }

    public static function scope(array $filters): string
    {
        return self::root(
            $filters['country'], $filters['track'], $filters['metric'], $filters['year'] ?? 0, $filters['include_outliers'],
        );
    }

    public static function facets(array $filters): array
    {
        $dimensions = array_intersect_key($filters, array_flip(ReleasePolicy::FACETS));
        if (isset($dimensions['role'])) {
            // Compatibility was checked before canonicalising this redundancy.
            unset($dimensions['family']);
        }

        if (isset($dimensions['city'])) {
            unset($dimensions['province'], $dimensions['region']);
        }
        if (isset($dimensions['province'])) {
            unset($dimensions['region']);
        }
        foreach (['age', 'experience'] as $name) {
            if (isset($dimensions[$name.'_years'])) {
                unset($dimensions[$name]);
            }
        }

        return $dimensions;
    }

    public static function key(array $dimensions): string
    {
        ksort($dimensions);

        return http_build_query($dimensions, '', '&', PHP_QUERY_RFC3986);
    }
}
