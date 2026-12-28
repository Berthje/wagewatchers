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
    ];

    private array $cells = [];

    private array $summaries = [];

    private array $locations = [];

    private array $submissions = [];

    private array $editions = [];

    private array $memo = [];

    private array $benefitRows = [];

    public function __construct(private readonly DisclosurePartition $ledger) {}

    public function compile(PublicationInput $input, ScoredBatch $batch): array
    {
        $scopes = array_filter($batch->scopes, fn (PayScope $s) => count($s->rows) >= ReleasePolicy::MINIMUM);

        // Prioritise all headline measures before any extra criterion can
        // consume the safe complements needed by a different pay basis.
        foreach ($scopes as $scope) {
            $this->publish($scope, [], $scope->rows);
        }
        foreach ($scopes as $scope) {
            foreach (array_slice(self::CORE, 1) as $fields) {
                $this->group($scope, $fields);
            }
        }
        foreach ($scopes as $scope) {
            if ($scope->year !== 0 && isset($this->cells[$scope->key][''])) {
                $this->geography($scope);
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
            foreach (['work_mode', 'seniority', 'age', 'education', 'status', 'company_size'] as $extra) {
                foreach (self::CORE as $base) {
                    $this->group($scope, [...$base, $extra]);
                    $this->group($scope, [...$base, 'experience', $extra]);
                }
                foreach ([['region'], ['sector'], ['role', 'region'], ['role', 'hours_band', 'region', 'sector']] as $base) {
                    $this->group($scope, [...$base, $extra]);
                    $this->group($scope, [...$base, 'experience', $extra]);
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

    private function group(PayScope $scope, array $fields): void
    {
        foreach ($this->split($scope->rows, $fields) as [$facets, $rows]) {
            $this->publish($scope, $facets, $rows);
        }
    }

    /** Split an ordered vector. Group values remain ordered by the selected pay basis. */
    private function split(array $rows, array $fields): iterable
    {
        $groups = [];
        foreach ($rows as $id => $row) {
            $values = [];
            foreach ($fields as $field) {
                if (! isset($row->dimensions[$field])) {
                    continue 2;
                }
                $values[] = $row->dimensions[$field];
            }
            $groups[implode('|', $values)][$id] = $row;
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
        $signature = hash('sha256', implode('|', array_keys($rows)));
        $index = $this->memo[$scope->key][$signature] ?? null;
        if ($index === null) {
            $summary = $this->approve($scope, $rows);
            if ($summary === null) {
                $this->memo[$scope->key][$signature] = false;

                return null;
            }
            $index = count($this->summaries);
            $this->memo[$scope->key][$signature] = $index;
            $this->summaries[] = $summary;
            if (count($rows) >= ReleasePolicy::DETAIL && $scope->track === 'employee') {
                $this->benefitRows[$index] = $rows;
            }
        }
        if ($index === false) {
            return null;
        }

        $this->cells[$scope->key][$key] = $index;
        if ($scope->year !== 0) {
            $this->editions[$scope->editionKey()] = [
                'country' => $scope->country, 'track' => $scope->track, 'edition' => $scope->year,
            ];
        }

        return $index;
    }

    private function approve(PayScope $scope, array $rows): ?array
    {
        $amounts = $members = [];
        foreach ($rows as $id => $row) {
            $amounts[] = $row->amounts[$scope->metric];
            $members[$id] = $row->fingerprint;
        }
        $summary = Statistics::summarise($amounts, $scope->metric);
        if ($summary === null || ! $this->ledger->admit($members, $scope->flagged)) {
            return null;
        }

        return $summary;
    }

    private function geography(PayScope $scope): void
    {
        foreach ($this->split($scope->rows, ['region']) as [$region, $rows]) {
            $index = $this->publish($scope, $region, $rows);
            if ($index === null) {
                continue;
            }
            $cities = [];
            foreach ($this->split($rows, ['city']) as [$city, $members]) {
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
