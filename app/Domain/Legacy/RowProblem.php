<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use RuntimeException;

/** A row-level disposition has only internal codes and no submitted values. */
final class RowProblem extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        public readonly string $reason,
        public readonly string $disposition = 'held',
    ) {
        parent::__construct($reason);
    }

    public static function require(bool $valid, string $field, string $reason, string $action = 'held'): void
    {
        if (! $valid) {
            throw new self($field, $reason, $action);
        }
    }
}
