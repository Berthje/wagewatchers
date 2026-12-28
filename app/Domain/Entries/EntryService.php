<?php

declare(strict_types=1);

namespace App\Domain\Entries;

use App\Domain\Entries\Compensation\Compensation;
use App\Domain\Entries\Compensation\UnreconciledDeposit;
use App\Domain\Entries\Models\EntrySeries;
use App\Domain\Entries\Models\Observation;
use App\Domain\Entries\Storage\EntryHistory;
use App\Domain\Entries\Storage\EntryWriter;
use App\Domain\Entries\Validation\EntryErrors;
use App\Domain\Entries\Validation\EntryValidator;
use App\Domain\Entries\Validation\LegacyPayrollGaps;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Private entry primitives. The delivery layer authenticates the owner, checks
 * explicit consent and confirms warnings before calling any write method.
 */
final readonly class EntryService
{
    public function __construct(
        private EntryValidator $validator = new EntryValidator,
        private EntryWriter $writer = new EntryWriter,
        private EntryHistory $reader = new EntryHistory,
    ) {}

    public function preview(#[SensitiveParameter] array $input): array
    {
        $normalized = $this->validator->normalize($input, now('Europe/Brussels')->format('Y-m'));

        try {
            return Compensation::calculate($normalized);
        } catch (UnreconciledDeposit) {
            EntryErrors::fail('net_amount', 'deposit');
        }
    }

    public function save(
        #[SensitiveParameter] array $input,
        string $source = 'website',
        ?string $seriesId = null,
        ?string $observationId = null,
        ?int $expectedRevision = null,
    ): array {
        if (! in_array($source, ['website', 'legacy', 'demo'], true)) {
            EntryErrors::fail('source', 'choice');
        }
        $seriesId = $seriesId === '' ? null : $seriesId;
        $observationId = $observationId === '' ? null : $observationId;
        if ($seriesId === null && $observationId !== null) {
            EntryErrors::fail('series_id', 'required');
        }
        if (($observationId === null) !== ($expectedRevision === null)) {
            EntryErrors::fail('expected_revision', 'stale');
        }

        return $this->store($this->preview($input), $source, $seriesId, $observationId, $expectedRevision);
    }

    /** Only for a locked legacy batch that also writes the linked origin and issue rows. */
    public function saveReviewedPayroll(#[SensitiveParameter] array $input, LegacyPayrollGaps $gaps): array
    {
        if (! app()->runningInConsole() || DB::transactionLevel() === 0
            || config('legacy.enabled') !== true || config('legacy.allow_shadow_writes') !== true) {
            EntryErrors::fail('source', 'unknown');
        }
        $normalized = $this->validator->normalizeReviewedPayroll($input, now('Europe/Brussels')->format('Y-m'), $gaps);

        return $this->store(Compensation::calculate($normalized), 'legacy', null, null, null);
    }

    private function store(
        #[SensitiveParameter] array $result,
        string $source,
        ?string $seriesId,
        ?string $observationId,
        ?int $expectedRevision,
    ): array {
        $month = $result['input']['effective_month'].'-01';

        return DB::transaction(function () use ($result, $month, $source, $seriesId, $observationId, $expectedRevision): array {
            $series = $seriesId === null ? EntrySeries::query()->create([]) : $this->lockedSeries($seriesId);
            $revisionId = (string) Str::uuid();

            if ($observationId !== null) {
                $observation = $this->lockedObservation($series, $observationId);
                $current = $observation->currentRevision()->firstOrFail();
                if ($current->revision !== $expectedRevision) {
                    EntryErrors::fail('expected_revision', 'stale');
                }
                $number = $current->revision + 1;
                $this->correct($series, $observation, $month, $revisionId);
            } else {
                $number = 1;
                $observation = $this->append($series, $month, $source, $revisionId);
            }

            $this->writer->write($observation, $number, $result);
            if ($observationId !== null) {
                ReleaseService::invalidate($observation->submitted_at);
            }

            return $result + [
                'series_id' => $series->id,
                'observation_id' => $observation->id,
                'revision_id' => $revisionId,
                'revision' => $number,
            ];
        }, 3);
    }

    public function history(string $seriesId): array
    {
        $id = $this->uuid($seriesId, 'series_id');

        return DB::transaction(function () use ($id): array {
            $series = EntrySeries::query()->sharedLock()->find($id);

            return $series === null ? [] : $this->reader->read($series->id);
        });
    }

    public function deleteSeries(string $seriesId): void
    {
        DB::transaction(function () use ($seriesId): void {
            $series = $this->lockedSeries($seriesId);
            $firstSubmitted = $series->observations()->min('submitted_at');
            $series->delete();
            ReleaseService::invalidate($firstSubmitted);
        }, 3);
    }

    public function deleteObservation(string $seriesId, string $observationId): void
    {
        DB::transaction(function () use ($seriesId, $observationId): void {
            $series = $this->lockedSeries($seriesId);
            $observation = $this->lockedObservation($series, $observationId);
            $previous = $this->previous($series, $observation);

            if ($previous === null && $observation->ends_before === null) {
                EntryErrors::fail('observation_id', 'last_period');
            }

            $previous?->update(['ends_before' => $observation->ends_before]);
            $observation->delete();
            ReleaseService::invalidate($observation->submitted_at);
        }, 3);
    }

    /** A correction's retention period starts when a newer revision replaces it. */
    public function pruneCorrections(): int
    {
        return DB::delete(<<<'SQL'
            DELETE FROM revisions AS prior
            USING observations AS period, revisions AS successor
            WHERE prior.observation_id = period.id
              AND prior.id <> period.current_revision_id
              AND successor.observation_id = period.id
              AND successor.revision = prior.revision + 1
              AND successor.created_at <= ?
            SQL, [now('UTC')->subDays(30)]);
    }

    private function append(EntrySeries $series, string $month, string $source, string $revisionId): Observation
    {
        if (! $series->wasRecentlyCreated) {
            $last = $series->observations()->orderByDesc('effective_month')->lockForUpdate()->first();
            if ($last && $month <= $last->effective_month) {
                EntryErrors::fail('effective_month', 'period_order');
            }
            $last?->update(['ends_before' => $month]);
        }

        return $series->observations()->create([
            'current_revision_id' => $revisionId,
            'effective_month' => $month,
            'submitted_at' => now(),
            'source' => $source,
            'is_initial' => $series->wasRecentlyCreated,
        ]);
    }

    private function correct(EntrySeries $series, Observation $observation, string $month, string $revisionId): void
    {
        if ($month !== $observation->effective_month) {
            $previous = $this->previous($series, $observation);
            if (($previous && $month <= $previous->effective_month)
                || ($observation->ends_before !== null && $month >= $observation->ends_before)) {
                EntryErrors::fail('effective_month', 'period_order');
            }
            $previous?->update(['ends_before' => $month]);
        }

        // The current-revision FK on metric_facts forbids stale rows even
        // inside this transaction. Historical amounts remain in derived_amounts.
        DB::table('metric_facts')->where('observation_id', $observation->id)->delete();
        $observation->update(['current_revision_id' => $revisionId, 'effective_month' => $month]);
    }

    private function previous(EntrySeries $series, Observation $observation): ?Observation
    {
        return $series->observations()->where('effective_month', '<', $observation->effective_month)
            ->orderByDesc('effective_month')->lockForUpdate()->first();
    }

    private function lockedSeries(string $seriesId): EntrySeries
    {
        return EntrySeries::query()->lockForUpdate()->find($this->uuid($seriesId, 'series_id'))
            ?? EntryErrors::fail('series_id', 'missing');
    }

    private function lockedObservation(EntrySeries $series, string $observationId): Observation
    {
        return $series->observations()->lockForUpdate()->find($this->uuid($observationId, 'observation_id'))
            ?? EntryErrors::fail('observation_id', 'missing');
    }

    private function uuid(string $id, string $field): string
    {
        if (! Str::isUuid($id)) {
            EntryErrors::fail($field, 'missing');
        }

        return strtolower($id);
    }
}
