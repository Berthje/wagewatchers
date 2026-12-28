<?php

declare(strict_types=1);

namespace App\Domain\Currency;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDOException;
use Throwable;

/** Read-only lookups. A browser request never contacts the ECB. */
final class ExchangeRates
{
    /** @return array{date: ?string, rates: array<string, string>, source: string} */
    public static function display(): array
    {
        $fixing = self::on(now('Europe/Brussels')->toDateString());

        return [
            'date' => $fixing?->date,
            'rates' => $fixing?->rates ?? ['EUR' => '1'],
            'source' => 'ECB',
        ];
    }

    /** The last available fixing on or before a calendar date, at most seven days old. */
    public static function on(string $date): ?RateSet
    {
        if (! RateSet::validDate($date) || $date < RateSet::FIRST_COMPLETE_DATE || $date > now('Europe/Brussels')->toDateString()) {
            return null;
        }

        $earliest = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Brussels')
            ->subDays(RateSet::MAX_AGE_DAYS)->toDateString();

        try {
            // Always resolve the revision in PostgreSQL so a corrected fixing
            // takes effect even when the previous immutable basket is cached.
            $row = DB::table('exchange_rate_sets')->useWritePdo()
                ->whereBetween('fixing_date', [$earliest, $date])
                ->orderByDesc('fixing_date')->orderByDesc('revision')
                ->first(['id', 'fixing_date', 'rates_sha256']);

            return $row === null ? null : self::read($row);
        } catch (PDOException) {
            return null;
        }
    }

    private static function read(object $row): ?RateSet
    {
        $key = 'ecb:v1:'.$row->id.':'.$row->rates_sha256;

        try {
            $quotes = Cache::get($key);
            if (is_array($quotes)) {
                $cached = self::validated($row, $quotes);
                if ($cached !== null) {
                    return $cached;
                }
            }
        } catch (Throwable) {
            // A cache outage does not invalidate a verified database snapshot.
        }

        $stored = DB::table('exchange_rate_sets')->useWritePdo()->where('id', $row->id)->first();
        if ($stored === null) {
            return null;
        }
        $quotes = [];
        foreach (RateSet::SUPPORTED as $currency) {
            if (isset($stored->{strtolower($currency)})) {
                $quotes[$currency] = $stored->{strtolower($currency)};
            }
        }
        $rates = self::validated($row, $quotes);
        if ($rates !== null) {
            try {
                Cache::put($key, $quotes, 86400);
            } catch (Throwable) {
                // Optional acceleration only.
            }
        }

        return $rates;
    }

    private static function validated(object $row, array $quotes): ?RateSet
    {
        try {
            $set = new RateSet($row->fixing_date, $quotes, $row->id);

            return hash_equals($row->rates_sha256, $set->digest) ? $set : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
