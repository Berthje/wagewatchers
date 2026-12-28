<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\ManifestFiles;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;

beforeEach(function () {
    $this->fixture = new LegacyFixture;
    $version = [
        'require_salary_review' => true,
        'untyped_employee' => true,
        'allow_unknown_norm' => true,
        'allow_unmatched_role' => true,
    ] + LegacyFixture::VERSION;

    // First three rows cover both gaps, an unknown title only, and an unknown norm only.
    $rows = [
        1 => ['jobTitle' => null],
        2 => ['jobTitle' => 'Unlisted synthetic role'],
        3 => [],
        4 => [],
        5 => [],
        6 => ['dayRate' => '500'],
        7 => ['clientDayBudget' => '550'],
        8 => ['agencyCutPercent' => '10'],
        9 => ['virtualGrossSalary' => '5000'],
        10 => ['hourlyRate' => '25', 'grossSalary' => null],
        11 => ['workerType' => 'freelancer'],
        12 => ['officialHours' => null],
    ];
    $evidence = array_fill_keys(array_keys($rows), ['payroll_context' => 'salary']);
    $evidence[2]['full_time_hours'] = '40';
    unset($evidence[4]);
    $evidence[5]['payroll_context'] = 'employer_unresolved';
    $this->fixture->policy(['versions' => [2 => $version], 'rows' => $evidence]);
    foreach ($rows as $id => $overrides) {
        $this->fixture->salary($overrides + ['id' => $id, 'workerType' => null, 'contractType' => null]);
    }

    $this->command = 'wagewatchers:migrate-legacy';
    $this->artisan($this->command, [
        '--dry-run' => true, '--manifest' => 'context.json', '--as-of' => LegacyFixture::CUTOFF,
    ])->assertSuccessful();
    $env = LegacyEnvironment::configured(false);
    $this->document = (new ManifestFiles($env))->read('context.json');
    $this->artisan($this->command, ['--apply' => true, '--manifest' => 'context.json'])->assertSuccessful();
    $this->originFor = fn (int $id) => DB::table('legacy_origins')
        ->where('source_key', $env->sourceKey('SalaryEntry', $id))->firstOrFail();
});
afterEach(function () {
    $this->fixture->close();
});

it('imports reviewed untyped monthly payroll with separate evidence for each gap and holds conflicts', function () {
    $manifest = $this->document['manifest'];
    expect($manifest['parents'])->toMatchArray(['imported' => 3, 'held' => 9])
        ->and($manifest['reasons'])->toMatchArray([
            'payroll_context_reviewed' => 3, 'role_unmatched' => 2, 'full_time_norm_unknown' => 2,
            'payroll_context_unreviewed' => 1, 'employer_unresolved' => 1,
        ]);
    foreach ([1, 2, 3] as $id) {
        $origin = ($this->originFor)($id);
        expect($origin->classification)->toBe('inferred')
            ->and($origin->disposition)->toBe('imported');
        $this->assertDatabaseHas('legacy_issues', [
            'run_id' => $origin->run_id, 'batch' => $origin->batch, 'source_key' => $origin->source_key,
            'source_table' => 'SalaryEntry', 'field' => 'workerType', 'reason' => 'payroll_context_reviewed',
            'severity' => 'review', 'disposition' => 'imported',
        ]);
        $this->assertDatabaseHas('employee_pay', [
            'revision_id' => $origin->revision_id, 'track' => 'employee', 'period' => 'month',
            'gross' => '4000', 'weekly_hours' => '38', 'full_time_hours' => $id === 2 ? '40' : null,
        ]);
        $facts = DB::table('metric_facts')->where('revision_id', $origin->revision_id)->get();
        expect($facts->pluck('hours_band')->unique()->all())->toBe([$id === 2 ? 'part_time' : null])
            ->and($facts->pluck('role')->unique()->all())->toBe([$id === 3 ? 'process_operator' : 'other'])
            ->and($facts->contains('metric', 'gross_fte_month'))->toBe($id === 2);
    }
    foreach (range(4, 12) as $id) {
        $origin = ($this->originFor)($id);
        expect($origin->disposition)->toBe('held')->and($origin->revision_id)->toBeNull();
    }
    $this->assertDatabaseCount('observations', 3);
    $this->assertDatabaseCount('entry_private_details', 0);
    $this->artisan($this->command, ['--reconcile' => true, '--run' => $this->document['run']])->assertSuccessful();
    $this->artisan($this->command, ['--rollback' => true, '--run' => $this->document['run']])->assertSuccessful();
    $this->assertDatabaseCount('observations', 0);
    $this->assertDatabaseCount('legacy_issues', 0);
});

it('rejects missing or out-of-scope context evidence even when the version-based classification is present', function () {
    $origin = ($this->originFor)(1);
    $review = fn () => DB::table('legacy_issues')->where('source_key', $origin->source_key)
        ->where('reason', 'payroll_context_reviewed');
    $this->assertDatabaseHas('legacy_issues', [
        'source_key' => $origin->source_key, 'reason' => 'version_based_employee', 'severity' => 'info',
    ]);

    // Each alternate run and batch has a valid FK. Only the provenance predicate should reject it.
    $otherRun = str_repeat('f', 64);
    $checkpoint = (array) DB::table('legacy_checkpoints')->firstOrFail();
    DB::table('legacy_runs')->insert(['id' => $otherRun, 'status' => 'rolled_back'] + (array) DB::table('legacy_runs')->firstOrFail());
    DB::table('legacy_checkpoints')->insert(['run_id' => $otherRun] + $checkpoint);
    DB::table('legacy_checkpoints')->insert(['batch' => 2] + $checkpoint);

    foreach ([
        'run_id' => $otherRun, 'batch' => 2, 'source_key' => str_repeat('a', 64),
        'source_table' => 'EntryBenefit', 'disposition' => 'held', 'severity' => 'info',
        'field' => 'contractType', 'reason' => 'other_review',
    ] as $column => $value) {
        rejectPartialPayrollChange($origin, fn () => $review()->update([$column => $value]));
    }
    foreach (['payroll_context_reviewed', 'role_unmatched', 'full_time_norm_unknown'] as $required) {
        rejectPartialPayrollChange($origin, fn () => DB::table('legacy_issues')
            ->where('source_key', $origin->source_key)->where('reason', $required)->delete());
    }
});

it('rejects business amounts and non-monthly gross even with exact review evidence', function () {
    $origin = ($this->originFor)(2);
    foreach (['annual_revenue', 'day_rate', 'hour_rate'] as $metric) {
        rejectPartialPayrollChange($origin, fn () => DB::table('derived_amounts')->insert([
            'revision_id' => $origin->revision_id, 'metric' => $metric, 'position' => 15, 'amount' => '500',
        ]));
    }
    rejectPartialPayrollChange($origin, fn () => DB::table('entry_breakdowns')->where('revision_id', $origin->revision_id)
        ->update(['revenue_scenario' => '30000']));
    rejectPartialPayrollChange($origin, fn () => DB::table('employee_pay')->where('revision_id', $origin->revision_id)
        ->update(['period' => 'year']), 'Invalid partial legacy payroll');
});

it('restores the original eligibility check on rollback without detaching deferred triggers', function () {
    $origin = ($this->originFor)(1);
    $migration = require database_path('migrations/2026_12_28_090000_recognize_reviewed_payroll_context.php');
    $migration->down();
    rejectPartialPayrollChange($origin, fn () => null);
    $migration->up();
    DB::update('UPDATE employee_pay SET weekly_hours = weekly_hours WHERE revision_id = ?', [$origin->revision_id]);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    $this->assertDatabaseCount('employee_pay', 3);
});

function rejectPartialPayrollChange(object $origin, Closure $mutate, string $reason = 'Missing partial payroll provenance'): void
{
    try {
        DB::transaction(function () use ($origin, $mutate) {
            $mutate();
            // The import checks evidence on deferred payroll writes at the end of each batch.
            DB::update('UPDATE employee_pay SET weekly_hours = weekly_hours WHERE revision_id = ?', [$origin->revision_id]);
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        });
        test()->fail('Invalid partial payroll accepted.');
    } catch (QueryException $error) {
        expect($error->getCode())->toBe('23514')->and($error->getMessage())->toContain($reason);
    }
}
