<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Catalog;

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
        return in_array($filters['metric'], ReleasePolicy::METRICS[$filters['track']] ?? [], true)
            && (! isset($filters['role'], $filters['family'])
                || ($catalog['roles'][$filters['role']]['family'] ?? null) === $filters['family']);
    }

    public static function choices(string $country, array $catalog): array
    {
        return [
            'country' => $catalog['countries'],
            'track' => $catalog['tracks'],
            'metric' => $catalog['metrics'],
            'family' => $catalog['families'],
            'role' => $catalog['roles'],
            'region' => $catalog['countries'][$country]['regions'] ?? [],
            'benefit' => $catalog['packs'][$country]['benefits'] ?? [],
            ...array_intersect_key($catalog, array_flip(ReleasePolicy::FACETS)),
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

        return $dimensions;
    }

    public static function key(array $dimensions): string
    {
        ksort($dimensions);

        return http_build_query($dimensions, '', '&', PHP_QUERY_RFC3986);
    }
}
