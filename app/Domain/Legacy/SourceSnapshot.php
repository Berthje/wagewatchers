<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

final readonly class SourceSnapshot
{
    public function __construct(
        public array $inventory,
        public string $digest,
        public array $parents,
        public array $children,
        public array $definitions,
        public array $degrees,
    ) {}
}
