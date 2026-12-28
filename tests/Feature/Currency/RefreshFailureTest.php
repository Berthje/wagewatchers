<?php

declare(strict_types=1);

use App\Domain\Currency\ExchangeRates;
use App\Domain\Currency\RefreshRates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Unit\Currency\FeedFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-04-03T17:15:00+02:00'));
    Http::preventStrayRequests();
});

it('preserves the prior usable fixing and provides a nonzero exit on a failed refresh', function (int $status, string $body, array $headers) {
    Http::fakeSequence()
        ->push(FeedFixture::feed('2026-04-02'), 200, FeedFixture::HEADERS)
        ->push($body, $status, $headers);
    (new RefreshRates)->refresh();
    $before = ExchangeRates::display();
    $this->artisan('wagewatchers:rates')->expectsOutputToContain('ECB refresh failed.')->assertFailed();
    expect(DB::table('exchange_rate_sets')->count())->toBe(1)
        ->and(ExchangeRates::display())->toBe($before)
        ->and($before['date'])->toBe('2026-04-02');
    Http::assertSentCount(2);
})->with([
    'redirect' => [302, FeedFixture::feed(), FeedFixture::HEADERS + ['Location' => 'https://example.invalid/']],
    'http throttling' => [429, FeedFixture::feed(), FeedFixture::HEADERS],
    'upstream failure' => [503, '', []],
    'no content type' => [200, FeedFixture::feed(), []],
    'HTML' => [200, FeedFixture::feed(), ['Content-Type' => 'text/html']],
    'compressed' => [200, FeedFixture::feed(), FeedFixture::HEADERS + ['Content-Encoding' => 'gzip']],
    'length mismatch' => [200, FeedFixture::feed(), FeedFixture::HEADERS + ['Content-Length' => '5']],
    'nonnumeric length' => [200, FeedFixture::feed(), FeedFixture::HEADERS + ['Content-Length' => '12e5']],
    'oversized length' => [200, FeedFixture::feed(), FeedFixture::HEADERS + ['Content-Length' => '530000']],
    'oversized actual body' => [200, FeedFixture::feed().str_repeat(' ', 524288), FeedFixture::HEADERS],
    'empty body' => [200, '', FeedFixture::HEADERS],
    'older than seven days' => [200, FeedFixture::feed('2026-03-26'), FeedFixture::HEADERS],
    'out of window correction' => [200, FeedFixture::envelope(FeedFixture::day().FeedFixture::day('2008-05-01')), FeedFixture::HEADERS],
    'future' => [200, FeedFixture::feed('2026-04-04'), FeedFixture::HEADERS],
    'partial final day' => [200, FeedFixture::envelope(FeedFixture::day().FeedFixture::day('2026-04-01', ['PLN' => '4.4'])), FeedFixture::HEADERS],
]);

it('returns only EUR during a connection failure without stored rates', function () {
    Http::fake(['*' => Http::failedConnection()]);
    $this->artisan('wagewatchers:rates')->assertFailed();
    expect(ExchangeRates::display())->toBe(['date' => null, 'rates' => ['EUR' => '1'], 'source' => 'ECB'])
        ->and(DB::table('exchange_rate_sets')->count())->toBe(0);
});

it('rolls back earlier batches if a later archive batch cannot be committed', function () {
    $days = '';
    $day = CarbonImmutable::parse('2026-04-03');
    for ($i = 0; $i < 251; $i++) {
        $days .= FeedFixture::day($day->subDays($i)->toDateString());
    }
    Http::fake(['*' => Http::response(FeedFixture::envelope($days), 200, FeedFixture::HEADERS)]);
    DB::statement("ALTER TABLE exchange_rate_sets ADD CONSTRAINT synthetic_failure CHECK (fixing_date <> DATE '2026-04-03')");
    $this->artisan('wagewatchers:rates --history')->assertFailed();
    expect(DB::table('exchange_rate_sets')->count())->toBe(0);
});

it('fails closed on database unavailability, even if a good snapshot was previously cached', function () {
    Http::fake(['*' => Http::response(FeedFixture::feed(), 200, FeedFixture::HEADERS)]);
    (new RefreshRates)->refresh();
    expect(ExchangeRates::display()['date'])->toBe('2026-04-03');

    DB::beginTransaction();
    try {
        DB::statement('ALTER TABLE exchange_rate_sets RENAME TO isolated_unavailable_exchange_rate_sets');
        $display = ExchangeRates::display();
    } finally {
        DB::rollBack();
    }
    expect($display)->toBe(['date' => null, 'rates' => ['EUR' => '1'], 'source' => 'ECB']);
    Http::assertSentCount(1);
});
