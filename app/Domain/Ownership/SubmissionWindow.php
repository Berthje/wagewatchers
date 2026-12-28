<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use Illuminate\Http\Request;

/**
 * A short-lived, encrypted, HttpOnly cookie establishes the pre-submit session.
 * It survives a rotated Laravel session if the response and Set-Cookie are lost.
 * It is never sufficient on its own to recover an entry.
 */
final class SubmissionWindow
{
    private const COOKIE = 'ww_submit';

    public static function start(Request $request): string
    {
        $scope = self::scope($request) ?? Capabilities::secret();
        $expires = now()->addMinutes(10)->timestamp;
        PrivateRequest::cookie($request, self::COOKIE, $expires.'.'.$scope, $expires);

        return $request->session()->token();
    }

    public static function scope(Request $request): ?string
    {
        $cookie = $request->cookie(self::COOKIE);
        if (! is_string($cookie) || ! preg_match('/^(\d+)\.([0-9a-f]{64})$/D', $cookie, $parts)) {
            return null;
        }

        return (int) $parts[1] > now()->timestamp ? $parts[2] : null;
    }

    public static function clear(Request $request): void
    {
        PrivateRequest::cookie($request, self::COOKIE, null);
    }
}
