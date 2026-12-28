<?php

declare(strict_types=1);

use App\Domain\Currency\EcbXml;
use Tests\Unit\Currency\FeedFixture;

it('keeps only the six requested quotes in chronological order across a leap day', function () {
    $body = FeedFixture::envelope(FeedFixture::day('2024-03-01', ['USD' => '1.5'] + FeedFixture::QUOTES)
        .FeedFixture::day('2024-02-29'));
    $sets = EcbXml::parse($body, '2024-03-01', false);
    expect(array_keys($sets))->toBe(['2024-02-29', '2024-03-01'])
        ->and($sets['2024-03-01']->rates)->not->toHaveKey('USD')
        ->and($sets['2024-03-01']->rates['EUR'])->toBe('1');
});

it('does not silently reinterpret the old Romanian leu when backfilling the archive', function () {
    $old = ['ROL' => '50000'] + array_diff_key(FeedFixture::QUOTES, ['RON' => 1]);
    $body = FeedFixture::envelope(FeedFixture::day('2005-07-01').FeedFixture::day('2005-06-30', $old));
    expect(array_keys(EcbXml::parse($body, '2005-07-01', true)))->toBe(['2005-07-01'])
        ->and(fn () => EcbXml::parse($body, '2005-07-01', false))->toThrow(InvalidArgumentException::class);
});

it('rejects unsafe, truncated, ambiguous and incomplete ECB XML', function (string $body) {
    $before = libxml_use_internal_errors();
    expect(fn () => EcbXml::parse($body, '2026-04-03', false))->toThrow(InvalidArgumentException::class)
        ->and(libxml_use_internal_errors())->toBe($before);
})->with([
    'empty' => '',
    'no dates' => FeedFixture::envelope(''),
    'truncated after complete sets' => substr(FeedFixture::feed(), 0, -15),
    'truncated quote' => substr(FeedFixture::feed(), 0, -75),
    'other format' => '<html><body>try again</body></html>',
    'other namespace' => str_replace('www.ecb.int', 'other.invalid', FeedFixture::feed()),
    'duplicate dates' => FeedFixture::envelope(FeedFixture::day().FeedFixture::day()),
    'invalid date' => FeedFixture::feed('2026-02-29'),
    'date and time' => FeedFixture::feed('2026-04-03T13:00:00Z'),
    'tomorrow' => FeedFixture::feed('2026-04-04'),
    'no prices' => FeedFixture::feed('2026-04-03', []),
    'partial' => FeedFixture::feed('2026-04-03', array_slice(FeedFixture::QUOTES, 1)),
    'duplicate quote' => str_replace('currency="DKK"', 'currency="CZK"', FeedFixture::feed()),
    'duplicate attribute' => str_replace('currency="DKK"', 'currency="DKK" currency="USD"', FeedFixture::feed()),
    'unexpected attribute' => str_replace('currency="DKK"', 'currency="DKK" valid="no"', FeedFixture::feed()),
    'wrong case' => str_replace('currency="DKK"', 'currency="dkk"', FeedFixture::feed()),
    'bad code' => FeedFixture::feed('2026-04-03', ['ABCD' => '1'] + FeedFixture::QUOTES),
    'different base' => FeedFixture::feed('2026-04-03', ['EUR' => '2'] + FeedFixture::QUOTES),
    'invalid unused rate' => FeedFixture::feed('2026-04-03', ['GBP' => '0.00'] + FeedFixture::QUOTES),
    'zero' => FeedFixture::feed('2026-04-03', ['PLN' => '0.0000'] + FeedFixture::QUOTES),
    'negative' => FeedFixture::feed('2026-04-03', ['RON' => '-1'] + FeedFixture::QUOTES),
    'exponent' => FeedFixture::feed('2026-04-03', ['HUF' => '4e2'] + FeedFixture::QUOTES),
    'NaN' => FeedFixture::feed('2026-04-03', ['CZK' => 'NaN'] + FeedFixture::QUOTES),
    'infinity' => FeedFixture::feed('2026-04-03', ['DKK' => 'Infinity'] + FeedFixture::QUOTES),
    'doctype' => str_replace('<gesmes:Envelope', '<!DOCTYPE xml><gesmes:Envelope', FeedFixture::feed()),
    'external reference' => str_replace('<gesmes:Envelope', '<!DOCTYPE xml [<!ENTITY x SYSTEM "file:///nonexistent">]><gesmes:Envelope', FeedFixture::feed()),
    'numeric entity' => str_replace('4.2500', '&#52;.2500', FeedFixture::feed()),
    'hidden bytes' => str_replace('4.2500', "4.25\0", FeedFixture::feed()),
    'instruction' => str_replace('<Cube>', '<?other test?><Cube>', FeedFixture::feed()),
    'second container' => str_replace('</gesmes:Envelope>', '<Cube>'.FeedFixture::day('2026-04-02').'</Cube></gesmes:Envelope>', FeedFixture::feed()),
    'nested prices' => FeedFixture::envelope('<Cube time="2026-04-01">'.FeedFixture::day().'</Cube>'),
]);
