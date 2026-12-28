<?php

declare(strict_types=1);

namespace App\Domain\Entries\Validation;

/** Narrow importer-only shape, never accepted as a field in a submission. */
enum LegacyPayrollGaps: string
{
    case Norm = 'norm';
    case Role = 'role';
    case Both = 'both';

    public function missingNorm(): bool
    {
        return $this !== self::Role;
    }

    public function missingRole(): bool
    {
        return $this !== self::Norm;
    }
}
