<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use App\Domain\Entries\Catalog\PersonalProfile;

/**
 * Read-only navigation of a previously approved projection. No query in
 * this layer can reach metric facts, privately scored data or membership.
 */
final readonly class PublishedView
{
    public function __construct(private ?string $id = null, private array $data = []) {}

    public function explore(array $filters): array
    {
        $summary = $this->lookup($filters);
        $tracks = [];
        $options = $this->options($filters);
        if (! isset($filters['year']) && $this->id !== null) {
            $tracks = $this->trackMetrics($filters);
            if ($tracks !== []) {
                $options['track'] = array_keys($tracks);
            }
        }

        return ($summary ?? Statistics::EMPTY) + [
            'available' => $summary !== null,
            'filters' => $filters,
            'release' => $this->id,
            'period' => $this->period($filters),
            'by_experience' => $summary ? $this->breakdown($filters, 'experience') : [],
            'options' => $options,
            'track_metrics' => $tracks,
            'alternatives' => $summary === null ? $this->alternatives($filters) : [],
        ];
    }

    /** Table rows show a public middle range or a separately certified median interval. */
    public function groupable(array $report, array $axes): array
    {
        if (! $report['available']) {
            return [];
        }

        $filters = $report['filters'];

        return array_values(array_filter($axes, function (string $axis) use ($report, $filters): bool {
            foreach ($report['options'][$axis] ?? [] as $value) {
                $child = $filters + [$axis => $value];
                $summary = Selection::compatible($child, Catalog::options()) ? $this->lookup($child) : null;
                if (isset($summary['p25']) || isset($summary['median_band'])) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** One unused catalogue field at a time, with the exact child selection. */
    public function browse(array $filters, string $by): array
    {
        if ($this->lookup($filters) === null || isset($filters[$by])
            || ! in_array($by, ReleasePolicy::FACETS, true) || $by === 'benefit'
            || ($by === 'family' && isset($filters['role']))) {
            return [];
        }

        $catalog = Catalog::options();
        $groups = [];
        foreach (array_keys($this->availableChoices($filters, $catalog)[$by]) as $value) {
            $child = $filters + [$by => $value];
            if (! Selection::compatible($child, $catalog)) {
                continue;
            }
            $summary = $this->lookup($child);
            if (isset($summary['p25']) || isset($summary['median_band'])) {
                $groups[$value] = $summary + ['filters' => $child, 'release' => $this->id];
            }
        }

        return $groups;
    }

    public function wrapped(int $year, array $filters): array
    {
        $current = $this->explore($filters);
        $previous = $current['available'] ? $this->lookup(['year' => $year - 1] + $filters) : null;

        $countries = $locations = $tracks = $workPairs = [];
        $submissionBand = $mapBand = null;
        if (Selection::facets($filters) === []) {
            $mapBand = $this->data['submissions'][Selection::scope(['country' => 'map'] + $filters)] ?? null;
            foreach (array_keys(Catalog::options()['countries']) as $iso) {
                $selection = ['country' => $iso] + $filters;
                $summary = $this->lookup($selection);
                if ($summary === null) {
                    continue;
                }
                $countries[$iso] = $summary;
                foreach ($this->data['locations'][Selection::scope($selection)] ?? [] as $place) {
                    $locations[] = ['country' => $iso] + $place;
                }
            }
            if ($current['available']) {
                $key = implode('|', [$filters['country'], $filters['track'], $year]);
                $submissionBand = $this->data['submissions'][$key] ?? null;
                if ($filters['track'] === 'employee') {
                    $workPairs = $this->workPairs($filters);
                }
            }
            foreach (ReleasePolicy::METRICS as $track => $metrics) {
                if ($track === 'employee') {
                    $metrics = ['gross_year'];
                }
                foreach ($metrics as $metric) {
                    $selection = ['track' => $track, 'metric' => $metric] + $filters;
                    $summary = $this->lookup($selection);
                    if ($summary !== null) {
                        $prior = $this->lookup(['year' => $year - 1] + $selection);
                        $tracks[$track] = $summary + [
                            'metric' => $metric, 'previous' => $prior,
                            'change_percent' => self::change($summary, $prior),
                        ];
                        break;
                    }
                }
            }
        }

        return $current + [
            'year' => $year,
            'years' => $current['options']['year'] ?? [],
            'previous' => $previous,
            'change_percent' => self::change($current, $previous),
            'by_age' => $current['available'] ? $this->breakdown($filters, 'age') : [],
            'by_education' => $current['available'] ? $this->breakdown($filters, 'education') : [],
            'by_work_mode' => $current['available'] ? $this->breakdown($filters, 'work_mode') : [],
            'submission_band' => $submissionBand,
            'map_submission_band' => $mapBand,
            'countries' => $countries,
            'locations' => $locations,
            'tracks' => $tracks,
            'work_pairs' => $workPairs,
        ];
    }

    private static function change(array $current, ?array $previous): ?float
    {
        return $previous && $previous['p50'] > 0
            ? round(100 * ($current['p50'] / $previous['p50'] - 1), 1)
            : null;
    }

    /** Show a work-mode comparison only in a common pre-approved stratum. */
    private function workPairs(array $filters): array
    {
        $pairs = [];
        foreach (array_keys(Catalog::options()['families']) as $family) {
            foreach (ReleasePolicy::EXPERIENCE as $experience) {
                foreach (['full_time', 'part_time'] as $hours) {
                    $stratum = ['family' => $family, 'experience' => $experience, 'hours_band' => $hours];
                    $onsite = $this->lookup(['work_mode' => 'onsite'] + $stratum + $filters);
                    $remote = $this->lookup(['work_mode' => 'remote'] + $stratum + $filters);
                    if (isset($onsite['p25'], $remote['p25'])) {
                        $pairs[] = $stratum + ['onsite' => $onsite, 'remote' => $remote];
                    }
                }
            }
        }

        return $pairs;
    }

    private function period(array $filters): ?array
    {
        if ($this->id === null) {
            return null;
        }
        if (isset($filters['year'])) {
            return ['from' => $filters['year'].'-01', 'to' => $filters['year'].'-11'];
        }

        return ['from' => $this->data['period']['from'], 'to' => $this->data['period']['to']];
    }

    private function lookup(array $filters): ?array
    {
        $scope = Selection::scope($filters);
        $key = Selection::key(Selection::facets($filters));
        if ($key === '' && isset($this->data['headlines'][$scope])) {
            return $this->data['headlines'][$scope];
        }
        $index = $this->data['cells'][$scope][$key] ?? null;

        return $index === null ? null : $this->data['summaries'][$index];
    }

    private function approved(array $filters): bool
    {
        $scope = Selection::scope($filters);
        if (isset($this->data['matches'][$scope]) && Selection::key(Selection::facets($filters)) === $this->data['selection']) {
            return true;
        }

        if (isset($this->data['track_matches'][$scope]) && Selection::key(Selection::facets($filters)) === $this->data['track_selection']) {
            return true;
        }

        return $this->lookup($filters) !== null;
    }

    private function breakdown(array $filters, string $facet): array
    {
        $catalog = Catalog::options();
        $keys = isset($filters[$facet]) ? [$filters[$facet]] : array_keys($catalog[$facet]);
        $approved = [];
        foreach ($keys as $value) {
            $candidate = [$facet => $value] + $filters;
            // Canonical keys omit a range once an exact year is present.
            // Check the pairing before lookup so one year cannot fill every range.
            if (! Selection::compatible($candidate, $catalog)) {
                continue;
            }
            $summary = $this->lookup($candidate);
            if ($summary !== null) {
                $approved[$value] = $summary;
            }
        }

        return $approved;
    }

    /** A public index may be sparse even when a country has thousands of places or roles. */
    private function availableChoices(array $filters, array $catalog): array
    {
        $choices = Selection::choices($filters['country'], $catalog);
        $choices['role'] = $choices['city'] = [];
        foreach (array_keys($this->data['cells'][Selection::scope($filters)] ?? []) as $key) {
            if (! str_contains($key, 'role=') && ! str_contains($key, 'city=')) {
                continue;
            }
            parse_str($key, $values);
            foreach (['city', 'role'] as $facet) {
                if (isset($values[$facet])) {
                    $choices[$facet][$values[$facet]] = true;
                }
            }
        }

        return $choices;
    }

    /** The default rate may be absent, for example when all contractors report an hourly rate. */
    private function trackMetrics(array $filters): array
    {
        $tracks = [];
        foreach (ReleasePolicy::METRICS as $track => $metrics) {
            $candidate = Selection::replace($filters, 'track', $track);
            foreach (array_unique([$candidate['metric'], ...$metrics]) as $metric) {
                $candidate['metric'] = $metric;
                if ($this->approved($candidate)) {
                    $tracks[$track] = $metric;
                    break;
                }
            }
        }

        return $tracks;
    }

    private function options(array $filters): array
    {
        if ($this->id === null) {
            return [];
        }
        $catalog = Catalog::options();
        $options = [];
        $choices = $this->availableChoices($filters, $catalog);
        foreach ($choices as $field => $values) {
            foreach (array_keys($values) as $value) {
                $candidate = isset($filters['year']) ? [$field => $value] + $filters : Selection::replace($filters, $field, $value);
                if (Selection::compatible($candidate, $catalog) && $this->approved($candidate)) {
                    $options[$field][] = $value;
                }
            }
        }
        foreach ([false, true] as $inclusive) {
            if ($this->approved(['include_outliers' => $inclusive] + $filters)) {
                $options['include_outliers'][] = $inclusive;
            }
        }
        foreach ($this->data['years'] as $year) {
            if ($this->approved(['year' => $year] + $filters)) {
                $options['year'][] = $year;
            }
        }

        return $options;
    }

    /** Offer complete wider selections. Never silently exchange country, unit or outlier policy. */
    private function alternatives(array $filters): array
    {
        $root = Selection::scope($filters);
        $requested = Selection::facets($filters);
        if ($requested === [] || ! isset($this->data['cells'][$root])) {
            return [];
        }
        $required = array_diff_key($filters, array_flip(ReleasePolicy::FACETS));
        if (isset($requested['role'])) {
            $requested['family'] = Catalog::options()['roles'][$requested['role']]['family'];
        }
        foreach (['age' => PersonalProfile::AGES, 'experience' => PersonalProfile::EXPERIENCE] as $facet => $ranges) {
            if (isset($requested[$facet.'_years'])) {
                $requested[$facet] = PersonalProfile::band((int) substr($requested[$facet.'_years'], 1), $ranges);
            }
        }
        $area = Catalog::options()['countries'][$filters['country']];
        if (isset($requested['city'])) {
            $location = ($area['cities'] ?: Locations::cities($filters['country']))[$requested['city']] ?? [];
            $requested += array_intersect_key($location, ['region' => true, 'province' => true]);
        }
        if (isset($requested['province'], $area['parents'][$requested['province']])) {
            $requested['region'] = $area['parents'][$requested['province']];
        }
        $choices = [];
        foreach (array_keys($this->data['cells'][$root]) as $key) {
            parse_str($key, $facets);
            if (array_diff_assoc($facets, $requested) !== []) {
                continue;
            }
            $priority = count($facets) * 4 + 2 * (int) isset($facets['role']) + (int) isset($facets['hours_band']);
            $choices[] = [-$priority, $key, $required + $facets];
        }
        sort($choices);

        return array_column(array_slice($choices, 0, 3), 2);
    }
}
