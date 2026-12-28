<?php

declare(strict_types=1);

namespace App\Domain\Currency;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The only outgoing request in this domain. No caller-supplied URL or query. */
final class EcbFeed
{
    private const string RECENT = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';

    private const string ARCHIVE = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

    public static function fetch(bool $history): string
    {
        $limit = $history ? 16 * 1024 * 1024 : 512 * 1024;
        $response = Http::connectTimeout(4)->timeout($history ? 30 : 12)
            ->withHeaders(['Accept' => 'application/xml, text/xml', 'Accept-Encoding' => 'identity'])
            ->withOptions([
                'allow_redirects' => false,
                'cookies' => false,
                'verify' => true,
                'decode_content' => false,
                'progress' => static function (float $total, float $received) use ($limit): void {
                    if ($total > $limit || $received > $limit) {
                        throw new RuntimeException('Oversize ECB response.');
                    }
                },
            ])
            ->get($history ? self::ARCHIVE : self::RECENT);

        $encoding = strtolower(trim($response->header('Content-Encoding')));
        $type = strtolower(trim(explode(';', $response->header('Content-Type'), 2)[0]));
        $length = $response->header('Content-Length');
        if (! $response->ok() || ! in_array($type, ['application/xml', 'text/xml'], true)
            || ! in_array($encoding, ['', 'identity'], true)
            || ($length !== '' && (! ctype_digit($length) || (int) $length > $limit))) {
            throw new RuntimeException('Unexpected ECB response.');
        }

        $body = $response->body();
        if (strlen($body) > $limit || ($length !== '' && strlen($body) !== (int) $length)) {
            throw new RuntimeException('Invalid ECB response length.');
        }

        return $body;
    }
}
