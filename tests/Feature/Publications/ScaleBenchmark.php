<?php

declare(strict_types=1);

use App\Domain\Entries\Catalog;
use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

/**
 * Explicit benchmark, separate from the fast *Test.php suite. Actual writes
 * through EntryService on synthetic data in the disposable test transaction.
 */
it('screens 3,072 synthetic employee series across two editions and profiles public reads', function () {
    expect(config('cache.default'))->toBe('array')
        ->and(DB::connection()->getDatabaseName())->toBe('ww_stats');
    $entries = app(EntryService::class);
    $releases = app(ReleaseService::class);
    $jobs = [
        ['process_operator', 'manufacturing'], ['software_engineer', 'technology'],
        ['nurse', 'healthcare'], ['teacher', 'education'], ['accountant', 'finance'],
        ['electrical_engineer', 'energy'], ['warehouse_worker', 'logistics'], ['lawyer', 'legal'],
    ];
    $places = [
        'BE' => ['antwerp', 'brussels', 'liege', 'ghent'],
        'NL' => ['amsterdam', 'rotterdam', 'utrecht', 'eindhoven'],
    ];
    $catalog = Catalog::options();
    // Each year participates in rolling results. Keep every hours × role × experience subgroup above ten in each.
    foreach ([2025 => 12, 2026 => 12] as $year => $block) {
        $this->travelTo(Carbon::parse("$year-11-25 12:00:00 UTC"));
        foreach ($places as $country => $cities) {
            foreach ($jobs as $job => [$role, $sector]) {
                $city = $cities[$job % 4];
                $region = $catalog['countries'][$country]['cities'][$city]['region'];
                foreach (['0_2', '3_5', '6_10', '25_29'] as $stage => $experience) {
                    foreach ([38, 19] as $hours) {
                        for ($i = 0; $i < $block; $i++) {
                            $base = 2100 + 200 * $stage + 140 * $job + 110 * ($i % 8) + ($year === 2026 ? 150 : 0);
                            $gross = $hours === 38 ? $base : intdiv($base, 2);
                            $entries->save(compact('country', 'role', 'sector', 'city', 'region', 'experience') + [
                                'effective_month' => "$year-11",
                                'age' => ['under_25', '25_34', '35_44', '45_54'][$stage],
                                'age_years' => [23, 28, 38, 47][$stage],
                                'experience_years' => [2, 4, 8, 25][$stage],
                                'seniority' => ['junior', 'mid', 'senior', 'lead'][$stage],
                                'education' => $job % 2 ? 'bachelor' : 'vocational',
                                'work_mode' => $job % 2 ? 'hybrid' : 'onsite',
                                'company_size' => $stage < 2 ? '50_249' : '250_999',
                                'weekly_hours' => (string) $hours,
                                'gross' => (string) $gross, 'net_basis' => 'salary_only',
                                'net_amount' => (string) round(0.62 * $gross + 300),
                                'package_complete' => true,
                                'benefits' => [
                                    'company_car' => $stage > 1 ? ['present' => true, 'monthly_cost' => '535'] : ['present' => false],
                                    'pension' => $hours === 38 ? ['present' => true, 'annual_amount' => '1200'] : ['present' => false],
                                ],
                            ] + Synthetic::EMPLOYEE);
                        }
                    }
                }
            }
        }
    }
    $this->travelTo(Carbon::parse('2026-12-28 09:00:00 UTC'));
    expect(DB::table('entry_series')->count())->toBe(3072);

    $measure = static function (callable $work, int $repeat = 1): array {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage();
        $times = [];
        for ($i = 0; $i < $repeat; $i++) {
            $start = hrtime(true);
            $work();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        sort($times);

        return [
            'p95_ms' => round($times[(int) ceil(0.95 * $repeat) - 1], 2),
            'peak_extra_MiB' => round((memory_get_peak_usage() - $baseline) / 1048576, 2),
        ];
    };
    $profile['publish'] = $measure(fn () => $releases->publish());
    $selection = ['role' => 'process_operator', 'region' => 'flanders', 'hours_band' => 'full_time', 'sector' => 'manufacturing'];
    $profile['cold_explore'] = $measure(fn () => $releases->explore($selection));
    $profile['warm_explore'] = $measure(fn () => $releases->explore($selection), 40);
    $profile['warm_browse'] = $measure(fn () => $releases->browse([], 'role'), 40);
    $profile['warm_wrapped'] = $measure(fn () => $releases->wrapped(2026, ['metric' => 'gross_year']), 40);
    $profile['public_pages'] = DB::selectOne('SELECT count(*) AS pages, max(octet_length(payload::text)) AS largest_bytes,
        sum(octet_length(payload::text)) AS all_bytes FROM publication_pages');
    $profile['available_roles'] = count($releases->browse([], 'role'));
    $profile['released_locations'] = count($releases->wrapped(2026)['locations']);
    $profile['private_scores'] = DB::table('publication_scores')->count();
    fwrite(STDOUT, json_encode($profile, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL);

    expect($releases->explore($selection)['available'])->toBeTrue()
        ->and($profile['available_roles'])->toBe(8)
        ->and($profile['released_locations'])->toBeGreaterThan(0)
        ->and($profile['private_scores'])->toBe(3072 * 7 * 2)
        ->and($profile['public_pages']->largest_bytes)->toBeLessThan($profile['public_pages']->all_bytes / 3);
});
