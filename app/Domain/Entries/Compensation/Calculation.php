<?php

declare(strict_types=1);

namespace App\Domain\Entries\Compensation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Single-use calculation result. An absent key means no comparable value. */
final class Calculation
{
    public array $metrics = [];

    public array $warnings = [];

    public ?array $receipt = null;

    public array $breakdown = [
        'components' => [],
        'unpriced' => [],
        'excluded' => [],
    ];

    public function __construct(public readonly array $input) {}

    public static function money(BigDecimal|string $amount): string
    {
        return (string) BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
    }

    /** Divide only after multiplying every factor, including the FTE denominator. */
    public function metric(string $name, BigDecimal|string $value, BigDecimal|int $divisor = 1): void
    {
        $rounded = BigDecimal::of($value)->dividedBy($divisor, 2, RoundingMode::HalfUp);
        if ($rounded->isPositive()) {
            $this->metrics[$name] = (string) $rounded;
        }
    }

    public function warn(string $warning): void
    {
        if (! in_array($warning, $this->warnings, true)) {
            $this->warnings[] = $warning;
        }
    }

    public function result(): array
    {
        $input = $this->input;
        ksort($input);
        foreach (array_keys($input['benefits'] ?? []) as $code) {
            ksort($input['benefits'][$code]);
        }

        $data = [
            'input' => $input,
            'metrics' => $this->metrics,
            'warnings' => $this->warnings,
            'breakdown' => $this->breakdown,
        ];
        if ($this->receipt !== null) {
            $data['receipt'] = $this->receipt;
        }

        return $data;
    }
}
