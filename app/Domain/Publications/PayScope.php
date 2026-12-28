<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** A single country, track, measure, valuation, window and outlier view. */
final readonly class PayScope
{
    public string $key;

    /**
     * @param  array<string,PayRecord>  $rows  Ordered once by the selected amount
     * @param  array<string,true>  $flagged
     */
    public function __construct(
        public string $country,
        public string $track,
        public string $metric,
        public int $year,
        public bool $inclusive,
        public array $rows,
        public array $flagged = [],
    ) {
        $this->key = Selection::root($country, $track, $metric, $year, $inclusive);
    }

    public function editionKey(): string
    {
        return implode('|', [$this->country, $this->track, $this->year]);
    }
}
