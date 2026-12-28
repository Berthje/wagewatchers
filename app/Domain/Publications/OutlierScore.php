<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** Private scoring audit. A null score is never evidence of unusual pay. */
final readonly class OutlierScore
{
    public function __construct(
        public string $method,
        public int $peers = 0,
        public ?string $level = null,
        public ?float $median = null,
        public ?float $spread = null,
        public ?float $z = null,
        public bool $outside = false,
        public ?float $lower = null,
        public ?float $upper = null,
    ) {}
}
