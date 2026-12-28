<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use App\Domain\Entries\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class EntryController
{
    public function __construct(
        private EntryService $entries,
        private OwnerAccess $access,
        private AbuseControl $abuse,
    ) {}

    public function preview(Request $request): array
    {
        $this->abuse->limit('preview', 120, 2400, 300);

        return $this->entries->preview($request->validate(['input' => ['required', 'array']])['input']);
    }

    public function index(Request $request): array
    {
        return [
            'entries' => DB::transaction(fn () => OutsideMetrics::attach($request, $this->access->all($this->entries))),
            'csrf_token' => SubmissionWindow::start($request),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        return $this->submit($request, null);
    }

    public function append(Request $request, string $series): JsonResponse
    {
        return $this->submit($request, $series);
    }

    private function submit(Request $request, ?string $series): JsonResponse
    {
        $this->abuse->honeypot();
        $this->abuse->limit('submit-attempt', 30, 500);
        $request->validate([
            'idempotency_key' => ['required', 'string', 'uuid:4'],
            'adult' => ['required', 'boolean:strict', 'accepted'],
            'consent' => ['required', 'boolean:strict', 'accepted'],
            'input' => ['required', 'array'],
        ]);
        $scope = SubmissionWindow::scope($request) ?? PrivateRequest::deny(419, 'session_expired');
        // A public, random UUID must still collide after rotation of the private HMAC key.
        $digest = hash('sha256', 'idempotency-'.strtolower($request->input('idempotency_key')));
        $receipt = [
            'digest' => $digest,
            'scope_digest' => Capabilities::digest('scope-'.$digest, $scope),
            'payload_digest' => Capabilities::fingerprint('submission-'.$digest, [$series, $request->input('input')]),
        ];

        $result = DB::transaction(function () use ($request, $series, $receipt) {
            $grant = $series === null ? null : $this->access->requireGrant($series, 'owner');
            // A unique insert arbitrates concurrent requests even if the session changed after proof.
            if (! DB::table('submission_receipts')->insertOrIgnore($receipt + ['created_at' => now()])) {
                return $this->replay($receipt, $grant);
            }

            $preview = $this->review($request);
            $this->abuse->submission($preview['input']);
            $entry = $this->entries->save($request->input('input'), 'website', $series);
            $id = $entry['series_id'];

            DB::table('submission_receipts')->where('digest', $receipt['digest'])->update([
                'series_id' => $id,
                'observation_id' => $entry['observation_id'],
            ]);
            DB::table('submission_consents')->insert([
                'observation_id' => $entry['observation_id'],
                'notice_version' => 'manual-adult-v1',
                'confirmed_at' => now(),
            ]);
            $this->recordWarnings($entry);
            DraftController::forget($request);

            if ($grant) {
                OwnerAccess::acknowledge($id);

                return ['entry' => $this->access->entry($entry, $grant)];
            }

            $grant = $this->access->issue($id, 'owner', now()->addMinutes(5));

            return ['entry' => $this->access->entry($entry, $grant), 'recovery_key' => OwnerAccess::issueKey($id)];
        });

        if (isset($result['recovery_key'])) {
            $request->session()->regenerate(true);
        }

        return response()->json($result + ['csrf_token' => SubmissionWindow::start($request)], isset($result['replayed']) ? 200 : 201);
    }

    /** Do not use a public idempotency reference or a stale receipt as a recovery capability. */
    private function replay(array $receipt, ?object $grant): array
    {
        $query = DB::table('submission_receipts')->where('digest', $receipt['digest']);
        $existing = $query->first();
        if (! $existing?->series_id || ! $existing->observation_id || ! $existing->scope_digest || ! $existing->payload_digest
            || ! hash_equals($receipt['scope_digest'], $existing->scope_digest)
            || ! hash_equals($receipt['payload_digest'], $existing->payload_digest)
            || Carbon::parse($existing->created_at)->addMinutes(10)->isPast()
            || ! OwnerAccess::lockSeries($existing->series_id)) {
            PrivateRequest::deny(409, 'submission_conflict');
        }

        $existing = $query->lockForUpdate()->first();
        if (! $existing?->series_id || ! $existing->observation_id) {
            PrivateRequest::deny(409, 'submission_conflict');
        }

        $id = $existing->series_id;
        $key = null;
        if (! $grant && ! $existing->acknowledged_at && Carbon::parse($existing->created_at)->addMinutes(5)->isFuture()) {
            $this->access->revokeAll($id);
            $key = OwnerAccess::issueKey($id);
            $grant = $this->access->issue($id, 'owner', Carbon::parse($existing->created_at)->addMinutes(5));
        }
        $grant ??= $this->access->requireGrant($id, 'owner');
        $entry = collect($this->entries->history($id))->firstWhere('observation_id', $existing->observation_id);
        if (! $entry) {
            PrivateRequest::deny(409, 'submission_conflict');
        }

        return ['entry' => $this->access->entry($entry, $grant), 'recovery_key' => $key, 'replayed' => true];
    }

    public function acknowledge(string $series): array
    {
        return DB::transaction(function () use ($series) {
            $this->access->requireGrant($series, 'owner');
            OwnerAccess::acknowledge($series);

            return ['ok' => true];
        });
    }

    public function correct(Request $request, string $series, string $observation): array
    {
        $this->abuse->limit('edit', 30, 600);

        return DB::transaction(function () use ($request, $series, $observation) {
            $grant = $this->access->requireGrant($series);
            $revision = $this->checkRevision($request, $series, $observation);
            $this->review($request, $revision);
            $entry = $this->entries->save($request->input('input'), 'website', $series, $observation, $revision->revision);
            $this->recordWarnings($entry);
            OwnerAccess::acknowledge($series);
            DraftController::forget($request);

            return ['entry' => $this->access->entry($entry, $grant)];
        });
    }

    private function checkRevision(Request $request, string $series, string $observation): object
    {
        if (! Str::isUuid($observation)) {
            PrivateRequest::deny();
        }

        $revision = DB::table('observations as o')->join('revisions as r', 'r.id', '=', 'o.current_revision_id')
            ->where('o.series_id', $series)->where('o.id', $observation)
            ->first(['r.id', 'r.revision', 'o.id as observation_id']) ?? PrivateRequest::deny();

        if ($request->input('expected_revision') !== $revision->revision) {
            PrivateRequest::deny(409, 'stale_revision');
        }

        return $revision;
    }

    private function review(Request $request, ?object $revision = null): array
    {
        $request->validate([
            'input' => ['required', 'array'],
            'confirmed_warnings' => ['sometimes', 'array', 'list', 'max:32'],
            'confirmed_warnings.*' => ['string', 'max:100'],
        ]);
        $preview = $this->entries->preview($request->input('input'));
        $missing = array_diff($preview['warnings'], $request->input('confirmed_warnings', []));
        if ($missing && $revision) {
            $remembered = DB::table('warning_confirmations')->where('revision_id', $revision->id)
                ->where('input_digest', Capabilities::fingerprint('warning-'.$revision->observation_id, $preview['input']))->value('codes');
            if ($remembered) {
                $missing = array_diff($missing, json_decode($remembered, true));
            }
        }

        if ($missing) {
            abort(response()->json([
                'message' => 'Review the highlighted values.',
                'errors' => ['confirmed_warnings' => array_values($missing)],
                'warnings' => $preview['warnings'],
            ], 422));
        }

        return $preview;
    }

    private function recordWarnings(array $entry): void
    {
        if ($entry['warnings']) {
            DB::table('warning_confirmations')->insert([
                'revision_id' => $entry['revision_id'],
                'input_digest' => Capabilities::fingerprint('warning-'.$entry['observation_id'], $entry['input']),
                'codes' => json_encode($entry['warnings'], JSON_THROW_ON_ERROR),
                'confirmed_at' => now(),
            ]);
        }
    }

    public function deletePeriod(Request $request, string $series, string $observation): array
    {
        PrivateRequest::confirm($request);

        return DB::transaction(function () use ($request, $series, $observation) {
            $this->access->requireGrant($series, 'fresh');
            $this->checkRevision($request, $series, $observation);
            $this->eraseReceipt($series, $observation);
            $this->entries->deleteObservation($series, $observation);
            OwnerAccess::acknowledge($series);

            return ['ok' => true];
        });
    }

    public function deleteSeries(Request $request, string $series): array
    {
        PrivateRequest::confirm($request);
        DB::transaction(function () use ($series) {
            $this->access->requireGrant($series, 'fresh');
            $this->eraseReceipt($series, null);
            $this->entries->deleteSeries($series);
            $this->access->revokeAll($series);
        });

        return ['ok' => true];
    }

    private function eraseReceipt(string $series, ?string $observation): void
    {
        DB::table('submission_receipts')->where('series_id', $series)
            ->when($observation, fn ($query) => $query->where('observation_id', $observation))
            ->update(['scope_digest' => null, 'payload_digest' => null, 'series_id' => null, 'observation_id' => null]);

        DB::table('deletion_ledger')->insert([
            'series_id' => $series,
            'observation_id' => $observation,
            'erased_at' => now(),
        ]);
    }
}
