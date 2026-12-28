<?php

declare(strict_types=1);

use App\Domain\Currency\RateSet;
use Tests\Unit\Currency\FeedFixture;

it('quotes local units per EUR and rounds the final cross currency amount once', function (string $amount, string $from, string $to, ?string $expected) {
    $set = new RateSet('2026-04-03', FeedFixture::QUOTES);

    expect($set->convert($amount, $from, $to))->toBe($expected);
})->with([
    ['8500', 'PLN', 'EUR', '2000.00'],
    ['8500', 'PLN', 'CZK', '50000.00'],
    ['2000', 'EUR', 'PLN', '8500.00'],
    ['1.00', 'PLN', 'CZK', '5.88'], // EUR rounded first would produce 6.00.
    ['0.0002', 'EUR', 'CZK', '0.01'],
    ['-0.0002', 'EUR', 'CZK', '-0.01'],
    ['0.000199999999', 'EUR', 'CZK', '0.00'],
    ['0.01', 'SEK', 'SEK', '0.01'],
    ['1.005', 'EUR', 'EUR', '1.01'],
    ['0', 'DKK', 'RON', '0.00'],
    ['9007199254740993.01', 'EUR', 'HUF', '3602879701896397204.00'],
    ['1', 'BGN', 'EUR', null],
    ['2', 'EUR', 'USD', null],
    ['2', 'usd', 'usd', null],
]);

it('uses a stable digest independent of database scale, order and snapshot id', function () {
    $set = new RateSet('2026-04-03', FeedFixture::QUOTES);
    $fromSql = new RateSet('2026-04-03', array_reverse(['PLN' => '4.250000000000'] + FeedFixture::QUOTES), 'frozen');
    expect($fromSql->digest)->toBe($set->digest)
        ->and($fromSql->rates)->toBe([
            'EUR' => '1', 'CZK' => '25', 'DKK' => '7.5', 'HUF' => '400', 'PLN' => '4.25', 'RON' => '5', 'SEK' => '11.5',
        ])
        ->and($set->digest)->not->toBe((new RateSet('2026-04-04', FeedFixture::QUOTES))->digest);
});

it('refuses non-decimal and non-finite amounts', function (string $amount) {
    (new RateSet('2026-04-03', FeedFixture::QUOTES))->convert($amount, 'EUR', 'RON');
})->with(['', '1e3', '2,5', ' 2000', 'NaN', 'Infinity', '0.1234567891234', "10\n", '5.'])
    ->throws(InvalidArgumentException::class);

it('validates every decimal at full database precision', function () {
    expect(RateSet::validRate('0.000000000001'))->toBeTrue()
        ->and(RateSet::validRate('999999999999.999999999999'))->toBeTrue()
        ->and(RateSet::validRate('1000000000000'))->toBeFalse()
        ->and(RateSet::validRate('0.0000000000001'))->toBeFalse();
});

it('rejects rounded, incomplete and extraneous quote maps', function (array $invalid) {
    new RateSet('2026-04-03', $invalid);
})->with([
    'float' => [['PLN' => 4.25] + FeedFixture::QUOTES],
    'null' => [['RON' => null] + FeedFixture::QUOTES],
    'missing' => [array_slice(FeedFixture::QUOTES, 1)],
    'foreign' => [FeedFixture::QUOTES + ['USD' => '1']],
    'conflicting base' => [FeedFixture::QUOTES + ['EUR' => '1']],
])->throws(InvalidArgumentException::class);
