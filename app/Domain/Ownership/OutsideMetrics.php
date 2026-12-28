<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use App\Domain\Publications\ReleasePolicy;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Runs only on the entry list, while all authorised series remain locked. */
final class OutsideMetrics
{
    public static function attach(Request $request, array $entries): array
    {
        $owners = [];
        foreach ($entries as $position => $entry) {
            if ($entry['access']['mode'] === 'owner') {
                $owners[$entry['revision_id']] = $position;
            }
        }
        if (! $owners || config('app.preview') || DB::connection()->getDatabaseName() === 'ww_demo') {
            return $entries;
        }

        // PublicationStore replaces the score set and last_id atomically. A score's
        // reference_id is its comparison baseline, which can be a previous batch.
        $rows = DB::table('publication_scores as score')->useWritePdo()
            ->join('observations as period', static function (JoinClause $join): void {
                $join->on('period.id', '=', 'score.observation_id')
                    ->on('period.current_revision_id', '=', 'score.revision_id');
            })
            ->crossJoin('publication_state as state')
            ->join('publication_batches as batch', 'batch.id', '=', 'state.active_id')
            ->where('state.id', 1)->whereColumn('state.active_id', 'state.last_id')
            ->where('batch.policy', ReleasePolicy::VERSION)->where('batch.source', 'website')
            ->where('period.source', 'website')->whereIn('score.revision_id', array_keys($owners))
            ->where('score.edition', 0)->where('score.outside', true)
            ->get(['score.revision_id', 'score.metric', 'state.active_id']);

        $flags = [];
        foreach ($rows as $row) {
            $position = $owners[$row->revision_id];
            $flags[$position][] = $row->metric;
        }
        foreach ($flags as $position => $metrics) {
            if (array_intersect($metrics, ReleasePolicy::MOBILITY_PAIR)) {
                array_push($metrics, ...ReleasePolicy::MOBILITY_PAIR);
            }
            $allowed = ReleasePolicy::METRICS[$entries[$position]['input']['track']] ?? [];
            $outside = array_values(array_intersect($allowed, $metrics));
            if ($outside) {
                $entries[$position]['outside_metrics'] = $outside;
                // BrowserPolicy rechecks the publication after the transaction, before delivery.
                $request->attributes->set('ww_release', $rows->first()->active_id);
            }
        }

        return $entries;
    }
}
