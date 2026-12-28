<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use RuntimeException;

/** Only fixed diagnostic codes from this module may reach the console. */
final class LegacyFailure extends RuntimeException
{
    public static function unless(bool $condition, string $code): void
    {
        if (! $condition) {
            throw new self($code);
        }
    }
}
