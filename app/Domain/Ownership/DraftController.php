<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class DraftController
{
    private const COOKIE = 'ww_draft';

    private static function digest(Request $request): ?string
    {
        $secret = $request->cookie(self::COOKIE);

        return is_string($secret) ? Capabilities::digest('draft', $secret) : null;
    }

    public static function forget(Request $request): void
    {
        if ($digest = self::digest($request)) {
            DB::table('private_drafts')->where('digest', $digest)->delete();
        }
        PrivateRequest::cookie($request, self::COOKIE, null);
    }

    public function store(Request $request, AbuseControl $abuse): array
    {
        $abuse->limit('draft', 120, 2000, 300);
        $input = $request->validate(['input' => ['required', 'array', 'max:90']])['input'];
        if (array_intersect(['key', 'recovery_key', 'status_key', 'csrf_token', '_token', 'adult', 'consent'], array_keys($input))) {
            PrivateRequest::deny(422, 'invalid_draft');
        }

        return DB::transaction(function () use ($request, $input) {
            $digest = self::digest($request);
            $existing = $digest ? DB::table('private_drafts')->where('digest', $digest)->lockForUpdate()->first() : null;
            if ($existing && Carbon::parse($existing->expires_at)->isFuture()) {
                $expiry = Carbon::parse($existing->expires_at);
            } else {
                self::forget($request);
                $secret = Capabilities::secret();
                $digest = Capabilities::digest('draft', $secret);
                $expiry = now()->addDay();
                PrivateRequest::cookie($request, self::COOKIE, $secret, $expiry->timestamp);
            }

            // This draft's random decryption key stays in the encrypted draft-only cookie.
            $cipher = new Encrypter(hex2bin($secret ?? $request->cookie(self::COOKIE)), 'AES-256-CBC');
            $sealed = $cipher->encryptString(json_encode($input, JSON_THROW_ON_ERROR));
            DB::table('private_drafts')->updateOrInsert(['digest' => $digest], [
                'ciphertext' => $sealed,
                'expires_at' => $expiry,
            ]);

            return ['expires_at' => $expiry->toIso8601String()];
        });
    }

    public function show(Request $request): array
    {
        $digest = self::digest($request);
        $draft = $digest ? DB::table('private_drafts')->where('digest', $digest)->where('expires_at', '>', now())->first() : null;
        if (! $draft) {
            if ($digest) {
                self::forget($request);
            }

            return ['input' => null, 'expires_at' => null];
        }

        $cipher = new Encrypter(hex2bin($request->cookie(self::COOKIE)), 'AES-256-CBC');
        $input = json_decode($cipher->decryptString($draft->ciphertext), true, flags: JSON_THROW_ON_ERROR);

        return ['input' => $input, 'expires_at' => Carbon::parse($draft->expires_at)->toIso8601String()];
    }

    public function discard(Request $request): array
    {
        self::forget($request);

        return ['ok' => true];
    }
}
