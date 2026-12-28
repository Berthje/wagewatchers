# Display currency

Each of the [51 work countries](markets.md) has one native currency. Entry storage, validation, publication, private history and export keep the native amounts. A display conversion in Explore changes no salary, rank, threshold or cohort. Conversion requires native and display rates from one [ECB fixing](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html). Keep the date, currency and attribution visible. When neither side is EUR, the interface shows both EUR quotations. A missing leg keeps the native unit throughout.

The six required quotes are CZK, DKK, HUF, PLN, RON and SEK. GBP, CHF, TRY, ISK and NOK are optional on each date. EUR is always one. Markets outside this basket still support reporting and comparison in the local currency. The country pack’s integer scale adjusts the size of rounding steps and review prompts. Never use it to convert money.

## Refreshing rates

Run the normal database migrations and enable the Laravel scheduler. The weekday refresh runs at 17:15 in `Europe/Brussels`. The [ECB reference rates page](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html) describes publication around 16:00 CET on working days, with TARGET closures. These indicative rates are for information only.

| Command | Source and purpose |
| --- | --- |
| `php artisan wagewatchers:rates` | Fetch the [ECB rolling 90-day feed](https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml). Rerun after a missed schedule or an outage. |
| `php artisan wagewatchers:rates --history` | Optionally backfill the [ECB archive](https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml) or pick up older corrections. The first complete basket in this archive is dated 2005-07-01. Earlier rows lack RON. |

Both commands require PHP XMLReader, PostgreSQL 18 and trusted outbound HTTPS access to `www.ecb.europa.eu`. There is no API key or configurable URL. Each invocation sends one GET with no query, cookies, credentials or application payload. Redirects and compressed responses are disabled. The connection timeout is four seconds. The rolling request has a 12-second timeout and a 512 KiB body limit. The archive has a 30-second timeout and a 16 MiB limit.

The parser checks the ECB XML vocabulary, calendar dates, currency codes, uniqueness and positive finite decimals. A missing required quote invalidates the response. A missing optional quotation remains unavailable for that date. Future dates, an expired latest fixing, malformed or oversized responses, and unexpected XML declarations such as DTDs fail before storage. The rolling feed also rejects dates older than its 90-day window plus seven days of tolerance.

A successful command prints the latest feed date, the number of validated baskets and the number appended. Unchanged rates append zero rows. A failed refresh returns a nonzero exit status. Monitor this exit status and the latest fixing date. Check connectivity, TLS trust, upstream format and database access before retrying. Do not edit historical rows to clear an alert.

## Storage and reads

PostgreSQL `exchange_rate_sets` stores six required and five nullable `numeric(24,12)` quotes together, plus a UUID, fixing date, revision, fetch time, feed name, provider, source body SHA-256 and canonical dated basket SHA-256. EUR always has rate 1. The source digest identifies the response used to append a revision. The application stores no raw XML body.

A transaction serializes imports and commits all validated dates together. Replaying a basket with different decimal padding leaves its revision unchanged. A correction creates the next revision of that fixing date. Reverting to an earlier price creates another revision. Database triggers reject in-place updates and deletes.

`App\Domain\Currency\ExchangeRates::on('YYYY-MM-DD')` returns the newest revision of the last available fixing on or before that date. It returns `null` for invalid or future dates, dates before the first stored fixing, or a gap longer than seven calendar days. Weekends and holidays use the most recent eligible date. A historical lookup measures age relative to its requested day.

`ExchangeRates::display()` uses today in Brussels. It returns a date, canonical decimal strings and the source. It reads no salary rows and never contacts the ECB. PostgreSQL resolves the applicable revision on each read. The application cache stores validated immutable baskets by ID and digest for up to 24 hours. An invalid cache entry or unavailable cache falls back to PostgreSQL. If no eligible fixing can be verified, the UI receives the following payload and offers only the selected country’s own currency, even when it is absent from the returned basket.

```json
{"date":null,"rates":{"EUR":"1"},"source":"ECB"}
```

## Arithmetic and boundaries

Each rate is the number of local currency units for one euro. For an amount in X displayed in Y, use `amount × rate(Y) ÷ rate(X)`. `RateSet::convert(string $amount, string $from, string $to)` uses decimal arithmetic and rounds the final result half up to two places. Pass the sum to this method for a total. A missing currency returns `null`. A malformed decimal raises `InvalidArgumentException`.

In the synthetic tests, 4.25 PLN and 25 CZK each equal EUR 1. PLN 8,500 therefore displays as EUR 2,000 or CZK 50,000. PLN 1 displays as CZK 5.88. Rounding the intermediate EUR amount would incorrectly produce CZK 6.00.

The service does not apply historic redenominations, inflation or purchasing power adjustments. The optional backfill covers complete baskets only. Public display always uses one recent date. It does not silently restate past salary data.

## Verification

Run the isolated tests against a disposable PostgreSQL test database. Feature tests use `RefreshDatabase`, fake every HTTP request and exercise a 501-date synthetic archive, retries, corrections, rollback, stale and missing prices, parser failures and unavailable cache or database.

```sh
docker compose exec -T -e DB_DATABASE=ww_entries php vendor/bin/pest tests/Feature/Currency tests/Unit/Currency
```
