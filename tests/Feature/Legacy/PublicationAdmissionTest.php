<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\ManifestFiles;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $this->fixture = new LegacyFixture;
});
afterEach(function () {
    $this->fixture->close();
});

it('publishes ordinary salary cohorts only after both an actual review and a completed run admission', function () {
    $version = [
        'require_salary_review' => true, 'untyped_employee' => true,
        'allow_unknown_norm' => true, 'allow_unmatched_role' => true,
    ] + LegacyFixture::VERSION;
    $evidence = [];
    foreach (range(1, 84) as $id) {
        $evidence[$id] = ['payroll_context' => $id > 80 ? 'relationship_conflict' : 'salary'];
        $this->fixture->salary([
            'id' => $id, 'workerType' => $id % 2 ? null : 'blueCollar',
            'jobTitle' => $id <= 40 ? 'Procesoperator' : 'Unlisted private role',
            'grossSalary' => (string) (2900 + ($id % 20) * 100),
            'extraNotes' => 'confidential sentinel',
        ]);
    }
    $this->fixture->policy(['versions' => [2 => $version], 'rows' => $evidence]);
    $cmd = 'wagewatchers:migrate-legacy';
    $this->artisan($cmd, [
        '--dry-run' => true, '--manifest' => 'admission.json', '--as-of' => LegacyFixture::CUTOFF,
    ])->assertSuccessful();
    $doc = (new ManifestFiles(LegacyEnvironment::configured(false)))->read('admission.json');
    $this->artisan($cmd, ['--apply' => true, '--manifest' => 'admission.json'])->assertSuccessful();
    $this->artisan($cmd, ['--reconcile' => true, '--run' => $doc['run']])->assertSuccessful();
    $this->assertDatabaseCount('publication_inputs', 0);
    $this->assertDatabaseCount('legacy_origins', 84);
    $this->assertDatabaseCount('observations', 80);
    $service = app(ReleaseService::class);
    $service->publish();
    expect($service->explore()['available'])->toBeFalse();
    DB::table('publication_admissions')->insert(['run_id' => $doc['run']]);
    $this->assertDatabaseCount('publication_inputs', 80);
    $this->assertDatabaseCount('entry_private_details', 0);
    $this->assertDatabaseCount('entry_grants', 0);
    $this->assertDatabaseCount('recovery_keys', 0);
    $service->publish();
    $report = $service->explore();
    $rows = $service->browse([]);
    expect($report['available'])->toBeTrue()
        ->and($report['sample'])->toBe('50–99')
        ->and($report['p50'])->toEqual(3850)
        ->and($rows)->toHaveKeys(['process_operator'])
        ->and($rows['process_operator']['sample'])->toBe('20–49')
        ->and($service->explore(['metric' => 'gross_year'])['p50'])->toEqual(46000)
        ->and($service->explore(['metric' => 'net_month'])['available'])->toBeFalse()
        ->and($service->explore(['metric' => 'gross_fte_month'])['available'])->toBeFalse()
        ->and($service->explore(['hours_band' => 'full_time'])['available'])->toBeFalse()
        ->and($service->explore(['hours_band' => 'part_time'])['available'])->toBeFalse()
        ->and($service->wrapped(2026)['available'])->toBeTrue()
        ->and(json_encode([$report, $rows]))->not->toContain('Unlisted', 'sentinel', 'legacy', 'source_key', 'inferred')
        ->and($report['options']['role'])->not->toContain('other')
        ->and($report['options']['family'])->not->toContain('other');

    Synthetic::employees(32, source: 'website');
    $this->assertDatabaseCount('publication_inputs', 112);
    $service->publish();
    expect($service->explore()['sample'])->toBe('100–249');

    $origin = DB::table('legacy_origins')->whereNotNull('series_id')->firstOrFail();
    app(EntryService::class)->deleteSeries($origin->series_id);
    $this->assertDatabaseCount('publication_inputs', 111);
    $this->assertDatabaseHas('legacy_suppressions', ['source_key' => $origin->source_key, 'reason' => 'erased']);
    expect($service->explore()['available'])->toBeFalse();
});

it('does not count missing evidence or a suppressed contribution on an admitted run', function () {
    $this->fixture->policy([
        'versions' => [2 => LegacyFixture::VERSION],
        'rows' => [1 => ['full_time_hours' => '38'], 2 => ['full_time_hours' => '38', 'payroll_context' => 'salary']],
    ]);
    $this->fixture->salary();
    $this->fixture->salary(['id' => 2]);
    $cmd = 'wagewatchers:migrate-legacy';
    $this->artisan($cmd, [
        '--dry-run' => true, '--manifest' => 'admission.json', '--as-of' => LegacyFixture::CUTOFF,
    ])->assertSuccessful();
    $env = LegacyEnvironment::configured(false);
    $doc = (new ManifestFiles($env))->read('admission.json');
    $this->artisan($cmd, ['--apply' => true, '--manifest' => 'admission.json'])->assertSuccessful();
    DB::table('publication_admissions')->insert(['run_id' => $doc['run']]);
    $this->assertDatabaseCount('observations', 2);
    $this->assertDatabaseCount('publication_inputs', 1);
    DB::table('legacy_suppressions')->insert(['source_key' => $env->sourceKey('SalaryEntry', 2), 'reason' => 'policy']);
    $this->assertDatabaseCount('publication_inputs', 0);
});
