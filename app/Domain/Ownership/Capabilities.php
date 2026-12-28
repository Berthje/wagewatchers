<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use Illuminate\Support\Facades\DB;
use LogicException;
use SensitiveParameter;

/**
 * Purpose-separated HMACs. Only a public random locator is ever looked up in SQL.
 * The check digits detect transcription mistakes and never authorise a request.
 */
final class Capabilities
{
    public const ENTRY = 'WW1';

    public const FEEDBACK = 'FB1';

    public static function secret(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function key(?int $version): string
    {
        $current = (int) config('app.ownership_key_version', 1);
        $key = $version === null || $version === $current
            ? config('app.ownership_key')
            : config('app.ownership_previous_keys.'.$version);

        if (! $key && ($version === null || $version === $current) && app()->environment('local', 'testing')) {
            $key = config('app.key');
        }

        if (is_string($key) && str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true);
        }

        if (! is_string($key) || strlen($key) < 32) {
            throw new LogicException('An independent 32-byte ownership secret is required.');
        }

        return $key;
    }

    public static function digest(string $purpose, #[SensitiveParameter] string $value, ?int $version = null): string
    {
        return hash_hmac('sha256', $purpose."\0".$value, self::key($version));
    }

    /** Hash objects in a stable order without changing list order, decimal strings, or unknowns. */
    public static function fingerprint(string $purpose, #[SensitiveParameter] array $input): string
    {
        return self::digest($purpose, json_encode(self::ordered($input), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function ordered(array $input): array
    {
        if (! array_is_list($input)) {
            ksort($input);
        }

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = self::ordered($value);
            }
        }

        return $input;
    }

    /** @return array{string, array{locator:string, secret_digest:string, digest_version:int}} */
    public static function issue(string $purpose): array
    {
        $locator = bin2hex(random_bytes(12));
        $payload = $locator.self::secret();
        $check = substr(hash('sha256', $purpose.$payload), 0, 8);
        $code = $purpose.'-'.strtoupper(implode('-', str_split($payload.$check, 8)));

        return [$code, [
            'locator' => $locator,
            'secret_digest' => self::digest($purpose, $payload),
            'digest_version' => (int) config('app.ownership_key_version', 1),
        ]];
    }

    public static function verify(string $purpose, #[SensitiveParameter] mixed $code): ?object
    {
        if (! is_string($code) || strlen($code) > 160) {
            return null;
        }

        $code = strtolower(preg_replace('/[\s-]/', '', $code));
        $payload = substr($code, 3, 88);
        if (strlen($code) !== 99 || ! str_starts_with($code, strtolower($purpose))
            || ! ctype_xdigit($payload)
            || ! hash_equals(substr(hash('sha256', $purpose.$payload), 0, 8), substr($code, 91))) {
            return null;
        }

        $query = match ($purpose) {
            self::ENTRY => DB::table('recovery_keys')->whereNull('revoked_at'),
            self::FEEDBACK => DB::table('feedback_tickets')
                ->select('secret_digest', 'digest_version', 'status', 'reply_ciphertext')
                ->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>', now()->subDays(90))),
        };
        $row = $query->where('locator', substr($payload, 0, 24))->first();
        $version = $row->digest_version ?? null;
        if ($version && $version !== (int) config('app.ownership_key_version', 1)
            && ! config('app.ownership_previous_keys.'.$version)) {
            return null;
        }

        $candidate = self::digest($purpose, $payload, $version);

        return hash_equals($row->secret_digest ?? str_repeat('0', 64), $candidate) ? $row : null;
    }
}
