<?php

declare(strict_types=1);

use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $this->releases = app(ReleaseService::class);
});

it('offers only published breakdowns with a middle range in the salary list', function () {
    Synthetic::employees(30, fn ($i) => [
        'experience' => $i % 2 ? '3_5' : '6_10', 'age_years' => null,
    ]);
    $this->releases->publish();
    $axes = ['experience', 'age_years', 'role'];
    $listing = $this->releases->listing([], null, $axes);
    expect($listing['report']['options']['experience'])->toHaveCount(2)
        ->and($listing['axes'])->toBe(['role'])
        ->and($listing['by'])->toBe('role')
        ->and($listing['rows'])->toHaveKey('process_operator');
    $requested = $this->releases->listing([], 'experience', $axes);
    expect($requested['by'])->toBe('experience')
        ->and($requested['rows'])->toBe([])
        ->and($requested['axes'])->toBe(['role']);
    $single = $this->releases->listing(['experience' => '3_5'], null, ['role', 'age_years']);
    expect($single['axes'])->toBe([])
        ->and($single['by'])->toBeNull()
        ->and($single['rows'])->toHaveKey('selection');
});

it('matches only complete qualification pairs and keeps one salary vote per history', function () {
    Synthetic::employees(40, fn ($i) => [
        'experience' => '25_29', 'age' => '45_54', 'age_years' => 47, 'experience_years' => 25,
        'education' => 'bachelor', 'study' => 'health',
        'additional_degrees' => [
            ['education' => 'master', 'study' => 'business'], ['education' => 'master', 'study' => 'finance'],
        ],
        'company_name' => 'Synthetic test workplace', 'raw_title' => 'Synthetic test job',
    ]);
    $this->releases->publish();
    $exact = ['age_years' => 'y47', 'experience_years' => 'y25'];
    $master = ['education' => 'master', 'study' => 'business'];
    foreach ([$exact, $master, $exact + $master, ['education' => 'master'], ['education' => 'master', 'study' => 'finance'],
        ['education' => 'bachelor', 'study' => 'health'], $exact + $master + ['role' => 'process_operator']] as $query) {
        $report = $this->releases->explore($query);
        expect($report['available'])->toBeTrue(json_encode($query))
            ->and($report['sample'])->toBe('20–49')
            ->and($report['p50'])->toEqual(2950);
    }
    foreach ([['education' => 'master', 'study' => 'health'], ['education' => 'bachelor', 'study' => 'business'], ['age_years' => 'y48']] as $query) {
        expect($this->releases->explore($query)['available'])->toBeFalse();
    }
    $axes = $this->releases->explore($exact)['options'];
    expect($axes['education'])->toContain('bachelor', 'master')
        ->and($axes['study'])->toContain('business', 'health', 'finance')
        ->and($this->releases->browse($exact + ['education' => 'master'], 'study'))->toHaveKeys(['business', 'finance'])
        ->and($this->releases->browse($exact + ['study' => 'health'], 'education'))->toHaveKey('bachelor');
    expect(array_keys($this->releases->explore($exact)['by_experience']))->toBe(['25_29'])
        ->and(array_keys($this->releases->wrapped(2026, $exact)['by_age']))->toBe(['45_54']);
    $public = DB::table('publication_snapshots')->value('projection').DB::table('publication_pages')->pluck('payload')->implode('');
    expect($public)->not->toContain('Synthetic test workplace', 'Synthetic test job', 'additional_degrees');
});

it('only suggests a wider group explicitly when an exact age or career duration is unavailable', function () {
    Synthetic::employees(40, fn ($i) => [
        'experience' => '25_29', 'age' => '45_54',
        'experience_years' => $i < 5 ? 25 : null, 'age_years' => $i < 5 ? 47 : null,
    ]);
    $this->releases->publish();
    foreach (['age' => '47', 'experience' => '25'] as $name => $year) {
        $result = $this->releases->explore([$name.'_years' => 'y'.$year]);
        expect($result['available'])->toBeFalse()
            ->and($result['p50'])->toBeNull()->and($result['sample'])->toBeNull()
            ->and(array_column($result['alternatives'], $name))->toContain($name === 'age' ? '45_54' : '25_29')
            ->and($this->releases->explore([$name => $name === 'age' ? '45_54' : '25_29'])['available'])->toBeTrue();
    }
});

it('keeps new work countries separate and a private title out of every public role', function () {
    Synthetic::employees(40, fn ($i) => [
        'country' => 'GB', 'region' => 'r6269131', 'city' => 'c2643743', 'role' => 'dentist',
        'raw_title' => 'Synthetic private occupation', 'gross' => (string) (85000 + ($i % 20) * 1200), 'period' => 'year',
    ]);
    Synthetic::employees(40);
    $this->releases->publish();
    $query = ['country' => 'GB', 'metric' => 'gross_year'];
    $unitedKingdom = $this->releases->explore($query);
    expect($unitedKingdom['available'])->toBeTrue()
        ->and($unitedKingdom['p50'])->toBeGreaterThan(90000)
        ->and($this->releases->explore()['p50'])->toEqual(2950)
        ->and($this->releases->explore($query + ['role' => 'dentist'])['available'])->toBeTrue()
        ->and($this->releases->explore($query + ['role' => 'other'])['available'])->toBeFalse()
        ->and($this->releases->explore($query + ['province' => 'p2648110'])['available'])->toBeTrue()
        ->and($this->releases->explore($query + ['city' => 'c2643743'])['available'])->toBeFalse()
        ->and(DB::table('publication_snapshots')->value('projection').DB::table('publication_pages')->pluck('payload')->implode(''))->not->toContain('Synthetic private occupation');
});

it('keeps every narrower result inside its published parent after privacy exclusions', function () {
    // All 70 operators work in Flanders. The 30 production workers split 25/5
    // across regions, so none of that role can enter the Flanders comparison.
    Synthetic::employees(100, fn ($i) => [
        'role' => $i < 70 ? 'process_operator' : 'production_worker',
        'region' => $i < 95 ? 'flanders' : 'wallonia',
        'city' => null,
        'education' => 'bachelor',
        'study' => ($i >= 70 && $i < 90) ? 'health' : null,
    ]);
    $this->releases->publish();
    $flanders = ['region' => 'flanders'];
    expect($this->releases->explore($flanders)['sample'])->toBe('50–99')
        ->and($this->releases->explore(['study' => 'health'])['available'])->toBeTrue()
        ->and($this->releases->explore($flanders + ['study' => 'health'])['available'])->toBeFalse()
        ->and($this->releases->explore($flanders + ['role' => 'production_worker'])['available'])->toBeFalse()
        ->and($this->releases->explore($flanders + ['role' => 'process_operator'])['available'])->toBeTrue();
});

it('protects a small exact-year complement without losing a safe comparison or a second degree', function () {
    Synthetic::employees(100, fn ($i) => [
        'role' => $i < 70 ? 'process_operator' : 'production_worker',
        'experience' => '25_29', 'age' => '45_54', 'age_years' => 47,
        'experience_years' => $i < 95 ? 25 : 26,
        'education' => $i < 95 ? 'bachelor' : 'master',
        'study' => $i < 95 ? 'computing' : 'business',
        'additional_degrees' => $i >= 70 && $i < 95 ? [['education' => 'master', 'study' => 'business']] : [],
    ]);
    $this->releases->publish();
    $exact = ['experience_years' => 'y25'];
    $bachelor = ['education' => 'bachelor'];
    $master = ['education' => 'master', 'study' => 'business'];
    $other = ['role' => 'production_worker'];
    expect($this->releases->explore($exact)['sample'])->toBe('50–99')
        ->and($this->releases->explore($exact + $other)['available'])->toBeFalse()
        ->and($this->releases->explore(['experience_years' => 'y26'])['available'])->toBeFalse()
        ->and($this->releases->explore($bachelor)['sample'])->toBe('50–99')
        ->and($this->releases->explore($bachelor + $other)['available'])->toBeFalse()
        ->and($this->releases->explore($master + $other)['sample'])->toBe('20–49')
        ->and($this->releases->explore($master + $exact)['available'])->toBeFalse();
});

it('does not release an exact year after most of its members have to be protected', function () {
    Synthetic::employees(80, fn ($i) => [
        'role' => $i < 30 ? 'process_operator' : 'production_worker',
        'experience' => '25_29', 'experience_years' => $i === 79 ? 26 : 25,
        'age' => '45_54', 'age_years' => 47,
    ]);
    $this->releases->publish();
    expect($this->releases->explore(['experience_years' => 'y25'])['available'])->toBeFalse()
        ->and($this->releases->explore(['experience' => '25_29'])['sample'])->toBe('50–99');
});
