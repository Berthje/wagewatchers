<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** Freeze references first. Each metric retains its own independent score. */
final class ScoredBatch
{
    /** @var list<PayScope> */
    public array $scopes = [];

    /** @var array<string,string> Inclusive views with identical membership and values */
    public array $aliases = [];

    private array $scores = [];

    private array $references = [];

    public function __construct(
        private readonly PublicationInput $input,
        string $batchId,
        ?string $previousBatch,
    ) {
        $keys = array_keys($input->current);
        usort($keys, static fn ($a, $b) => self::priority($a) <=> self::priority($b));

        $flags = [];
        foreach ($keys as $key) {
            [, , $metric] = explode('|', $key);
            // The very first batch for this basis uses its own frozen
            // reference, always excluding the subject's entire series.
            $hasPrior = $previousBatch !== null && isset($input->reference[$key]);
            $this->references[$key] = $hasPrior ? $previousBatch : $batchId;
            $reference = $hasPrior ? $input->reference[$key] : $input->current[$key];
            $model = new OutlierScorer($metric, $reference);
            foreach ($input->current[$key] as $series => $row) {
                $score = $model->score($row);
                $this->scores[$key][$series] = $score;
                if ($score->outside) {
                    $flags[$key][$series] = true;
                }
            }
            unset($model);
        }

        foreach ($keys as $key) {
            [$country, $track, $metric, $year] = explode('|', $key);
            $year = (int) $year;
            $rows = $input->current[$key];
            $excluded = $flags[$key] ?? [];
            if (in_array($metric, ReleasePolicy::MOBILITY_PAIR, true)) {
                // Both valuations were calculated per package, then independently
                // scored. Compare the same complete, jointly eligible series.
                foreach (ReleasePolicy::MOBILITY_PAIR as $valuation) {
                    $other = Selection::root($country, $track, $valuation, $year, false);
                    $excluded += $flags[$other] ?? [];
                }
            }
            uasort($rows, static fn (PayRecord $a, PayRecord $b) => bccomp($a->amounts[$metric], $b->amounts[$metric], 6));
            $this->scopes[] = new PayScope(
                $country, $track, $metric, $year, false,
                $excluded === [] ? $rows : array_diff_key($rows, $excluded),
            );
            if ($excluded !== []) {
                $this->scopes[] = new PayScope($country, $track, $metric, $year, true, $rows, $excluded);
            } else {
                $this->aliases[Selection::root($country, $track, $metric, $year, true)] = $key;
            }
        }
    }

    public function auditRows(): iterable
    {
        foreach ($this->scores as $key => $scores) {
            [, , $metric, $year] = explode('|', $key);
            foreach ($scores as $series => $score) {
                $row = $this->input->current[$key][$series];
                yield [
                    'observation_id' => $row->observation, 'revision_id' => $row->revision,
                    'metric' => $metric, 'edition' => (int) $year, 'basis' => $row->basis($metric),
                    'reference_id' => $this->references[$key],
                    'method' => $score->method, 'peer_level' => $score->level, 'peers' => $score->peers,
                    'log_median' => $score->median, 'log_spread' => $score->spread, 'modified_z' => $score->z,
                    'lower_fence' => $score->lower, 'upper_fence' => $score->upper, 'outside' => $score->outside,
                ];
            }
        }
    }

    private static function priority(string $key): array
    {
        [$country, $track, $metric, $year] = explode('|', $key);

        return [$country, $track, $year === '0' ? -10000 : -(int) $year, array_search($metric, ReleasePolicy::METRICS[$track], true)];
    }
}
