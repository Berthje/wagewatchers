<?php

declare(strict_types=1);

namespace App\Domain\Entries\Storage;

use App\Domain\Entries\Compensation\Calculation;
use App\Domain\Entries\Models\PrivateContext;
use App\Domain\Entries\Models\PrivateDetails;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read the stored, version-specific results rather than rerunning today's
 * calculations. Batches are keyed by current revision to avoid row fan-out.
 */
final class EntryHistory
{
    /** Caller holds a series lock throughout these reads. */
    public function read(string $seriesId): array
    {
        $rows = DB::table('observations as o')
            ->join('revisions as r', 'r.id', '=', 'o.current_revision_id')
            ->join('entry_profiles as p', 'p.revision_id', '=', 'r.id')
            ->join('entry_breakdowns as b', 'b.revision_id', '=', 'r.id')
            ->leftJoin('money_receipts as m', 'm.revision_id', '=', 'r.id')
            ->leftJoin('employee_telework as w', 'w.revision_id', '=', 'r.id')
            ->where('o.series_id', $seriesId)
            ->orderByDesc('o.effective_month')
            ->get([
                'o.id as observation_id', 'r.revision', 'r.track', 'r.country', 'r.effective_month',
                'p.*', 'w.telework_days', 'b.known_tc_year', 'b.gross_cash_year', 'b.revenue_scenario',
                'm.basis as net_basis', 'm.amount as net_amount', 'm.net as net_salary',
            ]);
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('revision_id');
        $private = PrivateDetails::query()->whereIn('revision_id', $ids)->get()->keyBy('revision_id');
        $context = PrivateContext::query()->whereIn('revision_id', $ids)->get()->keyBy('revision_id');
        $pay = [];
        foreach ($rows->groupBy(static fn (object $row): string => EntryColumns::TABLES[$row->track]) as $table => $records) {
            foreach (DB::table($table)->whereIn('revision_id', $records->pluck('revision_id'))->get() as $row) {
                $pay[$row->revision_id] = Arr::only((array) $row, EntryColumns::PAY[$table]);
            }
        }

        $receipts = DB::table('receipt_lines')->whereIn('revision_id', $ids)->orderBy('component')->get()->groupBy('revision_id');
        $metrics = DB::table('derived_amounts')->whereIn('revision_id', $ids)->orderBy('position')->get()->groupBy('revision_id');
        $warnings = DB::table('entry_warnings')->whereIn('revision_id', $ids)->orderBy('position')->get()->groupBy('revision_id');
        $components = $this->components($ids);
        $degrees = DB::table('additional_degrees')->whereIn('revision_id', $ids)->orderBy('position')->get()->groupBy('revision_id');

        $history = [];
        foreach ($rows as $row) {
            $id = $row->revision_id;
            $input = [
                'country' => $row->country,
                'track' => $row->track,
                'effective_month' => substr($row->effective_month, 0, 7),
                'telework_days' => $row->telework_days,
            ] + Arr::only((array) $row, EntryColumns::PROFILE) + $pay[$id];

            if ($courses = $degrees->get($id)) {
                $input['additional_degrees'] = $courses->map(static fn (object $item): array => array_filter(['education' => $item->education, 'study' => $item->study]))->values()->all();
            }
            if ($details = $private->get($id)) {
                $input += $details->only(PrivateDetails::FIELDS);
            }
            if ($answers = $context->get($id)) {
                $input += $answers->only(PrivateContext::FIELDS);
            }

            $receipt = null;
            if ($row->net_basis !== null) {
                $deductions = $receipts->get($id)?->pluck('amount', 'component')->all() ?? [];
                $receipt = [
                    'basis' => $row->net_basis, 'amount' => $row->net_amount,
                    'deductions' => $deductions, 'net' => $row->net_salary,
                ];
                $input += ['net_basis' => $row->net_basis, 'net_amount' => $row->net_amount] + $deductions;
            }
            if (isset($components[$id])) {
                $input['benefits'] = $components[$id]['answers'];
            }

            // Preserve explicit false and zero. Only SQL NULL represents an omitted answer.
            $result = new Calculation(array_filter($input, static fn ($value) => $value !== null));
            $result->receipt = $receipt;
            $result->warnings = $warnings->get($id)?->pluck('warning')->all() ?? [];
            foreach ($metrics->get($id, []) as $metric) {
                $result->metrics[$metric->metric] = Calculation::money($metric->amount);
            }
            foreach ($components[$id]['pricing'] ?? [] as $code => [$pricing, $annual]) {
                match ($pricing) {
                    'priced' => $result->breakdown['components'][$code] = Calculation::money($annual),
                    'unknown' => $result->breakdown['unpriced'][] = $code,
                    'excluded' => $result->breakdown['excluded'][] = $code,
                    'absent' => null,
                };
            }
            foreach (EntryColumns::BREAKDOWN as $name) {
                if ($row->$name !== null) {
                    $result->breakdown[$name] = Calculation::money($row->$name);
                }
            }

            $history[] = $result->result() + [
                'series_id' => $seriesId, 'observation_id' => $row->observation_id,
                'revision_id' => $id, 'revision' => $row->revision,
            ];
        }

        return $history;
    }

    private function components(Collection $ids): array
    {
        $rows = DB::table('components as c')
            ->join('component_definitions as d', static function (JoinClause $join): void {
                $join->on('d.country', '=', 'c.country')
                    ->on('d.pack_version', '=', 'c.pack_version')
                    ->on('d.component', '=', 'c.component');
            })
            ->leftJoin('component_values as v', static function (JoinClause $join): void {
                $join->on('v.revision_id', '=', 'c.revision_id')->on('v.component', '=', 'c.component');
            })
            ->whereIn('c.revision_id', $ids)
            ->orderBy('d.position')
            ->get([
                'c.revision_id', 'c.component', 'c.present', 'c.pricing', 'c.annual_value',
                'v.field', 'v.kind', 'v.decimal_value', 'v.integer_value', 'v.boolean_value', 'v.option_code',
            ]);

        $lines = [];
        foreach ($rows as $row) {
            $id = $row->revision_id;
            $code = $row->component;
            $lines[$id]['answers'][$code]['present'] = $row->present;
            $lines[$id]['pricing'][$code] = [$row->pricing, $row->annual_value];
            if ($row->field !== null) {
                $column = EntryColumns::COMPONENT_VALUES[$row->kind];
                $lines[$id]['answers'][$code][$row->field] = $row->$column;
            }
        }

        return $lines;
    }
}
