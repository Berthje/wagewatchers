<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Entries\Validation\LegacyPayrollGaps;
use App\Domain\Legacy\Conventions;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyFailure;
use App\Domain\Legacy\LegacyMapper;
use App\Domain\Legacy\ManifestFiles;
use App\Domain\Legacy\SourceReader;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;

beforeEach(function () {
    $this->fixture = new LegacyFixture;
});
afterEach(function () {
    $this->fixture->close();
});

it('recognizes the normalized manual marker only with independent clean provenance and verified version evidence', function () {
    $this->fixture->salary(['source' => "  MAnual\tSuBmission "]);
    $env = LegacyEnvironment::configured(false);
    $snapshot = (new SourceReader)->read($env);
    $mapper = new LegacyMapper($env, new Conventions(LegacyFixture::POLICY, LegacyFixture::CUTOFF),
        $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    $row = $snapshot->parents[1];
    expect($mapper->map($row, false)->disposition)->toBe('imported');
    foreach ([
        [['source' => 'Manual submission via partner'], 'provenance_conflict'],
        [['source' => 'Manual submission', 'isManualEntry' => null], 'provenance_conflict'],
        [['isManualEntry' => false], 'non_manual'],
        [['url_present' => true], 'provenance_conflict'],
        [['external_activity' => true], 'provenance_conflict'],
        [['entryVersion' => 999], 'unverified_version'],
        [['reviewStatus' => 'PENDING'], 'historical_visibility'],
    ] as [$changes, $reason]) {
        $candidate = $mapper->map($changes + $row, false);
        expect($candidate->disposition)->not->toBe('imported')
            ->and(array_column($candidate->issues, 'reason'))->toContain($reason);
    }
});

it('requires each missing detail to have its own explicit reviewed version flag', function () {
    $this->fixture->salary();
    $env = LegacyEnvironment::configured(false);
    $snapshot = (new SourceReader)->read($env);
    $row = $snapshot->parents[1];
    $unmapped = ['jobTitle' => 'Synthetic title that must stay private'] + $row;
    foreach ([
        [[], false, false],
        [['allow_unknown_norm' => false, 'allow_unmatched_role' => false], false, false],
        [['allow_unknown_norm' => true], true, false],
        [['allow_unmatched_role' => true], false, true],
        [['allow_unknown_norm' => true, 'allow_unmatched_role' => true], true, true],
    ] as [$flags, $normAllowed, $roleAllowed]) {
        $policy = ['versions' => [2 => $flags + LegacyFixture::VERSION]] + LegacyFixture::POLICY;
        $mapper = new LegacyMapper($env, new Conventions($policy, LegacyFixture::CUTOFF),
            $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
        $norm = $mapper->map(['id' => 2] + $row, false);
        $role = $mapper->map($unmapped, false);
        $both = $mapper->map(['id' => 2] + $unmapped, false);
        expect($norm->disposition)->toBe($normAllowed ? 'imported' : 'held')
            ->and($role->disposition)->toBe($roleAllowed ? 'imported' : 'held')
            ->and($both->disposition)->toBe($normAllowed && $roleAllowed ? 'imported' : 'held')
            ->and($norm->payrollGaps)->toBe($normAllowed ? LegacyPayrollGaps::Norm : null)
            ->and($role->payrollGaps)->toBe($roleAllowed ? LegacyPayrollGaps::Role : null)
            ->and($both->payrollGaps)->toBe($normAllowed && $roleAllowed ? LegacyPayrollGaps::Both : null)
            ->and(json_encode([$role, $both], JSON_THROW_ON_ERROR))->not->toContain($unmapped['jobTitle'], 'raw_title');
    }
    foreach (['allow_unknown_norm', 'allow_unmatched_role'] as $name) {
        foreach ([['versions' => [2 => [$name => 'true'] + LegacyFixture::VERSION]], ['rows' => [1 => [$name => true]]], [$name => true]] as $invalid) {
            expect(fn () => new Conventions($invalid, LegacyFixture::CUTOFF))->toThrow(LegacyFailure::class);
        }
    }
});

it('holds uncertain units and employment relationships despite both reviewed flags', function () {
    $this->fixture->salary();
    $env = LegacyEnvironment::configured(false);
    $snapshot = (new SourceReader)->read($env);
    $row = ['jobTitle' => 'Synthetic unmatched pay title'] + $snapshot->parents[1];
    $base = ['allow_unknown_norm' => true, 'allow_unmatched_role' => true] + LegacyFixture::VERSION;
    foreach ([
        [[], array_diff_key($base, ['gross_period' => true])],
        [[], array_diff_key($base, ['gross_basis' => true])],
        [[], ['gross_period' => 'year'] + $base],
        [[], ['gross_period' => 'four_weeks'] + $base],
        [[], ['weekly_hours' => false] + $base],
        [['officialHours' => null], $base],
        [['entryVersion' => null], $base],
        [['entryVersion' => 3], $base],
        [['workerType' => null, 'contractType' => null], ['untyped_employee' => true] + $base],
        [['workerType' => 'phdResearcher', 'contractType' => null], $base],
        [['workerType' => 'intern'], $base],
        [['workerType' => 'freelancer'], $base],
        [['grossSalary' => null, 'salaryBasis' => 'net'], ['net_basis' => 'salary_only'] + $base],
        [['grossSalary' => null, 'hourlyRate' => '23'], $base],
        [['fixedGrossSalary' => '3500', 'variableGrossSalary' => '600'], ['gross_basis' => 'fixed_plus_variable'] + $base],
        [['workerType' => 'phdResearcher', 'grossSalary' => null, 'netSalary' => null, 'bursaryAmount' => '2000'], $base],
    ] as [$changes, $version]) {
        $policy = ['versions' => [2 => $version]];
        $mapper = new LegacyMapper($env, new Conventions($policy, LegacyFixture::CUTOFF),
            $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
        $candidate = $mapper->map($changes + $row, false);
        expect($candidate->disposition)->toBe('held')
            ->and($candidate->preview)->toBeNull()
            ->and($candidate->payrollGaps)->toBeNull();
    }

    $policy = ['versions' => [2 => $base], 'rows' => [1 => ['full_time_hours' => '0']]];
    $mapper = new LegacyMapper($env, new Conventions($policy, LegacyFixture::CUTOFF),
        $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
    expect($mapper->map($row, false)->disposition)->toBe('quarantined');
});

it('reconciles all four payroll shapes without manufacturing FTE, a role, a band or private text', function () {
    $fixture = $this->fixture;
    $version = ['allow_unknown_norm' => true, 'allow_unmatched_role' => true] + LegacyFixture::VERSION;
    $fixture->policy(['versions' => [2 => $version], 'rows' => [
        1 => ['full_time_hours' => '39'], 2 => ['full_time_hours' => '39'],
    ]]);
    foreach (range(1, 5) as $id) {
        $fixture->salary([
            'id' => $id,
            'entryVersion' => $id === 5 ? 7 : 2,
            'source' => 'Manual submission',
            'officialHours' => '19.5',
            'jobTitle' => match ($id) {
                2 => 'Fictional employer and raw title sentinel',
                4 => null,
                default => 'Procesoperator',
            },
        ]);
    }

    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'verified.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $env = LegacyEnvironment::configured(false);
    $document = (new ManifestFiles($env))->read('verified.json');
    $manifest = $document['manifest'];
    expect($manifest['parents']['imported'])->toBe(4)
        ->and($manifest['parents']['held'])->toBe(1)
        ->and($manifest['reasons']['unverified_version'])->toBe(1)
        ->and($manifest['reasons']['role_unmatched'])->toBe(2)
        ->and($manifest['reasons']['full_time_norm_unknown'])->toBe(2)
        ->and($manifest['eligibility'])->toMatchArray(['classified' => 2, 'comparable' => 4, 'unknown_norm' => 2, 'unmatched_role' => 2, 'published' => 0])
        ->and($manifest['parity']['BE|employee|2026|wage_month|EUR']['matched'])->toBe(4)
        ->and(json_encode($document))->not->toContain('raw title sentinel');
    $this->assertDatabaseCount('observations', 0);
    $apply = ['--apply' => true, '--manifest' => 'verified.json'];
    $this->artisan($command, $apply)->assertSuccessful();
    $this->assertDatabaseCount('metric_facts', 10);
    $this->assertDatabaseCount('derived_amounts', 10);
    $this->assertDatabaseCount('entry_private_details', 0);
    $this->assertDatabaseCount('publication_batches', 0);
    $this->assertDatabaseCount('entry_grants', 0);
    $service = new EntryService;
    foreach (range(1, 4) as $id) {
        $origin = DB::table('legacy_origins')->where('source_key', $env->sourceKey('SalaryEntry', $id))->first();
        $entry = $service->history($origin->series_id)[0];
        $facts = DB::table('metric_facts')->where('revision_id', $origin->revision_id)->get();
        $expectedRole = $id % 2 === 0 ? 'other' : 'process_operator';
        expect($entry['input']['role'])->toBe($expectedRole)
            ->and($entry['input']['weekly_hours'])->toBe('19.50')
            ->and($entry['input'])->not->toHaveKey('raw_title')
            ->and($entry['metrics']['gross_month'])->toBe('4000.00')
            ->and($entry['metrics']['gross_year'])->toBe('48000.00')
            ->and($facts->pluck('role')->unique()->all())->toBe([$expectedRole])
            ->and($facts->pluck('source')->unique()->all())->toBe(['legacy'])
            ->and($facts->pluck('hours_band')->unique()->all())->toBe([$id <= 2 ? 'part_time' : null])
            ->and(json_encode([$entry, $facts]))->not->toContain('raw title sentinel');
        if ($id <= 2) {
            expect($entry['input']['full_time_hours'])->toBe('39.00')
                ->and($entry['metrics']['gross_fte_month'])->toBe('8000.00');
        } else {
            expect($entry['input'])->not->toHaveKey('full_time_hours')
                ->and($entry['metrics'])->not->toHaveKey('gross_fte_month');
            $this->assertDatabaseHas('employee_pay', ['revision_id' => $origin->revision_id, 'full_time_hours' => null]);
        }
    }
    expect(json_encode(DB::table('legacy_issues')->get()))->not->toContain('raw title sentinel');

    // Even direct SQL edits cannot silently fill the unknown dimensions.
    foreach ([
        fn () => DB::table('metric_facts')->where('revision_id', $origin->revision_id)->update(['hours_band' => 'full_time']),
        fn () => DB::table('derived_amounts')->insert([
            'revision_id' => $origin->revision_id, 'metric' => 'gross_fte_month', 'position' => 4, 'amount' => '4000.00',
        ]),
        fn () => DB::table('employee_pay')->where('revision_id', $origin->revision_id)->update(['period' => 'year']),
        fn () => DB::table('employee_pay')->where('revision_id', $origin->revision_id)->update(['full_time_hours' => '19.5']),
    ] as $change) {
        try {
            DB::transaction(function () use ($change) {
                $change();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Invalid legacy payroll projection was accepted.');
        } catch (QueryException $error) {
            expect($error->getCode())->toBe('23514');
        }
    }
    $this->artisan($command, ['--reconcile' => true, '--run' => $document['run']])->assertSuccessful();
    $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":0')->assertSuccessful();
    $this->artisan($command, ['--rollback' => true, '--run' => $document['run']])->assertSuccessful();
    $this->assertDatabaseCount('entry_series', 0);
    $this->assertDatabaseCount('legacy_origins', 0);
    $this->assertDatabaseCount('metric_facts', 0);
});
