<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\EntryService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** A single replaceable shadow generation. Never update or adopt an unrelated salary series. */
final readonly class ShadowWriter
{
    private TargetAudit $audit;

    public function __construct(private LegacyEnvironment $env, private EntryService $entries = new EntryService)
    {
        $this->audit = new TargetAudit($env);
    }

    public function apply(LegacyPlan $plan, string $file, SourceReader $reader): int
    {
        return $this->exclusive(function () use ($plan, $file, $reader): int {
            $run = $this->begin($plan, $file);
            if ($run->status === 'complete') {
                $this->reconcile($plan);

                return 0;
            }

            $inserted = 0;
            foreach ($plan->batches() as $batch) {
                if (DB::table('legacy_checkpoints')->where('run_id', $plan->id)->where('batch', $batch->number)->exists()) {
                    continue;
                }
                $inserted += DB::transaction(function () use ($plan, $batch): int {
                    $this->audit->fence();
                    $count = $this->persist($plan, $batch);
                    // Force all aggregate, receipt and FK invariants before acknowledging a batch.
                    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
                    DB::statement('SET CONSTRAINTS ALL DEFERRED');

                    return $count;
                });
            }

            LegacyFailure::unless(hash_equals($plan->manifest['source_digest'], $reader->read($this->env)->digest), 'source_changed_during_apply');
            DB::transaction(function () use ($plan): void {
                $this->audit->fence();
                $this->audit->verify($plan);
                DB::table('legacy_runs')->where('id', $plan->id)->where('status', 'loading')
                    ->update(['status' => 'complete', 'completed_at' => now()]);
            });

            return $inserted;
        });
    }

    private function begin(LegacyPlan $plan, string $file): object
    {
        return DB::transaction(function () use ($plan, $file): object {
            $this->audit->fence();
            $existing = DB::table('legacy_runs')->where('status', '<>', 'rolled_back')->first();
            if ($existing !== null) {
                LegacyFailure::unless($existing->id === $plan->id, 'different_shadow_generation');
                $this->audit->verifyUntouched($plan->id);

                return $existing;
            }

            LegacyFailure::unless(! DB::table('legacy_runs')->where('id', $plan->id)->exists(), 'run_previously_rolled_back');
            $run = [
                'id' => $plan->id, 'manifest_file' => $file, 'status' => 'loading',
                'source_namespace' => $this->env->namespace,
                'identity_digest' => $this->env->identity(),
            ] + Arr::only($plan->manifest, ['source_digest', 'target_digest', 'business_digest', 'policy_digest', 'as_of']);
            DB::table('legacy_runs')->insert($run);

            return (object) $run;
        });
    }

    private function persist(LegacyPlan $plan, LegacyBatch $batch): int
    {
        $links = [];
        foreach ($batch->parents as $candidate) {
            if ($candidate->disposition === 'suppressed') {
                DB::table('legacy_suppressions')->insertOrIgnore(['source_key' => $candidate->key, 'reason' => 'policy']);
            }
            if ($candidate->disposition !== 'imported') {
                continue;
            }

            $entry = $candidate->payrollGaps === null
                ? $this->entries->save($candidate->preview['input'], 'legacy')
                : $this->entries->saveReviewedPayroll($candidate->preview['input'], $candidate->payrollGaps);
            LegacyFailure::unless(Arr::only($entry, array_keys($candidate->preview)) === $candidate->preview, 'preview_changed');
            DB::table('observations')->where('id', $entry['observation_id'])->where('source', 'legacy')
                ->update(['submitted_at' => $candidate->submittedAt]);
            $links[$candidate->key] = $entry['observation_id'];
        }

        $targets = $this->audit->read($links);
        $origins = [];
        $parity = new Parity;
        foreach ($batch->parents as $candidate) {
            $target = isset($links[$candidate->key]) ? $targets[$links[$candidate->key]] : null;
            if ($target !== null) {
                $this->audit->compare($candidate, $target, $parity);
            }
            $origins[] = $this->audit->origin($plan->id, $batch->number, $candidate, $target);
        }

        DB::table('legacy_origins')->insert($origins);
        foreach ($batch->ledger($this->env, $plan->id) as $table => $records) {
            foreach (array_chunk($records, 200) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        return count($origins);
    }

    public function reconcile(LegacyPlan $plan): void
    {
        DB::transaction(function () use ($plan): void {
            DB::statement("SET LOCAL TIME ZONE 'UTC'");
            $run = $this->run($plan->id);
            LegacyFailure::unless($run->status === 'complete' && hash_equals($run->source_digest, $plan->manifest['source_digest'])
                && hash_equals($run->policy_digest, $plan->manifest['policy_digest'])
                && hash_equals($run->business_digest, $plan->manifest['business_digest']), 'incomplete_or_changed_run');
            $this->audit->verify($plan);
        });
    }

    public function run(string $id): object
    {
        LegacyFailure::unless((bool) preg_match('/\A[a-f0-9]{64}\z/', $id), 'invalid_run');
        $run = DB::table('legacy_runs')->where('id', $id)->where('source_namespace', $this->env->namespace)->first();
        LegacyFailure::unless($run !== null && $run->status !== 'rolled_back'
            && hash_equals($run->target_digest, LegacyPlan::target($this->env)), 'unavailable_run');

        return $run;
    }

    public function rollback(string $id, ManifestFiles $files): int
    {
        return $this->exclusive(fn (): int => DB::transaction(function () use ($id, $files): int {
            $this->audit->fence();
            $run = $this->run($id);
            $manifest = $files->read($run->manifest_file);
            LegacyFailure::unless(hash_equals($id, $manifest['run']), 'invalid_manifest');
            $owned = $this->audit->verifyUntouched($id);

            // Remove the shadow links first. Real erasure tombstones and the
            // original policy suppressions survive an administrative rollback.
            foreach (['legacy_issues', 'legacy_children', 'legacy_origins'] as $table) {
                DB::table($table)->where('run_id', $id)->delete();
            }
            foreach (array_chunk($owned, 200) as $ids) {
                $removed = DB::table('entry_series')->whereIn('id', $ids)->delete();
                LegacyFailure::unless($removed === count($ids), 'rollback_count_mismatch');
            }
            $this->audit->clean();
            DB::table('legacy_runs')->where('id', $id)->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);

            return count($owned);
        }));
    }

    /** The session lock covers the gaps between independently committed batches. */
    private function exclusive(callable $work): int
    {
        LegacyFailure::unless($this->env->writable && config('legacy.allow_shadow_writes') === true, 'shadow_writes_disabled');
        $lock = DB::selectOne('SELECT pg_try_advisory_lock(20261228, 400) AS acquired', [], false);
        LegacyFailure::unless($lock->acquired, 'competing_run');

        try {
            return $work();
        } finally {
            DB::selectOne('SELECT pg_advisory_unlock(20261228, 400)', [], false);
        }
    }
}
