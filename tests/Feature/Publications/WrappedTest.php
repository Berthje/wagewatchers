<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

it('freezes Brussels January to November editions and compares matching rounded published medians', function () {
    $releases = app(ReleaseService::class);
    $entries = app(EntryService::class);
    $this->travelTo(Carbon::parse('2025-05-01 09:00:00 UTC'));
    Synthetic::employees(20, fn ($i) => [
        'effective_month' => '2025-03', 'gross' => (string) (1500 + 100 * $i),
    ]);

    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    Synthetic::employees(60);
    Synthetic::employees(24, fn () => [
        'country' => 'NL', 'region' => 'north_holland', 'city' => 'amsterdam',
    ]);
    foreach (range(0, 19) as $i) {
        $entries->save([
            'track' => 'freelance_sole_trader', 'rate_unit' => 'day', 'rate' => (string) (400 + 20 * $i),
        ] + Synthetic::PROFILE);
    }

    // Brussels has already moved into December. These packages are eligible
    // for the rolling comparison but never for the Jan–Nov distribution.
    $this->travelTo(Carbon::parse('2026-11-30 23:30:00 UTC'));
    Synthetic::employees(20, fn ($i) => [
        'effective_month' => '2026-12', 'gross' => (string) (3700 + 100 * $i),
    ]);
    $this->travelTo(Carbon::parse('2026-12-19 22:59:59 UTC'));
    $releases->publish();
    expect($releases->wrapped(2026)['available'])->toBeFalse()
        ->and($releases->wrapped(2025)['available'])->toBeTrue();

    $this->travelTo(Carbon::parse('2026-12-19 23:00:00 UTC'));
    $releases->publish();
    $annual = $releases->wrapped(2026, ['metric' => 'gross_year']);
    expect($annual['period'])->toBe(['from' => '2026-01', 'to' => '2026-11'])
        ->and($annual['years'])->toBe([2026, 2025])
        ->and($annual['sample'])->toBe('50–99')
        ->and($annual['submission_band'])->toBe('50–99')
        ->and($annual['map_submission_band'])->toBe('50–99')
        ->and($annual['p50'])->toEqual(35500)
        ->and($annual['previous']['p50'])->toEqual(29500)
        ->and($annual['change_percent'])->toBe(20.3)
        ->and($annual['by_age']['25_34']['p50'])->toEqual(35500)
        ->and($annual['by_education']['vocational']['p50'])->toEqual(35500)
        ->and($annual['by_work_mode']['onsite']['p50'])->toEqual(35500)
        ->and($annual['tracks']['employee']['metric'])->toBe('gross_year')
        ->and($annual['tracks']['employee']['change_percent'])->toBe(20.3)
        ->and($annual['tracks']['freelance_sole_trader']['metric'])->toBe('day_rate')
        ->and($annual['tracks']['freelance_sole_trader']['p50'])->toEqual(590)
        ->and($annual['tracks'])->not->toHaveKey('freelance_company')
        ->and($annual['countries'])->toHaveKeys(['BE', 'NL'])
        ->and($annual['locations'])->toHaveCount(2)
        ->and($annual['locations'][0])->toMatchArray(['country' => 'BE', 'kind' => 'city', 'code' => 'antwerp', 'sample' => '50–99'])
        ->and($annual['locations'][1])->toMatchArray(['country' => 'NL', 'kind' => 'region', 'code' => 'north_holland', 'sample' => '20–49'])
        ->and($releases->explore(['metric' => 'gross_year'])['p50'])->not->toEqual($annual['p50']);

    $filtered = $releases->wrapped(2026, ['role' => 'process_operator', 'metric' => 'gross_year']);
    expect($filtered['previous']['p50'])->toEqual(29500)
        ->and($filtered['locations'])->toBe([])
        ->and($filtered['submission_band'])->toBeNull()
        ->and($filtered['map_submission_band'])->toBeNull()
        ->and($filtered['years'])->toBe([2026, 2025])
        ->and($releases->explore(['year' => '2026', 'metric' => 'gross_year'])['p50'])->toEqual($annual['p50']);

    $this->travel(2)->days();
    Synthetic::employees(20, fn ($i) => ['gross' => (string) (3100 + 100 * $i)]);
    $releases->publish();
    $again = $releases->wrapped(2026, ['metric' => 'gross_year']);
    expect($again['p50'])->toEqual($annual['p50'])
        ->and($again['submission_band'])->toBe($annual['submission_band'])
        ->and($again['change_percent'])->toEqual($annual['change_percent']);
});

it('screens original contributions across map countries and only compares work modes in common strata', function () {
    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    Synthetic::employees(40, fn ($i) => ['work_mode' => $i < 20 ? 'onsite' : 'remote']);
    Synthetic::employees(20, fn () => ['country' => 'NL', 'region' => 'north_holland', 'city' => 'amsterdam']);
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00 UTC'));
    $releases = app(ReleaseService::class);
    $releases->publish();
    $report = $releases->wrapped(2026);
    expect($report['submission_band'])->toBe('20–49')
        ->and($report['map_submission_band'])->toBe('50–99')
        ->and($report['work_pairs'])->toHaveCount(1)
        ->and($report['work_pairs'][0])->toMatchArray(['family' => 'operations', 'experience' => '3_5', 'hours_band' => 'full_time'])
        ->and($report['work_pairs'][0]['remote']['p50'])->toEqual(2950)
        ->and($releases->wrapped(2026, ['country' => 'NL'])['work_pairs'])->toBe([]);
});

it('withholds a qualifying city when its visible regional complement has three series', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00 UTC'));
    Synthetic::employees(53, fn ($i) => ['city' => $i < 50 ? 'antwerp' : 'ghent']);
    $releases = app(ReleaseService::class);
    $releases->publish();
    $wrapped = $releases->wrapped(2026);
    expect($wrapped['locations'])->toHaveCount(1)
        ->and($wrapped['locations'][0])->toMatchArray(['country' => 'BE', 'kind' => 'region', 'code' => 'flanders'])
        ->and($wrapped['submission_band'])->toBeNull()
        ->and($wrapped['change_percent'])->toBeNull()
        ->and(DB::table('publication_snapshots')->value('projection'))->not->toContain('antwerp', 'ghent');
});

it('counts only first manual contributions and includes unclassified submissions in a safe count', function () {
    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    $originals = Synthetic::employees(40);
    Synthetic::employees(10, fn () => ['role' => 'other', 'raw_title' => 'Unclassified, synthetic title']);
    $this->travelTo(Carbon::parse('2026-11-29 09:00:00 UTC'));
    foreach ($originals as $entry) {
        app(EntryService::class)->save(['effective_month' => '2026-11'] + $entry['input'], seriesId: $entry['series_id']);
    }
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00 UTC'));
    $releases = app(ReleaseService::class);
    $releases->publish();
    $report = $releases->wrapped(2026);
    expect($report['sample'])->toBe('20–49')
        ->and($report['submission_band'])->toBe('50–99')
        ->and($report['options']['role'])->not->toContain('other');
});

it('does not reclassify a raise as the first contribution after erasing an earlier observation', function () {
    $this->travelTo(Carbon::parse('2025-04-15 09:00:00 UTC'));
    $initial = Synthetic::employees(10, fn () => ['effective_month' => '2025-03']);
    $entries = app(EntryService::class);
    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    Synthetic::employees(40);
    foreach ($initial as $first) {
        $entries->save(['effective_month' => '2026-03'] + $first['input'], seriesId: $first['series_id']);
        $entries->deleteObservation($first['series_id'], $first['observation_id']);
    }

    $this->travelTo(Carbon::parse('2026-12-20 09:00:00 UTC'));
    $releases = app(ReleaseService::class);
    $releases->publish();
    $report = $releases->wrapped(2026);
    expect($report['sample'])->toBe('50–99')
        ->and($report['submission_band'])->toBe('20–49');
});
