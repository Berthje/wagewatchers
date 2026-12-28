<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use App\Domain\Entries\EntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class SessionController
{
    public function __construct(private OwnerAccess $access, private AbuseControl $abuse) {}

    public function start(Request $request): array
    {
        return ['csrf_token' => SubmissionWindow::start($request)];
    }

    public function restore(Request $request, EntryService $entries)
    {
        $this->abuse->limit('restore', 10, 90, 300);
        $key = Capabilities::verify(Capabilities::ENTRY, $request->input('key')) ?? PrivateRequest::deny();

        $history = DB::transaction(function () use ($key, $entries) {
            if (! OwnerAccess::lockSeries($key->series_id)
                || ! DB::table('recovery_keys')->where('locator', $key->locator)->whereNull('revoked_at')
                    ->where('series_id', $key->series_id)->lockForUpdate()->first()) {
                PrivateRequest::deny();
            }

            OwnerAccess::acknowledge($key->series_id);
            $grant = $this->access->issue($key->series_id, 'owner', now()->addMinutes(5));

            return $this->access->history($entries, $grant);
        });

        $request->session()->regenerate(true);
        if (! $request->isJson()) {
            return redirect('/manage', 303);
        }

        return ['entries' => $history, 'csrf_token' => SubmissionWindow::start($request)];
    }

    public function remember(Request $request, string $series): array
    {
        $this->abuse->limit('remember', 12, 180, 300);
        PrivateRequest::confirm($request);

        return DB::transaction(function () use ($series) {
            $this->access->requireGrant($series, 'fresh');
            OwnerAccess::acknowledge($series);

            return ['remembered_until' => $this->access->remember($series)->toIso8601String()];
        });
    }

    public function revoke(Request $request, string $series): array
    {
        return $this->disconnect($request, $series, false);
    }

    public function rotate(Request $request, string $series): array
    {
        return $this->disconnect($request, $series, true);
    }

    private function disconnect(Request $request, string $series, bool $replace): array
    {
        $this->abuse->limit('disconnect', 12, 180, 300);
        PrivateRequest::confirm($request);
        $result = DB::transaction(function () use ($series, $replace) {
            $current = $this->access->requireGrant($series, 'fresh');
            OwnerAccess::acknowledge($series);
            $this->access->revokeAll($series);
            $this->access->issue($series, 'owner', Carbon::parse($current->fresh_until));

            return $replace ? ['recovery_key' => OwnerAccess::issueKey($series)] : ['ok' => true];
        });
        $request->session()->regenerate(true);

        return $result + ['csrf_token' => $request->session()->token()];
    }

    public function lock(Request $request): array
    {
        DB::transaction(function () use ($request) {
            $this->access->disconnectBrowser();
            PairingController::forget($request);
            DraftController::forget($request);
            SubmissionWindow::clear($request);
        });
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true, 'csrf_token' => $request->session()->token()];
    }
}
