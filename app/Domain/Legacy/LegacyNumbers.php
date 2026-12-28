<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** PostgreSQL real values arrive as round-trip text, never PHP binary floats. */
final class LegacyNumbers
{
    public static function decimal(?string $value, string $field, bool $positive = false): string
    {
        RowProblem::require($value !== null && preg_match('/\A[0-9]{1,14}(?:\.[0-9]{1,32})?(?:[eE][+-]?[0-9]{1,2})?\z/', $value) === 1,
            $field, 'invalid_number', 'quarantined');
        $decimal = BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
        RowProblem::require($decimal->isLessThan('1000000000000') && (! $positive || $decimal->isPositive()),
            $field, 'outside_amount_range', 'quarantined');

        return (string) $decimal;
    }

    public static function quantity(?string $value, string $field, int $limit, bool $positive = false): string
    {
        $number = self::decimal($value, $field, $positive);
        RowProblem::require(BigDecimal::of($number)->isLessThanOrEqualTo($limit), $field, 'outside_quantity_range', 'quarantined');

        return $number;
    }

    /** Refuse thousands ambiguity, combined units, signs and free prose. */
    public static function commute(?string $raw, ?string $unit): ?array
    {
        $text = LegacyAliases::fold($raw);
        if (! preg_match('/\A([0-9]{1,5}(?:[.,][0-9]{1,2})?)\s*(km|min|minutes)?\z/', $text, $parts)) {
            return null;
        }
        $explicit = ($parts[2] ?? null) === 'min' ? 'minutes' : ($parts[2] ?? null);
        if (($explicit && $unit && $unit !== $explicit) || (! $unit && ! $explicit)) {
            return null;
        }
        $unit ??= $explicit;
        $amount = BigDecimal::of(str_replace(',', '.', $parts[1]));
        if ($unit === 'km' && $amount->isLessThanOrEqualTo(40075)) {
            return ['commute_km' => (string) $amount->toScale(2)];
        }
        if ($unit === 'minutes' && $amount->isLessThanOrEqualTo(1440) && $amount->isEqualTo($amount->toScale(0, RoundingMode::Down))) {
            return ['commute_minutes' => $amount->toInt()];
        }

        return null;
    }
}
