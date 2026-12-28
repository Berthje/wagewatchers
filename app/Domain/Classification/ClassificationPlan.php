<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyFailure;
use App\Domain\Legacy\SourceReader;
use Illuminate\Support\Facades\DB;

/**
 * Two-pass, offline review of an already sealed import. The only output is a
 * digest and aggregate coverage. There is no public runner or request path.
 */
final class ClassificationPlan
{
    public static function run(?string $approval = null): array
    {
        $env = LegacyEnvironment::configured($approval !== null);
        $snapshot = (new SourceReader)->read($env);
        $source = $env->source();
        $extra = $source->transaction(static function () use ($source, $env) {
            $source->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $source->select('SELECT s.id, s."teleworkDays"::text AS days, d.field, s."jobDescription" AS duties
                FROM "'.$env->schema.'"."SalaryEntry" s
                LEFT JOIN "'.$env->schema.'"."Degree" d ON d.id = s."degreeId"
                ORDER BY s.id');
        });

        return DB::transaction(static function () use ($env, $approval, $snapshot, $extra) {
            DB::statement('LOCK TABLE profile_classifications, legacy_runs, legacy_origins, legacy_suppressions, entry_profiles IN SHARE ROW EXCLUSIVE MODE NOWAIT');
            $run = DB::table('legacy_runs')->where('status', 'complete')->sole();
            LegacyFailure::unless(hash_equals($run->source_digest, $snapshot->digest), 'different_source_snapshot');
            LegacyFailure::unless(count($snapshot->parents) === count($extra), 'incomplete_source');
            $targets = DB::table('legacy_origins as l')
                ->join('entry_profiles as p', 'p.revision_id', '=', 'l.revision_id')
                ->join('revisions as r', 'r.id', '=', 'p.revision_id')
                ->join('observations as o', 'o.current_revision_id', '=', 'p.revision_id')
                ->leftJoin('legacy_suppressions as a', 'a.source_key', '=', 'l.source_key')
                ->where('l.run_id', $run->id)->where('l.disposition', 'imported')
                ->where('l.review_state', 'APPROVED')->where('l.manual_state', 'manual')
                ->where('o.source', 'legacy')->where('r.track', 'employee')->whereNull('a.source_key')
                ->get(['l.source_key', 'p.revision_id', 'p.role', 'p.family', 'p.sector', 'p.company_size',
                    'p.seniority', 'p.education', 'p.study', 'p.region', 'p.province', 'r.country'])
                ->keyBy('source_key');
            LegacyFailure::unless($targets->isNotEmpty(), 'empty_review');
            $rows = $before = $after = [];
            foreach ($extra as $detail) {
                $key = $env->sourceKey('SalaryEntry', $detail->id);
                $original = $targets[$key] ?? null;
                if ($original === null) {
                    continue;
                }
                $row = $snapshot->parents[$detail->id] ?? null;
                LegacyFailure::unless($row !== null && $row['isManualEntry'] === true && $row['reviewStatus'] === 'APPROVED', 'ineligible_origin');
                $profile = ProfileReview::classify($row, $original, $snapshot->degrees[$row['degreeId']] ?? null, $detail->field, $detail->days, $detail->duties);
                foreach ($profile as $name => $value) {
                    $before[$name] = ($before[$name] ?? 0) + (int) ! in_array($original->$name ?? null, [null, 'other', 'withheld'], true);
                    $after[$name] = ($after[$name] ?? 0) + (int) ($value !== null);
                }
                $rows[$original->revision_id] = ['revision_id' => $original->revision_id] + $profile;
            }
            ksort($rows, SORT_STRING);
            LegacyFailure::unless(count($rows) === $targets->count(), 'incomplete_profile_review');
            $digest = $env->digest('profile_review', [$run->id, $snapshot->digest, $extra, $rows]);
            if ($approval !== null) {
                LegacyFailure::unless(hash_equals($digest, $approval), 'profile_plan_changed');
                if (! DB::table('profile_classifications')->exists()) {
                    foreach (array_chunk($rows, 250) as $chunk) {
                        DB::table('profile_classifications')->insert($chunk);
                    }
                }
                $actual = DB::table('profile_classifications')->get()->keyBy('revision_id')->map(static fn ($row) => (array) $row)->all();
                LegacyFailure::unless(LegacyEnvironment::encode($actual) === LegacyEnvironment::encode($rows), 'profile_target_mismatch');
            }

            return [
                'digest' => $digest, 'source' => count($snapshot->parents), 'eligible' => count($rows),
                'before' => $before, 'after' => $after, 'installed' => $approval !== null,
            ];
        });
    }
}
