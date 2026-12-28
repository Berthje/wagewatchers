<?php

declare(strict_types=1);

namespace App\Domain\Currency;

use InvalidArgumentException;
use XMLReader;

/** Parse only the ECB's dated eurofxref vocabulary, one fixing at a time. */
final class EcbXml
{
    private const string ENVELOPE = 'http://www.gesmes.org/xml/2002-08-01';

    private const string RATES = 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref';

    /** @return array<string, RateSet> */
    public static function parse(string $body, string $today, bool $history): array
    {
        // The feed is ASCII XML. Reject markup declarations, DTDs, character
        // encoding tricks and entities before invoking libxml.
        self::require($body !== '' && ! preg_match('/[^\x09\x0A\x0D\x20-\x7E]|<!|&/', $body));
        $previous = libxml_use_internal_errors(true);
        $reader = new XMLReader;
        try {
            libxml_clear_errors();
            self::require($reader->XML($body, 'UTF-8', LIBXML_NONET | LIBXML_NOBLANKS));
            $reader->setParserProperty(XMLReader::LOADDTD, false);
            $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);

            $sets = [];
            $seen = [];
            $inCube = false;
            $hasCube = false;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::END_ELEMENT) {
                    if ($reader->depth === 1 && $reader->namespaceURI === self::RATES) {
                        $inCube = false;
                    }

                    continue;
                }
                if ($reader->nodeType === XMLReader::TEXT && ! $inCube && in_array($reader->depth, [2, 3], true)) {
                    continue; // Subject and sender name.
                }

                self::require($reader->nodeType === XMLReader::ELEMENT);
                if ($reader->namespaceURI === self::ENVELOPE) {
                    self::require(! $inCube && match ($reader->depth) {
                        0 => $reader->localName === 'Envelope',
                        1 => in_array($reader->localName, ['subject', 'Sender'], true),
                        2 => $reader->localName === 'name',
                        default => false,
                    });

                    continue;
                }

                self::require($reader->namespaceURI === self::RATES && $reader->localName === 'Cube' && ! $reader->isEmptyElement);
                if ($reader->depth === 1) {
                    self::require(! $hasCube);
                    $hasCube = $inCube = true;

                    continue;
                }

                self::require($inCube && $reader->depth === 2 && $reader->attributeCount === 1);
                $date = $reader->getAttribute('time') ?? '';
                self::require(RateSet::validDate($date) && $date <= $today && ! isset($seen[$date]));
                $seen[$date] = true;
                self::require(count($seen) <= ($history ? 12000 : 100));
                $quotes = self::quotes($reader);

                // Older archive rows predate the six-currency basket. In
                // particular, a historic ROL quote cannot stand in for RON.
                if ($history && $date < RateSet::FIRST_COMPLETE_DATE) {
                    continue;
                }
                $sets[$date] = new RateSet($date, array_intersect_key($quotes, array_flip(RateSet::SUPPORTED)));
            }
            self::require($sets !== [] && ! $inCube && libxml_get_last_error() === false);
            ksort($sets);

            return $sets;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return array<string, string> */
    private static function quotes(XMLReader $reader): array
    {
        $quotes = [];
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->depth === 2) {
                    self::require($quotes !== []);

                    return $quotes;
                }

                continue;
            }

            self::require($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 3
                && $reader->namespaceURI === self::RATES && $reader->localName === 'Cube'
                && $reader->attributeCount === 2 && count($quotes) < 128);
            $code = $reader->getAttribute('currency') ?? '';
            $quote = $reader->getAttribute('rate') ?? '';
            self::require(preg_match('/^[A-Z]{3}$/D', $code) === 1 && $code !== 'EUR'
                && ! isset($quotes[$code]) && RateSet::validRate($quote));
            $quotes[$code] = $quote;
        }

        throw new InvalidArgumentException('Truncated ECB feed.');
    }

    private static function require(bool $valid): void
    {
        if (! $valid) {
            throw new InvalidArgumentException('Invalid ECB feed.');
        }
    }
}
