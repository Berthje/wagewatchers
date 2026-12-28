<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Compensation\Calculation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Independent SQL readback of current columns. Fingerprint private child rows
 * for change detection without copying them into the migration ledger.
 */
final readonly class TargetAudit
{
    public function __construct(private LegacyEnvironment $env) {}

    /** Always take the same write fence before touching an isolated shadow. */
    public function fence(): void
    {
        DB::statement('LOCK TABLE entry_series, observations, revisions, entry_profiles, additional_degrees, entry_private_details, entry_private_context,
            employee_pay, money_receipts, receipt_lines, business_pay, student_pay, award_pay, professional_pay,
            components, component_values, derived_amounts, entry_breakdowns, entry_warnings, metric_facts,
            legacy_runs, legacy_origins, legacy_children, legacy_issues, legacy_checkpoints, legacy_suppressions,
            publication_batches, submission_consents, entry_grants, recovery_keys, deletion_ledger
            IN SHARE ROW EXCLUSIVE MODE NOWAIT');
        DB::statement("SET LOCAL TIME ZONE 'UTC'");
        $this->clean();
    }

    /** Refuse any unrelated target, owner activity, erasure or surviving user revision. */
    public function clean(): void
    {
        $state = DB::selectOne(<<<'SQL'
            WITH owned AS (SELECT COUNT(*) AS n FROM legacy_origins WHERE disposition = 'imported')
            SELECT (SELECT COUNT(*) FROM entry_series) = owned.n
                AND (SELECT COUNT(*) FROM observations) = owned.n
                AND (SELECT COUNT(*) FROM revisions) = owned.n
                AND NOT EXISTS (SELECT 1 FROM observations WHERE source <> 'legacy')
                AND NOT EXISTS (SELECT 1 FROM revisions WHERE revision <> 1)
                AND NOT EXISTS (SELECT 1 FROM additional_degrees)
                AND NOT EXISTS (SELECT 1 FROM entry_private_details)
                AND NOT EXISTS (SELECT 1 FROM entry_private_context)
                AND NOT EXISTS (SELECT 1 FROM publication_batches)
                AND NOT EXISTS (SELECT 1 FROM submission_consents)
                AND NOT EXISTS (SELECT 1 FROM entry_grants)
                AND NOT EXISTS (SELECT 1 FROM recovery_keys)
                AND NOT EXISTS (SELECT 1 FROM deletion_ledger)
                AND NOT EXISTS (SELECT 1 FROM legacy_origins WHERE disposition = 'imported'
                    AND (series_id IS NULL OR observation_id IS NULL OR revision_id IS NULL))
                AS clean FROM owned
            SQL, [], false);

        LegacyFailure::unless($state->clean, 'shadow_has_other_or_modified_data');
    }

    public function read(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $bindings = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::select(<<<SQL
            SELECT o.id AS observation_id, o.series_id, r.id AS revision_id, r.revision, o.source,
                to_char(o.submitted_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS submitted_at,
                to_char(o.effective_month, 'YYYY-MM') AS effective_month, r.track, r.country, r.currency,
                p.role, p.age_years, p.experience_years, p.education, p.study, p.region, p.province, p.city, e.period, e.gross::text, e.weekly_hours::text, e.full_time_hours::text,
                m.basis AS net_basis, m.amount::text AS net_amount, m.net::text AS net_salary,
                coalesce(b.rate, f.rate, s.rate)::text AS rate, coalesce(b.rate_unit, f.rate_unit) AS rate_unit,
                a.award::text, coalesce(a.basis, s.basis) AS basis,
                (SELECT jsonb_object_agg(metric, amount::text) FROM metric_facts WHERE observation_id = o.id) AS facts,
                NOT EXISTS (SELECT 1 FROM metric_facts f WHERE f.observation_id = o.id
                    AND (f.role <> p.role OR f.family <> p.family OR f.hours_band IS DISTINCT FROM
                        CASE WHEN e.full_time_hours IS NULL THEN NULL
                            WHEN e.weekly_hours < e.full_time_hours THEN 'part_time' ELSE 'full_time' END)
                ) AS dimensions_match,
                (SELECT jsonb_object_agg(component, present) FROM components WHERE revision_id = r.id) AS benefits,
                jsonb_build_array(to_jsonb(t), to_jsonb(o), to_jsonb(r), to_jsonb(p), to_jsonb(e), to_jsonb(m),
                    to_jsonb(b), to_jsonb(s), to_jsonb(f), to_jsonb(a), to_jsonb(d), to_jsonb(k),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY component) FROM receipt_lines x WHERE revision_id = r.id),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY component) FROM components x WHERE revision_id = r.id),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY component, field) FROM component_values x WHERE revision_id = r.id),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY metric) FROM derived_amounts x WHERE revision_id = r.id),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY metric) FROM metric_facts x WHERE observation_id = o.id),
                    (SELECT jsonb_agg(to_jsonb(x) ORDER BY warning) FROM entry_warnings x WHERE revision_id = r.id)
                )::text AS sealed_values
            FROM observations o
            JOIN entry_series t ON t.id = o.series_id
            JOIN revisions r ON r.id = o.current_revision_id
            JOIN entry_profiles p ON p.revision_id = r.id
            JOIN entry_breakdowns k ON k.revision_id = r.id
            LEFT JOIN employee_pay e ON e.revision_id = r.id
            LEFT JOIN money_receipts m ON m.revision_id = r.id
            LEFT JOIN business_pay b ON b.revision_id = r.id
            LEFT JOIN student_pay s ON s.revision_id = r.id
            LEFT JOIN professional_pay f ON f.revision_id = r.id
            LEFT JOIN award_pay a ON a.revision_id = r.id
            LEFT JOIN entry_private_details d ON d.revision_id = r.id
            WHERE o.id IN ({$bindings})
            SQL, array_values($ids), false);

        LegacyFailure::unless(count($ids) === count($rows), 'missing_targets');

        return array_column($rows, null, 'observation_id');
    }

    public function fingerprint(object $row): string
    {
        return $this->env->digest('sealed_target', $row->sealed_values);
    }

    public function verify(LegacyPlan $plan): void
    {
        $this->clean();
        $parity = new Parity;
        $totals = ['legacy_origins' => 0, 'legacy_children' => 0, 'legacy_issues' => 0, 'legacy_checkpoints' => 0];

        foreach ($plan->batches() as $batch) {
            $origins = DB::table('legacy_origins')->where('run_id', $plan->id)
                ->where('batch', $batch->number)->get()->keyBy('source_key');
            LegacyFailure::unless(count($batch->parents) === $origins->count(), 'parent_count_mismatch');
            $totals['legacy_origins'] += $origins->count();
            $targets = $this->read($origins->pluck('observation_id')->filter()->all());

            foreach ($batch->parents as $candidate) {
                $origin = $origins->get($candidate->key);
                LegacyFailure::unless($origin !== null, 'missing_origin');
                $target = $candidate->preview === null ? null : ($targets[$origin->observation_id] ?? null);
                $expected = $this->origin($plan->id, $batch->number, $candidate, $target);
                LegacyFailure::unless(LegacyEnvironment::encode($expected) === LegacyEnvironment::encode((array) $origin), 'origin_changed');
                if ($candidate->preview !== null) {
                    $this->compare($candidate, $target, $parity);
                }
            }

            foreach ($batch->ledger($this->env, $plan->id) as $table => $expected) {
                $actual = DB::table($table)->where('run_id', $plan->id)->where('batch', $batch->number)->get()
                    ->map(static fn (object $row): array => Arr::except((array) $row, 'committed_at'))->all();

                $totals[$table] += count($actual);
                $sourceRows = array_map(LegacyEnvironment::encode(...), $expected);
                $targetRows = array_map(LegacyEnvironment::encode(...), $actual);
                sort($sourceRows, SORT_STRING);
                sort($targetRows, SORT_STRING);
                LegacyFailure::unless($sourceRows === $targetRows, 'ledger_drift');
            }
        }

        foreach ($totals as $table => $rows) {
            LegacyFailure::unless($rows === DB::table($table)->where('run_id', $plan->id)->count(), 'unexpected_ledger_rows');
        }
        LegacyFailure::unless($parity->report() === $plan->manifest['parity'], 'parity_mismatch');
    }

    public function origin(string $runId, int $batch, Candidate $candidate, ?object $target): array
    {
        LegacyFailure::unless(($candidate->disposition === 'imported') === ($target !== null), 'missing_target_link');

        return [
            'run_id' => $runId, 'batch' => $batch,
            'source_key' => $candidate->key,
            'source_digest' => $candidate->sourceDigest,
            'output_digest' => $candidate->digest($this->env),
            'target_digest' => $target === null ? null : $this->fingerprint($target),
            'disposition' => $candidate->disposition,
            'source_version' => $candidate->sourceVersion,
            'manual_state' => $candidate->manual, 'review_state' => $candidate->review, 'ownership' => $candidate->ownership,
            'month_evidence' => $candidate->monthEvidence, 'classification' => $candidate->classification,
            'series_id' => $target?->series_id, 'observation_id' => $target?->observation_id, 'revision_id' => $target?->revision_id,
        ];
    }

    public function compare(Candidate $candidate, object $target, Parity $parity): void
    {
        $input = $candidate->preview['input'];
        LegacyFailure::unless($target->track === $input['track'] && $target->country === $input['country']
            && $target->effective_month === $input['effective_month'] && $target->submitted_at === $candidate->submittedAt
            && $target->source === 'legacy' && $target->revision === 1 && $target->currency === 'EUR', 'origin_basis_mismatch');
        LegacyFailure::unless($target->role === $input['role'] && $target->dimensions_match
            && $target->age_years === ($input['age_years'] ?? null)
            && $target->experience_years === ($input['experience_years'] ?? null)
            && $target->weekly_hours === ($input['weekly_hours'] ?? null)
            && $target->full_time_hours === ($input['full_time_hours'] ?? null), 'payroll_context_mismatch');

        foreach (['education', 'study', 'region', 'province', 'city'] as $field) {
            LegacyFailure::unless($target->{$field} === ($input[$field] ?? null), 'profile_mismatch');
        }
        // A receipt can contain a reported deposit without a comparable net.
        // Check the two independently, including amounts with an unknown basis.
        $receipt = $candidate->preview['receipt'] ?? null;
        LegacyFailure::unless($target->net_basis === ($receipt['basis'] ?? null)
            && $target->net_amount === ($receipt['amount'] ?? null)
            && $target->net_salary === ($receipt['net'] ?? null), 'receipt_mismatch');
        $parity->add($candidate, Parity::canonicalPay((array) $target));
        $metrics = json_decode($target->facts ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $metrics = array_map(Calculation::money(...), $metrics);
        $answers = json_decode($target->benefits ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $expected = array_map(static fn (array $line): bool => $line['present'], $input['benefits'] ?? []);
        LegacyFailure::unless(LegacyEnvironment::encode($metrics) === LegacyEnvironment::encode($candidate->preview['metrics'])
            && LegacyEnvironment::encode($answers) === LegacyEnvironment::encode($expected), 'derived_output_mismatch');
    }

    /** Rollback is possible offline but must refuse any target change, including optional fields. */
    public function verifyUntouched(string $run): array
    {
        $ids = [];
        DB::table('legacy_origins')->where('run_id', $run)->where('disposition', 'imported')
            ->orderBy('source_key')->chunk(200, function ($records) use (&$ids): void {
                $targets = $this->read($records->pluck('observation_id')->all());
                foreach ($records as $origin) {
                    $target = $targets[$origin->observation_id];
                    LegacyFailure::unless($target->series_id === $origin->series_id && $target->revision_id === $origin->revision_id
                        && hash_equals($origin->target_digest, $this->fingerprint($target)), 'target_was_modified');
                    $ids[] = $origin->series_id;
                }
            });
        LegacyFailure::unless(count($ids) === DB::table('entry_series')->count(), 'unowned_series');

        return $ids;
    }
}
