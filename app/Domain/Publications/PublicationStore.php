<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Private batch persistence and the atomic publication barrier. */
final class PublicationStore
{
    public function state(): object
    {
        return DB::table('publication_state')->useWritePdo()->where('id', 1)->first()
            ?? throw new RuntimeException('The publication barrier is unavailable.');
    }

    public function revoke(?string $firstSubmitted = null): void
    {
        DB::transaction(function () use ($firstSubmitted) {
            $state = DB::table('publication_state')->where('id', 1)->lockForUpdate()->first()
                ?? throw new RuntimeException('The publication barrier is unavailable.');
            $changes = [];
            if ($state->active_id !== null) {
                $cutoff = DB::table('publication_batches')->useWritePdo()->where('id', $state->active_id)->value('as_of')
                    ?? throw new RuntimeException('The active publication cutoff is unavailable.');
                // Both fact queries exclude late arrivals. An edit or deletion
                // of a later submission cannot remove an unrelated live page.
                if ($firstSubmitted === null || CarbonImmutable::parse($firstSubmitted)->lte(CarbonImmutable::parse($cutoff))) {
                    $changes = ['active_id' => null, 'refresh_cutoff' => $cutoff];
                }
            }
            // Still invalidate concurrent builds, even if they include newer records.
            DB::table('publication_state')->where('id', 1)->increment('epoch', 1, $changes);
            if ($changes) {
                DB::table('publication_snapshots')->where('id', $state->active_id)->delete();
            }
        });
    }

    public function protectedRanges(): ProtectedMedian
    {
        return new ProtectedMedian(DB::table('publication_bands')->useWritePdo()->get()->keyBy('selection')->all());
    }

    public function history(): DisclosurePartition
    {
        $sizes = DB::table('publication_classes')->useWritePdo()->pluck('size', 'id')->all();
        $groups = $versions = [];
        foreach (DB::table('publication_members')->useWritePdo()->cursor() as $row) {
            $groups[$row->series_id] = (int) $row->group_id;
            $versions[$row->series_id] = json_decode($row->versions, true, flags: JSON_THROW_ON_ERROR);
        }

        return new DisclosurePartition($sizes, $groups, $versions);
    }

    /**
     * The stage is private until the final compare-and-swap. No long-running
     * fit holds a lock on the erasure barrier. An intervening revocation or
     * completed publisher rolls back the entire obsolete batch.
     */
    public function install(
        object $initial,
        string $id,
        string $source,
        CarbonImmutable $asOf,
        ?SnapshotPages $projection,
        array $editions,
        ScoredBatch $scores,
        DisclosurePartition $ledger,
        ProtectedMedian $bands,
    ): void {
        DB::transaction(function () use ($initial, $id, $source, $asOf, $projection, $editions, $scores, $ledger, $bands) {
            $acquired = DB::selectOne('SELECT pg_try_advisory_xact_lock(20261228, 300) AS acquired', [], false);
            if (! $acquired->acquired || $this->state()->epoch !== $initial->epoch) {
                throw new RuntimeException('The publication changed during the build. Start a new batch.');
            }
            DB::table('publication_batches')->insert([
                'id' => $id,
                'source' => $source,
                'policy' => ReleasePolicy::VERSION,
                'as_of' => $asOf->format('Y-m-d H:i:s.uP'),
            ]);
            if ($projection !== null) {
                DB::table('publication_snapshots')->insert(['id' => $id, 'projection' => $projection->manifest()]);
                $this->insert('publication_pages', $projection->rows($id), 20);
            }
            foreach ($editions as $edition) {
                DB::table('publication_editions')->insertOrIgnore($edition + ['first_batch' => $id]);
            }

            foreach (array_chunk($bands->updates(), 250) as $chunk) {
                DB::table('publication_bands')->upsert($chunk, ['selection'], ['lower_amount', 'upper_amount', 'buckets']);
            }
            DB::table('publication_scores')->delete();
            $this->insert('publication_scores', $scores->auditRows());
            DB::table('publication_members')->delete();
            DB::table('publication_classes')->delete();
            $groups = [];
            foreach ($ledger->classes() as $group => $size) {
                $groups[] = ['id' => $group, 'size' => $size];
            }
            $this->insert('publication_classes', $groups);
            $this->insert('publication_members', $ledger->memberships());

            $changed = DB::table('publication_state')->where('id', 1)->where('epoch', $initial->epoch)
                ->increment('epoch', 1, ['active_id' => $projection === null ? null : $id, 'last_id' => $id, 'refresh_cutoff' => null]);
            if ($changed !== 1) {
                throw new RuntimeException('The publication changed during the build. Start a new batch.');
            }
            if ($initial->active_id !== null) {
                DB::table('publication_snapshots')->where('id', $initial->active_id)->delete();
            }
        });
    }

    private function insert(string $table, iterable $rows, int $limit = 500): void
    {
        $chunk = [];
        foreach ($rows as $row) {
            $chunk[] = $row;
            if (count($chunk) === $limit) {
                DB::table($table)->insert($chunk);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            DB::table($table)->insert($chunk);
        }
    }
}
