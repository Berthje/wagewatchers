<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** @internal The frozen, private inputs to a single batch calculation. */
final class PublicationInput
{
    /** @var array<string,array<string,PayRecord>> */
    public array $current = [];

    /** @var array<string,array<string,PayRecord>> */
    public array $reference = [];

    /** @var array<string,array<string,null>> */
    public array $submissions = [];

    public function __construct(public readonly array $period) {}

    /** Records arrive in descending effective-month order. */
    public function add(PayRecord $record, int $year, array $referenceMetrics = []): void
    {
        foreach (ReleasePolicy::METRICS[$record->track] as $metric) {
            if (! isset($record->amounts[$metric])) {
                continue;
            }
            if (in_array($metric, ReleasePolicy::MOBILITY_PAIR, true)
                && ! isset($record->amounts['tc_year'], $record->amounts['tc_without_mobility_year'])) {
                continue;
            }
            $scope = Selection::root($record->country, $record->track, $metric, $year, false);
            $this->current[$scope][$record->series] ??= $record;
            if (isset($referenceMetrics[$metric])) {
                $this->reference[$scope][$record->series] ??= $record;
            }
        }
    }
}
