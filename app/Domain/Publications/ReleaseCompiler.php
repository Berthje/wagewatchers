<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/**
 * Compile a finite set of cuts in a fixed order. The same disclosure ledger
 * governs every measure, place, time window, benefit and outlier switch.
 */
final class ReleaseCompiler
{
    private const array CORE = [
        [], ['family'], ['hours_band'], ['family', 'hours_band'], ['role'], ['role', 'hours_band'],
        ['weekly_hours'], ['family', 'weekly_hours'], ['role', 'weekly_hours'],
    ];

    private array $cells = [];

    private array $summaries = [];

    private array $locations = [];

    private array $submissions = [];

    private array $editions = [];

    private array $memo = [];

    private array $rootRows = [];

    private array $benefitRows = [];

    private array $profileRows = [];

    /**
     * A sub-selection can only use members admitted to its parent. Retain the
     * value as well as the field because a person can hold multiple degrees.
     * These sets never enter the stored projection.
     */
    private array $omitted = [];

    private array $narrowed = [];

    public function __construct(
        private readonly DisclosurePartition $ledger,
        private readonly ProtectedMedian $bands = new ProtectedMedian,
    ) {}

    public function compile(PublicationInput $input, ScoredBatch $batch): array
    {
        $scopes = array_filter($batch->scopes, fn (PayScope $s) => count($s->rows) >= ReleasePolicy::MINIMUM);

        // Give every ordinary headline priority over optional outlier views.
        // Lock the role table and the annual map before other detail cuts.
        foreach ([false, true] as $inclusive) {
            foreach ($scopes as $scope) {
                if ($scope->inclusive === $inclusive) {
                    $this->publish($scope, [], $scope->rows);
                }
            }
        }

        foreach ($scopes as $scope) {
            if ($scope->year === 0 && ! $scope->inclusive) {
                $this->group($scope, ['role']);
            }
        }
        foreach ($scopes as $scope) {
            if ($scope->year !== 0 && isset($this->cells[$scope->key][''])) {
                $this->geography($scope);
            }
        }
        foreach (['experience', 'experience_years', 'sector', 'region', 'family', 'hours_band', 'weekly_hours',
            'age', 'age_years', 'education', 'study', 'province'] as $field) {
            foreach ($scopes as $scope) {
                if ($scope->year === 0 && ! $scope->inclusive) {
                    $this->group($scope, [$field]);
                }
            }
        }
        foreach ($scopes as $scope) {
            foreach (array_slice(self::CORE, 1) as $fields) {
                $this->group($scope, $fields);
            }
        }

        foreach ($scopes as $scope) {
            foreach ([
                ['experience'], ['region'], ['region', 'experience'], ['sector'],
                ['sector', 'experience'], ['sector', 'region'], ['sector', 'region', 'experience'],
            ] as $extra) {
                foreach (self::CORE as $base) {
                    $this->group($scope, [...$base, ...$extra]);
                }
            }
        }
        foreach ($input->submissions as $key => $members) {
            if (isset($this->editions[$key]) && $this->ledger->admit($members)) {
                $this->submissions[$key] = ReleasePolicy::sample(count($members));
            }
        }

        $primary = $this->benefitRows;
        $this->benefitRates();
        foreach ($scopes as $scope) {
            $this->benefitFilters($scope, $primary);
        }
        unset($primary);
        foreach ($scopes as $scope) {
            foreach (['work_mode', 'seniority', 'age', 'education', 'status', 'company_size', 'experience_years', 'age_years', 'study', 'province', 'city', 'telework_days'] as $extra) {
                foreach (self::CORE as $base) {
                    $this->group($scope, [...$base, $extra]);
                    if ($extra !== 'experience_years') {
                        $this->group($scope, [...$base, 'experience', $extra]);
                    }
                }
                foreach ([['region'], ['sector'], ['role', 'region'], ['role', 'hours_band', 'region', 'sector']] as $base) {
                    $this->group($scope, [...$base, $extra]);
                    if ($extra !== 'experience_years') {
                        $this->group($scope, [...$base, 'experience', $extra]);
                    }
                }
            }
            foreach ([
                // Keep all intermediate combinations reachable as people add or remove a filter.
                ['education', 'study'], ['age_years', 'experience_years'],
                ['education', 'experience_years'], ['study', 'experience_years'],
                ['education', 'age_years'], ['study', 'age_years'],
                ['education', 'study', 'experience_years'], ['education', 'study', 'age_years'],
                ['education', 'age_years', 'experience_years'], ['study', 'age_years', 'experience_years'],
                ['education', 'study', 'age_years', 'experience_years'],
                ['age', 'education'], ['age', 'study'], ['age', 'education', 'study'],
                ['age', 'education', 'experience'], ['age', 'study', 'experience'],
                ['education', 'study', 'experience'], ['age', 'education', 'study', 'experience'],
                ['region', 'experience_years'], ['province', 'experience_years'], ['city', 'experience_years'],
            ] as $fields) {
                foreach (self::CORE as $base) {
                    $this->group($scope, [...$base, ...$fields]);
                }
            }
        }
        $this->benefitRates();

        // Identical inclusive views share the already approved projection.
        foreach ($batch->aliases as $inclusive => $ordinary) {
            if (isset($this->cells[$ordinary])) {
                $this->cells[$inclusive] = $this->cells[$ordinary];
            }
            if (isset($this->locations[$ordinary])) {
                $this->locations[$inclusive] = $this->locations[$ordinary];
            }
        }
        // Last and deliberately separate. Never reuse these bands in the outlier
        // toggle, editions, benefit rates, comparisons of two axes or fitting.
        foreach ($scopes as $scope) {
            $this->broadComparisons($scope);
        }
        $this->mapCoverage($input);
        $years = array_values(array_unique(array_column($this->editions, 'edition')));
        rsort($years, SORT_NUMERIC);

        // Only this explicit allowlist can enter the public snapshot.
        return [
            'period' => $input->period, 'years' => $years, 'cells' => $this->cells,
            'summaries' => $this->summaries, 'locations' => $this->locations, 'submissions' => $this->submissions,
        ];
    }

    public function editions(): array
    {
        return array_values($this->editions);
    }

    /**
     * The globe's contribution count spans the countries on that map.
     * Screen a distinct union of original submissions, never a sum of
     * rounded bands. No pay values cross country boundaries.
     */
    private function mapCoverage(PublicationInput $input): void
    {
        $sets = [];
        foreach ($this->cells as $scope => $cells) {
            [$country, $track, $metric, $year, $inclusive] = explode('|', $scope);
            if ($year !== '0' && isset($cells[''])) {
                $map = implode('|', ['map', $track, $metric, $year, $inclusive]);
                $sets[$map][implode('|', [$country, $track, $year])] = true;
            }
        }
        foreach ($sets as $map => $editions) {
            $members = [];
            foreach (array_keys($editions) as $edition) {
                $members += $input->submissions[$edition] ?? [];
            }
            if ($this->ledger->admit($members)) {
                $this->submissions[$map] = ReleasePolicy::sample(count($members));
            }
        }
    }

    private function broadComparisons(PayScope $scope): void
    {
        if ($scope->year !== 0 || $scope->inclusive || $scope->track !== 'employee'
            || ! in_array($scope->metric, ['gross_month', 'gross_year'], true)
            || ! isset($this->cells[$scope->key][''])) {
            return;
        }
        foreach ($this->profileRows[$scope->key] ?? [] as $key => $rows) {
            $index = $this->cells[$scope->key][$key];
            $summary = $this->summaries[$index];
            $typical = GroupProfile::typical($rows);
            $ranges = GroupProfile::benefitRanges($rows, $summary['benefits']);
            if ($typical || $ranges) {
                // Outlier pages or other filters may reuse the original summary.
                // Attach detail only to the independently screened headline or single selection.
                if ($typical) {
                    $summary['typical'] = $typical;
                }
                if ($ranges) {
                    $summary['benefit_ranges'] = $ranges;
                }
                $this->cells[$scope->key][$key] = count($this->summaries);
                $this->summaries[] = $summary;
            }
        }
        unset($this->profileRows[$scope->key]);
        foreach (ProtectedMedian::AXES as $axis) {
            if ($axis === 'benefit') {
                $positive = [];
                foreach ($scope->rows as $id => $row) {
                    foreach ($row->benefits as $code => $answer) {
                        if ($answer === true) {
                            $positive[$code][$id] = $row;
                        }
                    }
                }
                foreach ($positive as $code => $rows) {
                    $this->tryBand($scope, ['benefit' => $code], $rows);
                }

                continue;
            }
            foreach ($this->split($scope->rows, [$axis]) as [$facets, $rows]) {
                $this->tryBand($scope, $facets, $rows);
            }
        }
    }

    private function tryBand(PayScope $scope, array $facets, array $rows): void
    {
        $key = Selection::key($facets);
        if (isset($this->cells[$scope->key][$key])) {
            return;
        }
        $band = $this->bands->assess($scope, $facets, $rows);
        if ($band !== null) {
            $ranges = GroupProfile::benefitRanges($rows, []);
            if ($ranges !== []) {
                $band['benefit_ranges'] = $ranges;
            }
            $this->cells[$scope->key][$key] = count($this->summaries);
            $this->summaries[] = $band;
        }
    }

    private function group(PayScope $scope, array $fields): void
    {
        foreach ($this->split($this->rootRows[$scope->key] ?? $scope->rows, $fields) as [$facets, $rows]) {
            $this->publish($scope, $facets, $rows);
        }
    }

    /** Split an ordered vector. Group values remain ordered by the selected pay basis. */
    private function split(array $rows, array $fields): iterable
    {
        $groups = [];
        $degreeFields = array_intersect(['education', 'study'], $fields);
        foreach ($rows as $id => $row) {
            $values = [];
            foreach ($fields as $field) {
                if (in_array($field, $degreeFields, true)) {
                    continue;
                }
                if (! isset($row->dimensions[$field])) {
                    continue 2;
                }
                $values[$field] = $row->dimensions[$field];
            }
            if ($degreeFields === []) {
                // Both disjoint upper brackets support a 501+ comparison. A
                // reported 501–1,000 interval never becomes a guessed 501–999.
                if (in_array($values['company_size'] ?? null, ['501_999', '1000_plus'], true)) {
                    $threshold = $values;
                    $threshold['company_size'] = '501_plus';
                    $groups[implode('|', $threshold)][$id] = $row;
                }
                $groups[implode('|', $values)][$id] = $row;

                continue;
            }

            // Match level and subject on one qualification. Key by series
            // so two master's degrees never add two votes to a median.
            foreach ([$row->dimensions, ...$row->qualifications] as $degree) {
                $parts = [];
                foreach ($fields as $field) {
                    $part = $values[$field] ?? $degree[$field] ?? null;
                    if ($part === null) {
                        continue 2;
                    }
                    $parts[] = $part;
                }
                $groups[implode('|', $parts)][$id] = $row;
            }
        }
        ksort($groups, SORT_STRING);
        foreach ($groups as $key => $members) {
            if (count($members) >= ReleasePolicy::MINIMUM) {
                yield [array_combine($fields, explode('|', (string) $key)), $members];
            }
        }
    }

    private function publish(PayScope $scope, array $facets, array $rows): ?int
    {
        foreach ($this->omitted[$scope->key] ?? [] as $field => $exclusions) {
            if (isset($facets[$field])) {
                $rows = array_diff_key($rows, $exclusions[$facets[$field]] ?? []);

                continue;
            }
            $implied = match ($field) {
                'region' => isset($facets['city']) || isset($facets['province']),
                'province' => isset($facets['city']),
                'experience' => isset($facets['experience_years']),
                'age' => isset($facets['age_years']),
                'family' => isset($facets['role']),
                default => false,
            };
            if ($implied) {
                // Implicit parent dimensions are all single-valued.
                foreach ($exclusions as $ids) {
                    $rows = array_diff_key($rows, $ids);
                }
            }
        }
        if (count($rows) < ReleasePolicy::MINIMUM || (isset($facets['city']) && count($rows) < ReleasePolicy::CITY)) {
            return null;
        }
        $coarse = array_diff(array_keys($facets), ['family', 'hours_band', 'experience']) === [];
        if (! $coarse && count($rows) < ReleasePolicy::DETAIL) {
            return null;
        }

        $key = Selection::key($facets);
        if (isset($this->cells[$scope->key][$key])) {
            return $this->cells[$scope->key][$key];
        }
        // Several filters often select an identical set, especially at
        // launch. Reuse the exact summary instead of re-fitting a cut.
        $coverage = match (true) {
            $facets === [] => 'headline',
            count($facets) === 1 && in_array(array_key_first($facets), [
                'role', 'region', 'experience', 'sector', 'family', 'experience_years',
                'age', 'age_years', 'education', 'study', 'province', 'weekly_hours', 'status', 'work_mode', 'telework_days', 'company_size', 'seniority',
            ], true) => 'category',
            default => 'full',
        };
        $signature = $coverage.hash('sha256', implode('|', array_keys($rows)));
        $index = $this->memo[$scope->key][$signature] ?? null;
        if ($index === null) {
            $before = $coverage === 'category' ? $rows : [];
            $summary = $this->approve($scope, $rows, $coverage);
            if ($summary === null) {
                $this->memo[$scope->key][$signature] = false;

                return null;
            }
            $index = count($this->summaries);
            $this->memo[$scope->key][$signature] = $index;
            $this->summaries[] = $summary;
            if (count($before) > count($rows)) {
                $this->narrowed[$index] = array_fill_keys(array_keys(array_diff_key($before, $rows)), true);
            }
            if ($facets === []) {
                $this->rootRows[$scope->key] = $rows;
            }
            if (count($rows) >= ReleasePolicy::DETAIL && $scope->track === 'employee') {
                $this->benefitRows[$index] = $rows;
            }
        }
        if ($index === false) {
            return null;
        }

        if (isset($this->narrowed[$index])) {
            $field = array_key_first($facets);
            $this->omitted[$scope->key][$field][$facets[$field]] = $this->narrowed[$index];
        }
        $this->cells[$scope->key][$key] = $index;
        if ($scope->year === 0 && ! $scope->inclusive && $scope->track === 'employee'
            && in_array($scope->metric, ['gross_month', 'gross_year'], true)
            && count($facets) < 2 && count($rows) >= ReleasePolicy::DETAIL) {
            // A memoised group may have retained only whole classes. Use exactly
            // the members behind its public number, never the unscreened parent.
            $this->profileRows[$scope->key][$key] = isset($this->narrowed[$index])
                ? array_diff_key($rows, $this->narrowed[$index]) : $rows;
        }
        if ($scope->year !== 0) {
            $this->editions[$scope->editionKey()] = [
                'country' => $scope->country, 'track' => $scope->track, 'edition' => $scope->year,
            ];
        }

        return $index;
    }

    private function approve(PayScope $scope, array &$rows, string $coverage = 'full'): ?array
    {
        $amounts = $members = [];
        foreach ($rows as $id => $row) {
            $amounts[] = $row->amounts[$scope->metric];
            $members[$id] = $row->fingerprint;
        }
        $summary = Statistics::summarise($amounts, $scope->metric, $scope->country);
        if ($summary === null) {
            return null;
        }
        if ($this->ledger->admit($members, $scope->flagged)) {
            return $summary;
        }

        // Preserve broad coverage when an otherwise large cohort receives
        // a few new submissions or a small intersection has to wait.
        // No regressing to a previous revision or adding a different member.
        if ($coverage === 'full' || $scope->inclusive || $scope->track !== 'employee'
            || ! in_array($scope->metric, ['gross_month', 'gross_year'], true)) {
            return null;
        }
        $safe = $this->ledger->wholeGroups($members);
        $headline = $coverage === 'headline';
        if (count($safe) < ($headline ? 100 : ReleasePolicy::DETAIL)
            || count($safe) * 100 < count($members) * ($headline ? 95 : 60)) {
            return null;
        }
        $subset = array_intersect_key($rows, $safe);
        $summary = $this->approve($scope, $subset);
        if ($summary !== null) {
            $rows = $subset;
        }

        return $summary;
    }

    private function geography(PayScope $scope): void
    {
        foreach ($this->split($this->rootRows[$scope->key] ?? $scope->rows, ['region']) as [$region, $rows]) {
            $index = $this->publish($scope, $region, $rows);
            if ($index === null) {
                continue;
            }
            $cities = [];
            foreach ($this->split($this->benefitRows[$index] ?? $rows, ['city']) as [$city, $members]) {
                if (count($members) < ReleasePolicy::CITY) {
                    continue;
                }
                $summary = $this->approve($scope, $members);
                if ($summary !== null) {
                    $cities[] = self::location('city', $city['city'], $summary);
                }
            }
            $places = $cities ?: [self::location('region', $region['region'], $this->summaries[$index])];
            foreach ($places as $place) {
                $this->locations[$scope->key][] = $place;
            }
        }
    }

    private static function location(string $kind, string $code, array $summary): array
    {
        return ['kind' => $kind, 'code' => $code, 'sample' => $summary['sample'], 'p50' => $summary['p50']];
    }

    private function benefitRates(): void
    {
        foreach ($this->benefitRows as $index => $rows) {
            $known = $yes = [];
            foreach ($rows as $id => $row) {
                foreach ($row->benefits as $code => $answer) {
                    $known[$code][$id] = $row->fingerprint;
                    if ($answer === true) {
                        $yes[$code][$id] = true;
                    }
                }
            }
            ksort($known, SORT_STRING);
            foreach ($known as $code => $members) {
                $n = count($members);
                $positive = count($yes[$code] ?? []);
                if ($positive < ReleasePolicy::MINIMUM || $n - $positive < ReleasePolicy::MINIMUM
                    || ! $this->ledger->admit($members, $yes[$code])) {
                    continue;
                }
                $this->summaries[$index]['benefits'][$code] = Statistics::adoption($positive, $n);
                $this->summaries[$index]['benefit_samples'][$code] = ReleasePolicy::sample($n);
            }
        }
        $this->benefitRows = [];
    }

    /** A reported benefit changes the cohort. It never substitutes a valuation. */
    private function benefitFilters(PayScope $scope, array $primary): void
    {
        if ($scope->track !== 'employee') {
            return;
        }
        foreach ($this->cells[$scope->key] ?? [] as $key => $index) {
            if ($this->summaries[$index]['benefits'] === []) {
                continue;
            }
            parse_str($key, $facets);
            foreach (array_keys($this->summaries[$index]['benefits']) as $code) {
                $present = [];
                foreach ($primary[$index] as $id => $row) {
                    if (($row->benefits[$code] ?? null) === true) {
                        $present[$id] = $row;
                    }
                }
                $this->publish($scope, ['benefit' => $code] + $facets, $present);
            }
        }
    }
}
