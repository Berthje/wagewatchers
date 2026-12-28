<?php

declare(strict_types=1);

use App\Domain\Currency\ExchangeRates;
use App\Domain\Currency\RefreshRates;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Unit\Currency\FeedFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-04-03T17:15:00+02:00'));
    Http::preventStrayRequests();
});

it('offers only EUR before initialization and never makes an outbound request during reads', function () {
    Http::fake();
    expect(ExchangeRates::display())->toBe(['date' => null, 'rates' => ['EUR' => '1'], 'source' => 'ECB'])
        ->and(ExchangeRates::on('2026-04-01'))->toBeNull()
        ->and(ExchangeRates::on('2026-04-31'))->toBeNull()
        ->and(ExchangeRates::on('yesterday'))->toBeNull();
    Http::assertNothingSent();
});

it('imports only from the fixed ECB endpoint with bounded GETs, no payload, redirects or credentials', function () {
    $xml = FeedFixture::envelope(FeedFixture::day().FeedFixture::day('2026-04-02'));
    Http::fake(function (Request $request, array $options) use ($xml) {
        expect($options)->toMatchArray([
            'timeout' => 12, 'connect_timeout' => 4, 'verify' => true,
            'allow_redirects' => false, 'cookies' => false, 'decode_content' => false,
        ])->and($request->method())->toBe('GET')
            ->and($request->url())->toBe('https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml')
            ->and($request->body())->toBe('')
            ->and($request->hasHeader('Accept-Encoding', 'identity'))->toBeTrue()
            ->and($request->hasHeader('Authorization'))->toBeFalse()
            ->and($request->hasHeader('Cookie'))->toBeFalse()
            ->and($request->hasHeader('Referer'))->toBeFalse()
            ->and(fn () => $options['progress'](524289, 0))->toThrow(RuntimeException::class)
            ->and(fn () => $options['progress'](0, 524289))->toThrow(RuntimeException::class);

        return Http::response($xml, 200, FeedFixture::HEADERS);
    });
    $this->artisan('wagewatchers:rates')->expectsOutputToContain('Validated 2, appended 2.')->assertSuccessful();
    expect(ExchangeRates::display())->toBe([
        'date' => '2026-04-03',
        'rates' => ['EUR' => '1', 'CZK' => '25', 'DKK' => '7.5', 'HUF' => '400', 'PLN' => '4.25', 'RON' => '5', 'SEK' => '11.5'],
        'source' => 'ECB',
    ]);
    $row = DB::table('exchange_rate_sets')->where('fixing_date', '2026-04-03')->first();
    expect($row->provider)->toBe('ECB')
        ->and($row->feed)->toBe('90d')
        ->and($row->source_sha256)->toBe(hash('sha256', $xml))
        ->and($row->rates_sha256)->toBe(ExchangeRates::on('2026-04-03')->digest)
        ->and($row->pln)->toBe('4.250000000000')
        ->and(ExchangeRates::on('2026-04-03')->id)->toBe($row->id)
        ->and(DB::table('metric_facts')->count())->toBe(0);
    Http::assertSentCount(1);
});

it('backfills historical dates in batches with an idempotent retry and fixed archive endpoint', function () {
    $days = FeedFixture::day('2005-06-30', ['ROL' => '50000']);
    $day = CarbonImmutable::parse('2026-04-03');
    for ($i = 0; $i < 501; $i++) {
        $days .= FeedFixture::day($day->subDays($i)->toDateString());
    }
    Http::fake([
        'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml' => Http::response(
            FeedFixture::envelope($days), 200, ['Content-Type' => 'application/xml']
        ),
    ]);
    $this->artisan('wagewatchers:rates --history')->expectsOutputToContain('Validated 501, appended 501.')->assertSuccessful();
    $this->artisan('wagewatchers:rates --history')->expectsOutputToContain('Validated 501, appended 0.')->assertSuccessful();
    expect(DB::table('exchange_rate_sets')->where('feed', 'history')->count())->toBe(501)
        ->and(ExchangeRates::on('2005-06-30'))->toBeNull()
        ->and(ExchangeRates::on('2025-04-01')->convert('8500', 'PLN', 'CZK'))->toBe('50000.00');
    Http::assertSentCount(2);
});

it('selects only prior fixings across weekends, gaps and changing Brussels calendar dates', function () {
    $body = FeedFixture::envelope(FeedFixture::day().FeedFixture::day('2026-03-20', ['PLN' => '5'] + FeedFixture::QUOTES));
    Http::fake(['*' => Http::response($body, 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    expect(ExchangeRates::on('2026-03-19'))->toBeNull()
        ->and(ExchangeRates::on('2026-03-22')->date)->toBe('2026-03-20')
        ->and(ExchangeRates::on('2026-03-27')->convert('100', 'EUR', 'PLN'))->toBe('500.00')
        ->and(ExchangeRates::on('2026-03-28'))->toBeNull()
        ->and(ExchangeRates::on('2026-04-02'))->toBeNull()
        ->and(ExchangeRates::on('2026-04-04'))->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-04-10T21:59:59Z'));
    expect(ExchangeRates::display()['date'])->toBe('2026-04-03');
    $this->travelTo(CarbonImmutable::parse('2026-04-10T22:00:00Z'));
    expect(ExchangeRates::display())->toBe(['date' => null, 'rates' => ['EUR' => '1'], 'source' => 'ECB'])
        ->and(ExchangeRates::on('2026-04-03')->date)->toBe('2026-04-03');
    Http::assertSentCount(1);
});

it('appends corrections and reversals without mutating earlier snapshots or serving stale cache entries', function () {
    $initial = FeedFixture::feed();
    $same = FeedFixture::feed('2026-04-03', ['PLN' => '4.25'] + FeedFixture::QUOTES);
    $changed = FeedFixture::feed('2026-04-03', ['PLN' => '4.5'] + FeedFixture::QUOTES);
    Http::fakeSequence()
        ->push($initial, 200, FeedFixture::HEADERS)
        ->push($same, 200, FeedFixture::HEADERS)
        ->push($changed, 200, FeedFixture::HEADERS)
        ->push($initial, 200, FeedFixture::HEADERS);

    $service = new RefreshRates;
    expect($service->refresh()['appended'])->toBe(1);
    $old = ExchangeRates::on('2026-04-03');
    expect($service->refresh()['appended'])->toBe(0)
        ->and(ExchangeRates::on('2026-04-03')->id)->toBe($old->id)
        ->and($service->refresh()['appended'])->toBe(1)
        ->and(ExchangeRates::on('2026-04-03')->id)->not->toBe($old->id)
        ->and(ExchangeRates::display()['rates']['PLN'])->toBe('4.5')
        ->and($old->convert('8500', 'PLN', 'EUR'))->toBe('2000.00')
        ->and($service->refresh()['appended'])->toBe(1)
        ->and(ExchangeRates::display()['rates']['PLN'])->toBe('4.25')
        ->and(DB::table('exchange_rate_sets')->orderBy('revision')->pluck('pln')->all())
        ->toBe(['4.250000000000', '4.500000000000', '4.250000000000']);
});

it('does not replace a more recently fetched revision with an older concurrent response', function () {
    Http::fakeSequence()->push(FeedFixture::feed(), 200, FeedFixture::HEADERS)
        ->push(FeedFixture::feed('2026-04-03', ['PLN' => '9'] + FeedFixture::QUOTES), 200, FeedFixture::HEADERS);
    $service = new RefreshRates;
    $service->refresh();
    $this->travelTo(CarbonImmutable::parse('2026-04-03T17:00:00+02:00'));
    expect($service->refresh()['appended'])->toBe(0)
        ->and(ExchangeRates::display()['rates']['PLN'])->toBe('4.25');
});

it('repairs invalid cached quotes with verified decimal values from PostgreSQL', function () {
    Http::fake(['*' => Http::response(FeedFixture::feed(), 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    $row = DB::table('exchange_rate_sets')->first();
    $key = 'ecb:v1:'.$row->id.':'.$row->rates_sha256;
    expect(Cache::has($key))->toBeFalse();
    Cache::put($key, ['PLN' => '10'] + FeedFixture::QUOTES, 60);
    expect(ExchangeRates::display()['rates']['PLN'])->toBe('4.25')
        ->and(Cache::get($key)['PLN'])->toBe('4.250000000000');
    DB::enableQueryLog();
    DB::flushQueryLog();
    ExchangeRates::display();
    expect(DB::getQueryLog())->toHaveCount(1);
    DB::disableQueryLog();
});

it('does not require a working cache to convert verified rates', function () {
    Http::fake(['*' => Http::response(FeedFixture::feed(), 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    Cache::shouldReceive('get')->once()->andThrow(new RuntimeException('Cache offline'));
    Cache::shouldReceive('put')->once()->andThrow(new RuntimeException('Cache offline'));
    expect(ExchangeRates::display()['rates']['PLN'])->toBe('4.25');
});

it('refuses to cache an inconsistent snapshot even if the typed rates are positive', function () {
    Http::fake(['*' => Http::response(FeedFixture::feed(), 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    $row = DB::table('exchange_rate_sets')->first();
    unset($row->id);
    $row->revision = 2;
    $row->pln = '9';
    $id = DB::table('exchange_rate_sets')->insertGetId((array) $row);
    expect(ExchangeRates::display()['rates'])->toBe(['EUR' => '1'])
        ->and(Cache::has('ecb:v1:'.$id.':'.$row->rates_sha256))->toBeFalse();
});

it('enforces append-only snapshots and finite positive rates in PostgreSQL', function () {
    Http::fake(['*' => Http::response(FeedFixture::feed(), 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    $row = (array) DB::table('exchange_rate_sets')->first();
    unset($row['id']);
    $row['revision'] = 2;
    $table = fn () => DB::table('exchange_rate_sets');

    expect(fn () => DB::transaction(fn () => $table()->update(['czk' => 10])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $table()->delete()))->toThrow(QueryException::class);
    foreach (['0', '-1', 'NaN', 'Infinity', null] as $quote) {
        expect(fn () => DB::transaction(fn () => $table()->insert(['pln' => $quote] + $row)))->toThrow(QueryException::class);
    }
    expect($table()->count())->toBe(1);
});
