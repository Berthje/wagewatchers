<?php

declare(strict_types=1);

namespace App\Domain\Currency;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** One dated ECB basket. Every rate is quoted in units of that currency per EUR. */
final readonly class RateSet
{
    public const array FOREIGN = ['CZK', 'DKK', 'HUF', 'PLN', 'RON', 'SEK'];

    public const array OPTIONAL = ['GBP', 'CHF', 'ISK', 'NOK', 'TRY'];

    public const array SUPPORTED = [...self::FOREIGN, ...self::OPTIONAL];

    public const string FIRST_COMPLETE_DATE = '2005-07-01';

    public const int MAX_AGE_DAYS = 7;

    /** @var array<string, string> */
    public array $rates;

    public string $digest;

    /** @param array<string, string> $quotes */
    public function __construct(
        public string $date,
        array $quotes,
        public ?string $id = null,
    ) {
        if (! self::validDate($date) || $date < self::FIRST_COMPLETE_DATE || array_diff_key($quotes, array_flip(self::SUPPORTED)) !== []) {
            throw new InvalidArgumentException('Invalid ECB fixing date or basket.');
        }

        $rates = ['EUR' => '1'];
        foreach (self::SUPPORTED as $currency) {
            if (! array_key_exists($currency, $quotes) && in_array($currency, self::OPTIONAL, true)) {
                continue;
            }
            $quote = $quotes[$currency] ?? null;
            if (! is_string($quote) || ! self::validRate($quote)) {
                throw new InvalidArgumentException('Incomplete or invalid ECB fixing.');
            }

            // Canonical strings give the feed, Postgres numeric and cache the same digest.
            $rates[$currency] = str_contains($quote, '.') ? rtrim(rtrim($quote, '0'), '.') : $quote;
        }

        $this->rates = $rates;
        $this->digest = hash('sha256', json_encode([$date, $rates], JSON_THROW_ON_ERROR));
    }

    public static function validDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function validRate(string $quote): bool
    {
        return preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,12})?$/D', $quote) === 1
            && trim($quote, '0.') !== '';
    }

    /** Round the final result once, including for non-EUR cross rates. */
    public function convert(string $amount, string $from, string $to): ?string
    {
        if (! isset($this->rates[$from], $this->rates[$to])) {
            return null;
        }
        if (! preg_match('/^-?(?:0|[1-9]\d{0,23})(?:\.\d{1,12})?$/D', $amount)) {
            throw new InvalidArgumentException('A decimal amount is required.');
        }

        return (string) BigDecimal::of($amount)
            ->multipliedBy($this->rates[$to])
            ->dividedBy($this->rates[$from], 2, RoundingMode::HalfUp);
    }
}
