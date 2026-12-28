<?php

declare(strict_types=1);

namespace Tests\Unit\Currency;

/** Deliberately round, synthetic prices for arithmetic and import tests. */
final class FeedFixture
{
    public const array QUOTES = [
        'CZK' => '25.000',
        'DKK' => '7.5',
        'HUF' => '400',
        'PLN' => '4.2500',
        'RON' => '5',
        'SEK' => '11.50',
    ];

    public const array HEADERS = ['Content-Type' => 'text/xml; charset=UTF-8'];

    public static function envelope(string $days): string
    {
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01"
                xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
                <gesmes:subject>Reference rates</gesmes:subject>
                <gesmes:Sender><gesmes:name>European Central Bank</gesmes:name></gesmes:Sender>
                <Cube>
                    {$days}
                </Cube>
            </gesmes:Envelope>
            XML;
    }

    public static function day(string $date = '2026-04-03', array $quotes = self::QUOTES): string
    {
        $xml = '<Cube time="'.$date.'">';
        foreach ($quotes as $currency => $quote) {
            $xml .= '<Cube currency="'.$currency.'" rate="'.$quote.'"/>';
        }

        return $xml.'</Cube>';
    }

    public static function feed(string $date = '2026-04-03', array $quotes = self::QUOTES): string
    {
        return self::envelope(self::day($date, $quotes));
    }
}
