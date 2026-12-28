<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use App\Domain\Entries\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class PairingController
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const WORDS = [
        'amber', 'atlas', 'basil', 'berry', 'cedar', 'cherry', 'cloud', 'coral',
        'delta', 'dune', 'elm', 'fern', 'frost', 'globe', 'gold', 'hazel',
        'iris', 'jade', 'lemon', 'lily', 'luna', 'maple', 'mint', 'olive',
        'opal', 'pearl', 'pine', 'plum', 'river', 'ruby', 'tulip', 'willow',
    ];

    public function __construct(private OwnerAccess $access, private AbuseControl $abuse) {}

    /** A stable, display-only phrase for comparison on both screens. */
    private static function phrase(string $digest): string
    {
        $bits = Capabilities::digest('pairing-phrase', $digest);

        return sprintf('%s %s %04d', self::WORDS[hexdec(substr($bits, 0, 2)) % 32],
            self::WORDS[hexdec(substr($bits, 2, 2)) % 32], hexdec(substr($bits, 4, 8)) % 10000);
    }

    private static function poll(Request $request): ?string
    {
        $secret = $request->session()->get('pairing_secret');

        return $secret ? Capabilities::digest('pairing-poll', $secret) : null;
    }

    public static function forget(Request $request): void
    {
        if ($poll = self::poll($request)) {
            DB::table('device_pairings')->where('poll_digest', $poll)->delete();
            $request->session()->forget('pairing_secret');
        }
    }

    public function start(Request $request): JsonResponse
    {
        $this->abuse->limit('pair-start', 6, 100, 300);
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= self::ALPHABET[random_int(0, 31)];
        }

        $digest = Capabilities::digest('pairing-code', $code);
        $phrase = self::phrase($digest);
        $expires = now()->addMinutes(2);
        DB::transaction(function () use ($request, $digest, $phrase, $expires) {
            self::forget($request);
            $request->session()->put('pairing_secret', Capabilities::secret());
            DB::table('device_pairings')->insert([
                'code_digest' => $digest,
                'poll_digest' => self::poll($request),
                'phrase_digest' => Capabilities::digest('confirmation', $phrase),
                'expires_at' => $expires,
            ]);
        });

        return response()->json([
            'code' => implode('-', str_split($code, 5)),
            'phrase' => $phrase,
            'status' => 'waiting',
            'expires_at' => $expires->toIso8601String(),
        ], 201);
    }

    public function match(Request $request): array
    {
        return $this->authorise($request, false);
    }

    public function approve(Request $request): array
    {
        PrivateRequest::confirm($request);

        return $this->authorise($request, true);
    }

    private static function mistake(object $invitation): null
    {
        // Return normally so the transaction commits the failed attempt.
        DB::table('device_pairings')->where('code_digest', $invitation->code_digest)->increment('attempts');

        return null;
    }

    private static function matches(Request $request, object $invitation): bool
    {
        $phrase = $request->input('phrase');

        return is_string($phrase) && hash_equals($invitation->phrase_digest, Capabilities::digest('confirmation', $phrase));
    }

    private function authorise(Request $request, bool $approve): array
    {
        $this->abuse->limit('pair-approve', 20, 200, 300);
        $series = $request->input('series_id');
        $code = $request->input('code');
        if (! is_string($code) || ! is_string($series)) {
            PrivateRequest::deny();
        }

        $code = strtoupper(preg_replace('/[\s-]/', '', $code));
        $digest = Capabilities::digest('pairing-code', $code);

        return DB::transaction(function () use ($request, $series, $digest, $approve) {
            $grant = $this->access->requireGrant($series, 'owner');
            $query = DB::table('device_pairings')->where('code_digest', $digest);
            $invitation = $query->where('expires_at', '>', now())->where('attempts', '<', 5)
                ->whereNull('approved_at')->lockForUpdate()->first();
            if (! $invitation || $invitation->poll_digest === self::poll($request)) {
                return null;
            }

            if (($invitation->series_id && $invitation->series_id !== $series)
                || ($invitation->approver_digest && $invitation->approver_digest !== $grant->digest)) {
                return self::mistake($invitation);
            }

            $mode = OwnerAccess::fresh($grant) ? 'owner' : 'temporary';
            if (! $approve) {
                $query->update(['series_id' => $series, 'approver_digest' => $grant->digest]);

                return [
                    'phrase' => self::phrase($digest),
                    'mode' => $mode,
                    'expires_at' => Carbon::parse($invitation->expires_at)->toIso8601String(),
                ];
            }

            if (! $invitation->approver_digest || ! self::matches($request, $invitation)) {
                return self::mistake($invitation);
            }

            OwnerAccess::acknowledge($series);
            $query->update(['approved_at' => now(), 'mode' => $mode]);

            return ['status' => 'approved', 'mode' => $mode];
        }) ?? PrivateRequest::deny();
    }

    private function waiting(Request $request)
    {
        $poll = self::poll($request) ?? PrivateRequest::deny();

        return DB::table('device_pairings')->where('poll_digest', $poll)
            ->where('expires_at', '>', now())->where('attempts', '<', 5);
    }

    public function status(Request $request): array
    {
        $this->abuse->limit('pair-wait', 90, 2000, 120);
        $invitation = $this->waiting($request)->first() ?? PrivateRequest::deny();

        return $invitation->approved_at ? ['status' => 'approved', 'mode' => $invitation->mode] : ['status' => 'waiting'];
    }

    public function redeem(Request $request, EntryService $entries): array
    {
        $this->abuse->limit('pair-redeem', 10, 100, 120);
        PrivateRequest::confirm($request);
        $series = $this->waiting($request)->whereNotNull('approved_at')->value('series_id') ?? PrivateRequest::deny();

        $result = DB::transaction(function () use ($request, $entries, $series) {
            if (! OwnerAccess::lockSeries($series)) {
                return null;
            }

            $query = $this->waiting($request)->where('series_id', $series)->whereNotNull('approved_at');
            $invitation = $query->lockForUpdate()->first();
            if (! $invitation) {
                return null;
            }
            if (! self::matches($request, $invitation)) {
                return self::mistake($invitation);
            }

            $approver = DB::table('entry_grants')->where('series_id', $series)
                ->where('digest', $invitation->approver_digest)->where('mode', 'owner')
                ->where('expires_at', '>', now())->where('last_used_at', '>', now()->subMinutes(30))->first();
            if (! $approver || $query->delete() !== 1) {
                return null;
            }

            // No fresh proof crosses devices. A transfer cannot extend a proof window.
            $mode = $invitation->mode === 'owner' && OwnerAccess::fresh($approver) ? 'owner' : 'temporary';
            $grant = $this->access->issue($series, $mode);

            return $this->access->history($entries, $grant);
        }) ?? PrivateRequest::deny();

        $request->session()->forget('pairing_secret');
        $request->session()->regenerate(true);

        return ['entries' => $result, 'csrf_token' => SubmissionWindow::start($request)];
    }

    public function cancel(Request $request): array
    {
        self::forget($request);

        return ['ok' => true];
    }
}
