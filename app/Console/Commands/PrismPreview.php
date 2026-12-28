<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PrismPreview extends Command
{
    protected $signature = 'wagewatchers:preview';

    protected $description = 'Build a local-only, fictional comparison and annual edition on an empty demo database';

    public function handle(EntryService $entries, ReleaseService $releases): int
    {
        if (! app()->environment('local') || ! config('app.preview') || DB::connection()->getDatabaseName() !== 'ww_demo') {
            $this->error('Requires the isolated local preview service.');

            return self::FAILURE;
        }
        if (DB::table('observations')->where('source', '<>', 'demo')->exists()) {
            $this->error('The preview requires a demo-only database.');

            return self::FAILURE;
        }
        if (DB::table('observations')->doesntExist()) {
            $local = now('Europe/Brussels');
            $year = $local->year - (int) ($local->format('m-d') < '12-15');
            try {
                DB::transaction(function () use ($year, $entries) {
                    DB::statement('SELECT pg_advisory_xact_lock(817510)');
                    if (DB::table('observations')->exists()) {
                        return;
                    }
                    foreach ([$year - 1, $year] as $edition) {
                        foreach ($this->scenarios($edition === $year) as [$country, $track, $role, $cities, $sector, $center, $number]) {
                            foreach (range(0, $number - 1) as $i) {
                                $data = $this->example($country, $track, $role, $cities, $sector, $center, $number, $i, $edition, $edition === $year);
                                $entries->save($data, 'demo');
                            }
                        }
                        // These are fictional entries for a past edition, including the simulated submission date.
                        DB::table('observations')->where('source', 'demo')->whereYear('effective_month', $edition)
                            ->update(['submitted_at' => "$edition-11-25 12:00:00+00"]);
                    }
                });
            } catch (ValidationException $e) {
                $this->error(json_encode($e->errors(), JSON_THROW_ON_ERROR));

                return self::FAILURE;
            }
        }
        $this->info(DB::table('observations')->count().' fictional packages. Building public groups.');
        $releases->publish(true);
        $this->info('Preview built. Private actions are disabled.');

        return self::SUCCESS;
    }

    private function scenarios(bool $latest): array
    {
        $base = [
            ['BE', 'employee', 'process_operator', ['antwerp', 'ghent', 'leuven', 'bruges'], 'manufacturing', 3750, $latest ? 400 : 120],
            ['BE', 'employee', 'software_engineer', ['brussels'], 'technology', 5100, 100],
            ['NL', 'employee', 'software_engineer', ['amsterdam'], 'technology', 5400, 100],
            ['NL', 'employee', 'nurse', ['utrecht'], 'healthcare', 3900, 80],
        ];
        if ($latest) {
            array_push($base,
                ['BE', 'employee', 'process_operator', ['liege'], 'manufacturing', 3500, 80],
                ['BE', 'employee', 'maintenance_technician', ['genk'], 'manufacturing', 3800, 80],
                ['BE', 'employee', 'nurse', ['ghent'], 'healthcare', 3550, 80],
                ['BE', 'employee', 'accountant', ['namur'], 'finance', 3950, 80],
                ['BE', 'employee', 'electrical_engineer', ['hasselt'], 'energy', 4600, 80],
                ['BE', 'employee', 'software_engineer', ['antwerp'], 'technology', 4850, 80],
                ['BE', 'employee', 'teacher', ['charleroi'], 'education', 3650, 80],
                ['BE', 'employee', 'warehouse_worker', ['mechelen'], 'logistics', 2900, 80],
                ['NL', 'employee', 'process_operator', ['rotterdam'], 'manufacturing', 3950, 80],
                ['NL', 'employee', 'teacher', ['groningen'], 'education', 3900, 80],
                ['NL', 'employee', 'electrical_engineer', ['eindhoven'], 'energy', 4750, 80],
            );
        }
        foreach (['BE' => 'brussels', 'NL' => 'amsterdam'] as $country => $city) {
            $base[] = [$country, 'freelance_sole_trader', 'it_consultant', [$city], 'consulting', 615, 80];
            $base[] = [$country, 'freelance_company', 'software_engineer', [$city], 'technology', 700, 80];
            if ($latest) {
                $base[] = [$country, 'stipend_fellowship', 'phd_candidate', [$city], 'research', 2500, 80];
                $base[] = [$country, 'regulated_fee', 'lawyer', [$city], 'legal', 3800, 80];
                $base[] = [$country, 'student', 'retail_assistant', [$city], 'retail', 16, 80];
            }
        }

        return $base;
    }

    private function example(string $country, string $track, string $role, array $cities, string $sector,
        int $center, int $number, int $index, int $edition, bool $latest): array
    {
        $lead = $number === 400;
        $block = intdiv($number, 4);
        $stage = $track === 'student' ? 0 : intdiv($index, $block);
        $j = $index % $block;
        $u = ($j + .5) / $block;
        $z = max(-2.18, min(2.18, log($u / (1 - $u)) / 1.66));
        $mean = $lead ? [3150, 3650, 4100, 4550][$stage] : $center * [.84, .965, 1.08, 1.19][$stage];
        $sd = $lead ? [510, 610, 810, 980][$stage] : $center * .128;
        $amount = max(1, (int) round(($mean + $sd * $z) * ($latest ? 1 : .945)));
        $city = $cities[$lead ? ($j % 10) % count($cities) : 0];
        $data = [
            'country' => $country, 'track' => $track, 'role' => $role, 'city' => $city,
            'region' => Catalog::options()['countries'][$country]['cities'][$city]['region'],
            'experience' => ['0_2', '3_5', '6_10', '11_plus'][$stage],
            'age' => ['under_25', '25_34', '35_44', '45_54'][$stage],
            'education' => match ($sector) {
                'manufacturing', 'logistics', 'retail' => 'vocational',
                'research', 'legal' => 'master',
                default => 'bachelor',
            },
            'sector' => $sector, 'effective_month' => $edition.'-11',
            'work_mode' => $sector === 'technology' ? ($stage % 2 ? 'remote' : 'hybrid') : 'onsite',
            'seniority' => ['junior', 'mid', 'senior', 'lead'][$stage],
            'company_size' => $stage < 2 ? '50_249' : '250_999',
        ];

        return $data + match ($track) {
            'employee' => $this->employee($country, $stage, $lead, $amount, $j, $sector),
            'student' => ['rate' => (string) $amount, 'basis' => 'gross'],
            'regulated_fee' => ['rate' => (string) $amount, 'rate_unit' => 'month'],
            'stipend_fellowship' => ['award' => (string) $amount, 'basis' => 'net'],
            default => ['rate' => (string) $amount, 'rate_unit' => 'day', 'hours_per_day' => '8',
                'billable_days' => '200', 'turnover' => (string) ($amount * 196)],
        };
    }

    private function employee(string $country, int $stage, bool $lead, int $gross, int $index, string $sector): array
    {
        $be = $country === 'BE';
        $group = $lead ? $index % 10 : ($index % 2) * 5 + $stage;
        $yes = ['present' => true];
        $no = ['present' => false];
        $benefits = [
            'pension' => $group < 7 ? $yes + ['annual_amount' => (string) round(.42 * $gross)] : $no,
            'company_car' => $group < 3 + $stage ? $yes + ['monthly_cost' => '535'] : $no,
            'bonus' => $group >= 7 ? $yes + ['annual_amount' => '1550'] : $no,
            'insurance' => $group >= 6 ? $yes + ['annual_amount' => '420'] : $no,
        ];
        if ($be) {
            $benefits['meal_vouchers'] = $group < [8, 9, 9, 8][$stage]
                ? $yes + ['face_value' => '8', 'employee_share' => '1.09', 'count' => 210] : $no;
        } else {
            $benefits['holiday_pay'] = $yes + ['annual_amount' => (string) round(.96 * $gross)];
        }

        return [
            'period' => 'month', 'gross' => (string) $gross, 'weekly_hours' => $sector === 'healthcare' ? '30' : '38',
            'full_time_hours' => '38', 'net_basis' => 'salary_only', 'net_amount' => (string) round(.54 * $gross + 610),
            'status' => $be ? ($sector === 'manufacturing' ? 'blue_collar' : 'white_collar') : 'permanent',
            'benefits' => $benefits, 'package_complete' => true,
        ];
    }
}
