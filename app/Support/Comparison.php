<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\Selection;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class Comparison
{
    /** Public readers get one fixed period and only the matched values used in the YoY stories. */
    public static function publicReport(array $report): array
    {
        unset($report['options']['year'], $report['years']);
        if (isset($report['previous'])) {
            $prior = $report['previous'];
            $shared = array_intersect_key($report['benefits'], $prior['benefits'], $report['benefit_samples'], $prior['benefit_samples']);
            $report['previous'] = [
                'p50' => $prior['p50'], 'sample' => $prior['sample'],
                'benefits' => array_intersect_key($prior['benefits'], $shared),
                'benefit_samples' => array_intersect_key($prior['benefit_samples'], $shared),
            ];
        }
        foreach ($report['tracks'] ?? [] as $track => $summary) {
            if (isset($summary['previous'])) {
                $report['tracks'][$track]['previous'] = array_intersect_key($summary['previous'], ['p50' => true, 'sample' => true]);
            }
        }

        return $report;
    }

    /** Strict projection keeps free text, pay, key material and other private state out of Inertia URLs. */
    public static function filters(array $source, bool $edition = false): array
    {
        $catalog = Catalog::options();
        $country = $source['country'] ?? 'BE';
        $track = $source['track'] ?? 'employee';
        if (! is_string($country) || ! isset($catalog['countries'][$country])
            || ! is_string($track) || ! isset(ReleasePolicy::METRICS[$track])) {
            throw new BadRequestHttpException;
        }

        $metrics = ReleasePolicy::METRICS[$track];
        $metric = $source['metric'] ?? ($edition && $track === 'employee' ? 'gross_year' : $metrics[0]);
        $outliers = $source['include_outliers'] ?? false;
        if (! in_array($metric, $metrics, true) ||
            ! in_array($outliers, [true, false, 'true', 'false', 0, 1, '1', '0'], true)) {
            throw new BadRequestHttpException;
        }
        $filters = compact('country', 'track', 'metric') + ['include_outliers' => in_array($outliers, [true, 'true', 1, '1'], true)];

        foreach (array_diff_key($source, $filters) as $key => $value) {
            if (! in_array($key, ReleasePolicy::FACETS, true) || ! is_string($value)) {
                throw new BadRequestHttpException;
            }
            $options = match ($key) {
                'region' => $catalog['countries'][$country]['regions'],
                'role' => $catalog['roles'],
                'province' => $catalog['countries'][$country]['provinces'],
                'city' => $catalog['countries'][$country]['cities'] ?: Locations::cities($country),
                'family' => $catalog['families'],
                'benefit' => $catalog['packs'][$country]['benefits'],
                'status' => $catalog['packs'][$country]['status'],
                default => $catalog[$key] ?? [],
            };
            if (! isset($options[$value]) || in_array($value, ['country_only', 'withheld', 'national'], true)
                || ($value === 'other' && in_array($key, ['role', 'family'], true))
                || ($track !== 'employee' && in_array($key, ['hours_band', 'weekly_hours', 'telework_days', 'status'], true))
                || ($key === 'benefit' && ! in_array($track, $options[$value]['tracks'], true))) {
                throw new BadRequestHttpException;
            }
            $filters[$key] = $value;
        }

        if (! Selection::compatible($filters, $catalog)) {
            throw new BadRequestHttpException;
        }

        return $filters;
    }

    public static function axes(array $filters): array
    {
        return array_values(array_diff(
            ReleasePolicy::FACETS, ['benefit'], array_keys($filters),
            isset($filters['role']) ? ['family'] : [],
            isset($filters['hours_band']) ? ['weekly_hours'] : [],
            isset($filters['weekly_hours']) ? ['hours_band'] : [],
            isset($filters['work_mode']) ? ['telework_days'] : [],
            isset($filters['telework_days']) ? ['work_mode'] : [],
            isset($filters['city']) ? ['region', 'province'] : [],
            isset($filters['province']) ? ['region'] : [],
            isset($filters['age_years']) ? ['age'] : [],
            isset($filters['experience_years']) ? ['experience'] : [],
            $filters['track'] === 'employee' ? [] : ['hours_band', 'weekly_hours', 'telework_days', 'status']
        ));
    }

    /** A language redirect can forward public facets only, even when a visitor pasted a private query. */
    public static function publicPath(string $path, array $query): string
    {
        $edition = str_starts_with($path, 'wrapped/');
        if (! $query || (! $edition && ! in_array($path, ['explore', 'share', 'compare'], true))) {
            return $path;
        }

        $by = $query['by'] ?? null;
        $allowed = ['country', 'track', 'metric', 'include_outliers', ...ReleasePolicy::FACETS];
        $scope = array_intersect_key($query, array_flip($allowed));
        $filters = self::filters($scope, $edition);
        if ($path === 'explore' && in_array($by, self::axes($filters), true)) {
            $scope['by'] = $by;
        }

        return $scope ? $path.'?'.http_build_query($scope, '', '&', PHP_QUERY_RFC3986) : $path;
    }

    public static function showcase(): array
    {
        return [
            'role' => 'process_operator', 'region' => 'flanders',
            'hours_band' => 'full_time', 'sector' => 'manufacturing',
        ];
    }
}
