<?php

declare(strict_types=1);

namespace App\Domain\Entries\Validation;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/** An allowlist parser for a flat form or one benefit. Only consumed values survive. */
final class Fields
{
    private array $values = [];

    private array $errors = [];

    public function __construct(private array $remaining, private readonly string $prefix = '') {}

    public function get(string $name): mixed
    {
        return $this->values[$name] ?? null;
    }

    public function set(string $name, mixed $value): void
    {
        $this->values[$name] = $value;
    }

    public function error(string $name, string $reason, ?int $max = null): void
    {
        $this->errors[$this->prefix.$name] ??= EntryErrors::message($reason, $max);
    }

    public function take(string $name, bool $required = false): mixed
    {
        $raw = $this->remaining[$name] ?? null;
        unset($this->remaining[$name]);

        if (is_string($raw) && mb_check_encoding($raw, 'UTF-8') && ! str_contains($raw, "\0")) {
            $raw = mb_trim($raw);
        }

        if ($raw === null || $raw === '') {
            if ($required) {
                $this->error($name, 'required');
            }

            return null;
        }

        return $raw;
    }

    public function choice(string $name, array $choices, bool $required = false): ?string
    {
        $value = $this->take($name, $required);
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! array_key_exists($value, $choices)) {
            $this->error($name, 'choice');

            return null;
        }

        return $this->values[$name] = $value;
    }

    public function text(string $name, int $max, bool $required = false, bool $multiline = false): void
    {
        $value = $this->take($name, $required);
        if ($value === null) {
            return;
        }

        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $value)
            || (! $multiline && strpbrk($value, "\n\r\t") !== false)) {
            $this->error($name, 'text');
        } elseif (mb_strlen($value) > $max) {
            $this->error($name, 'length', $max);
        } else {
            $this->set($name, $value);
        }
    }

    public function flag(string $name, bool $required = false): ?bool
    {
        $value = $this->take($name, $required);
        if ($value === null) {
            return null;
        }

        if (! is_bool($value)) {
            $this->error($name, 'boolean');

            return null;
        }

        return $this->values[$name] = $value;
    }

    public function integer(string $name, int $max): void
    {
        $value = $this->take($name);
        if ($value === null) {
            return;
        }

        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/\A[0-9]{1,9}\z/', (string) $value)) {
            $this->error($name, 'integer');
        } elseif ((int) $value > $max) {
            $this->error($name, 'range');
        } else {
            $this->set($name, (int) $value);
        }
    }

    public function money(string $name, bool $required = false, bool $positive = false): ?string
    {
        return $this->decimal($name, null, $required, $positive);
    }

    public function quantity(string $name, int $max, bool $required = false, bool $positive = false): ?string
    {
        return $this->decimal($name, $max, $required, $positive);
    }

    private function decimal(string $name, ?int $max, bool $required, bool $positive): ?string
    {
        $value = $this->take($name, $required);
        if ($value === null) {
            return null;
        }

        // All arithmetic runs on decimal strings. Browser number controls may
        // supply a fractional quantity, but money must never pass through float.
        if ($max !== null && is_float($value) && is_finite($value)) {
            $value = json_encode($value, JSON_THROW_ON_ERROR);
        }

        if ((! is_int($value) && ! is_string($value))
            || ! preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/', (string) $value)) {
            $this->error($name, $max === null ? 'money' : 'number');

            return null;
        }

        $number = BigDecimal::of($value);
        if ($positive && $number->isZero()) {
            $this->error($name, 'positive');

            return null;
        }
        if ($max !== null && $number->isGreaterThan($max)) {
            $this->error($name, 'range');

            return null;
        }

        return $this->values[$name] = (string) $number->toScale(2);
    }

    public function child(Fields $child): array
    {
        if ($child->remaining !== []) {
            $child->error('present', 'unknown');
        }
        $this->errors += $child->errors;

        return $child->values;
    }

    public function validated(): array
    {
        if ($this->remaining !== []) {
            $this->error('input', 'unknown');
        }
        if ($this->errors !== []) {
            throw ValidationException::withMessages($this->errors);
        }

        return $this->values;
    }
}
