<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use Illuminate\Support\Facades\RateLimiter;

final readonly class AbuseControl
{
    public function honeypot(): void
    {
        if (request()->filled('website')) {
            PrivateRequest::deny(422, 'invalid_request');
        }
    }

    /** Coarse network prefixes rotate daily. Never send an address to the cache. */
    private function network(): string
    {
        $ip = inet_pton(request()->ip() ?? '0.0.0.0') ?: '';
        $prefix = substr($ip, 0, strlen($ip) === 16 ? 7 : 3);

        return Capabilities::digest('network-'.now()->format('Y-m-d'), $prefix);
    }

    public function limit(string $action, int $sessionLimit, int $networkLimit, int $seconds = 600): void
    {
        $session = request()->session();
        if (! $session->has('rate_scope')) {
            $session->put('rate_scope', Capabilities::secret());
        }

        $this->hit($action.'-network', $this->network(), $networkLimit, $seconds);
        $this->hit($action.'-session', $session->get('rate_scope'), $sessionLimit, $seconds);
    }

    public function submission(array $input): void
    {
        $this->limit('submit', 5, 80);
        // Briefly slow coordinated, near-simultaneous copies. Equal pay by itself is never a signal.
        unset($input['company_name'], $input['notes'], $input['raw_title']);
        $this->hit('burst', $this->network().Capabilities::fingerprint('shape', $input), 12, 120);
    }

    private function hit(string $action, string $bucket, int $max, int $seconds): void
    {
        $key = 'ww-'.Capabilities::digest($action, $bucket);
        if (RateLimiter::hit($key, $seconds) > $max) {
            abort(response()->json(['code' => 'retry_later'], 429, [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
            ]));
        }
    }
}
