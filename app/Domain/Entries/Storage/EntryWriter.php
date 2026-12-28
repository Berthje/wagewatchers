<?php

declare(strict_types=1);

namespace App\Domain\Entries\Storage;

use App\Domain\Entries\Catalog\Roles;
use App\Domain\Entries\Compensation\Compensation;
use App\Domain\Entries\Models\Observation;
use App\Domain\Entries\Models\PrivateContext;
use App\Domain\Entries\Models\PrivateDetails;
use App\Domain\Entries\Packs\MarketPack;
use App\Domain\Entries\Validation\EntryErrors;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Called inside the timeline transaction, once per immutable revision. */
final class EntryWriter
{
    public function write(Observation $observation, int $number, #[SensitiveParameter] array $result): void
    {
        $input = $result['input'];
        $id = $observation->current_revision_id;
        $observation->revisions()->create([
            'id' => $id,
            'revision' => $number,
            'effective_month' => $observation->effective_month,
            'country' => $input['country'],
            'track' => $input['track'],
            'currency' => MarketPack::currency($input['country']),
            'pack_version' => MarketPack::VERSION,
            'calculation_version' => Compensation::VERSION,
            'created_at' => now(),
        ]);

        $family = Roles::all()[$input['role']][0];
        DB::table('entry_profiles')->insert([
            'revision_id' => $id, 'family' => $family,
        ] + Arr::only($input, EntryColumns::PROFILE));

        if (isset($input['additional_degrees'])) {
            $degrees = [];
            foreach ($input['additional_degrees'] as $i => $degree) {
                $degrees[] = ['revision_id' => $id, 'position' => $i + 1, 'education' => $degree['education'], 'study' => $degree['study'] ?? null];
            }
            DB::table('additional_degrees')->insert($degrees);
        }

        $private = Arr::only($input, PrivateDetails::FIELDS);
        if ($private !== []) {
            PrivateDetails::query()->create(['revision_id' => $id] + $private);
        }
        $context = Arr::only($input, PrivateContext::FIELDS);
        if ($context !== []) {
            PrivateContext::query()->create(['revision_id' => $id, 'track' => $input['track']] + $context);
        }

        $pay = EntryColumns::TABLES[$input['track']];
        DB::table($pay)->insert([
            'revision_id' => $id, 'track' => $input['track'],
        ] + Arr::only($input, EntryColumns::PAY[$pay]));

        if (isset($input['telework_days'])) {
            if ($observation->source !== 'website') {
                EntryErrors::fail('telework_days', 'unknown');
            }
            DB::table('employee_telework')->insert(['revision_id' => $id, 'telework_days' => $input['telework_days']]);
        }

        if (isset($result['receipt'])) {
            $this->receipt($id, $result['receipt']);
        }
        if (isset($input['benefits'])) {
            $this->benefits($id, $input, $result['breakdown']);
        }

        DB::table('entry_breakdowns')->insert(['revision_id' => $id]
            + Arr::only($result['breakdown'], EntryColumns::BREAKDOWN));

        $warnings = [];
        foreach ($result['warnings'] as $position => $warning) {
            $warnings[] = ['revision_id' => $id, 'warning' => $warning, 'position' => $position];
        }
        DB::table('entry_warnings')->insert($warnings);

        $this->metrics($observation, $input, $family, $result['metrics']);
    }

    private function receipt(string $id, array $receipt): void
    {
        DB::table('money_receipts')->insert(['revision_id' => $id] + Arr::except($receipt, 'deductions'));
        $lines = [];
        foreach ($receipt['deductions'] as $component => $amount) {
            $lines[] = ['revision_id' => $id, 'component' => $component, 'amount' => $amount];
        }
        DB::table('receipt_lines')->insert($lines);
    }

    private function benefits(string $id, #[SensitiveParameter] array $input, array $breakdown): void
    {
        $components = $values = [];
        $definitions = MarketPack::definitions($input['country']);
        foreach ($input['benefits'] as $code => $line) {
            $identity = [
                'revision_id' => $id,
                'country' => $input['country'],
                'pack_version' => MarketPack::VERSION,
                'component' => $code,
            ];
            $value = $breakdown['components'][$code] ?? null;
            $components[] = $identity + [
                'track' => $input['track'],
                'present' => $line['present'],
                'pricing' => match (true) {
                    ! $line['present'] => 'absent',
                    $value !== null => 'priced',
                    in_array($code, $breakdown['excluded'], true) => 'excluded',
                    default => 'unknown',
                },
                'annual_value' => $value,
            ];

            foreach (Arr::except($line, 'present') as $field => $answer) {
                $kind = $definitions[$code][3][$field][0];
                $typed = array_fill_keys(EntryColumns::COMPONENT_VALUES, null);
                $typed[EntryColumns::COMPONENT_VALUES[$kind]] = $answer;
                $values[] = $identity + [
                    'field' => $field,
                    'kind' => $kind,
                    'currency' => $kind === 'money' ? MarketPack::currency($input['country']) : null,
                ] + $typed;
            }
        }

        DB::table('components')->insert($components);
        DB::table('component_values')->insert($values);
    }

    private function metrics(Observation $observation, #[SensitiveParameter] array $input, string $family, array $metrics): void
    {
        $id = $observation->current_revision_id;
        $derived = [];
        foreach ($metrics as $metric => $amount) {
            $derived[] = [
                'revision_id' => $id, 'metric' => $metric, 'amount' => $amount, 'position' => count($derived),
            ];
        }
        DB::table('derived_amounts')->insert($derived);

        // Only a reviewed legacy payroll may use an unmatched role without a
        // title. Ordinary submissions with a private title stay outside facts.
        if ($input['role'] === 'other' && ($observation->source !== 'legacy' || isset($input['raw_title']))) {
            return;
        }

        $hours = null;
        if ($input['track'] === 'employee' && isset($input['full_time_hours'])) {
            $hours = BigDecimal::of($input['weekly_hours'])->isLessThan($input['full_time_hours'])
                ? 'part_time' : 'full_time';
        }
        $answers = array_map(static fn (array $line): bool => $line['present'], $input['benefits'] ?? []);
        $dimensions = [
            'series_id' => $observation->series_id,
            'observation_id' => $observation->id,
            'revision_id' => $id,
            'source' => $observation->source,
            'effective_month' => $observation->effective_month,
            'country' => $input['country'],
            'track' => $input['track'],
            'family' => $family,
            'hours_band' => $hours,
            'benefits' => json_encode((object) $answers, JSON_THROW_ON_ERROR),
        ] + Arr::only($input, EntryColumns::DIMENSIONS);

        $facts = [];
        foreach ($metrics as $metric => $amount) {
            $facts[] = $dimensions + ['metric' => $metric, 'amount' => $amount];
        }
        DB::table('metric_facts')->insert($facts);
    }
}
