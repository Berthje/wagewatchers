<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** One current observation, entirely internal to the publisher. */
final readonly class PayRecord
{
    public string $fingerprint;

    /**
     * @param  array<string,string>  $dimensions  Categorical codes only
     * @param  array<string,string>  $amounts  Native-currency decimals
     * @param  array<string,bool>  $benefits  Only known answers
     */
    public function __construct(
        public string $series,
        public string $observation,
        public string $revision,
        public string $country,
        public string $track,
        public array $dimensions,
        public array $amounts,
        public array $benefits = [],
        public array $qualifications = [],
    ) {
        // Revision UUIDs are random identifiers. No pay or private field is
        // hashed into the cross-release comparison ledger.
        $this->fingerprint = hash('sha256', $revision);
    }

    public function basis(string $metric): string
    {
        if (in_array($metric, ['gross_month', 'gross_year'], true)
            && isset($this->amounts['gross_fte_month']) && (float) $this->amounts['gross_fte_month'] > 0) {
            return 'gross_fte_month';
        }

        return $metric;
    }
}
