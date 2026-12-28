<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\ManifestFiles;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;

beforeEach(function () {
    $this->fixture = new LegacyFixture;
});
afterEach(function () {
    $this->fixture->close();
});

it('inventories, dry-runs, verifies, imports once, reconciles and undoes only the untouched shadow', function () {
    $fixture = $this->fixture;
    $fixture->salary(['ownerToken' => 'private-token-sentinel', 'editableUntil' => '2026-12-01', 'hasCompanyCar' => true]);
    $fixture->salary(['id' => 2, 'isManualEntry' => false]);
    $fixture->salary(['id' => 3, 'sourceUrl' => 'private-address-sentinel']);
    $fixture->salary(['id' => 4, 'age' => 500]);
    $fixture->salary(['id' => 5]);
    $policy = LegacyFixture::POLICY;
    $policy['rows'][4] = ['full_time_hours' => '36'];
    $policy['rows'][5] = ['suppressed' => true];
    $fixture->policy($policy);
    $fixture->source->table('EntryBenefit')->insert([
        'id' => 1, 'salaryEntryId' => 88, 'benefitKey' => 'unknown-sentinel',
        'valueText' => 'private-value-sentinel', 'createdAt' => '2026-02-01',
    ]);

    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command, ['--inventory' => true, '--manifest' => 'inventory.json'])->assertSuccessful();
    $options = ['--dry-run' => true, '--as-of' => LegacyFixture::CUTOFF, '--manifest' => 'approved.json'];
    $this->artisan($command, $options)->assertSuccessful();
    $this->artisan($command, $options)->assertSuccessful();

    $files = new ManifestFiles(LegacyEnvironment::configured(false));
    $approved = $files->read('approved.json');
    $run = $approved['run'];
    expect($approved['manifest']['parents'])->toEqual(['imported' => 1, 'excluded' => 1, 'held' => 1, 'quarantined' => 1, 'suppressed' => 1])
        ->and($approved['manifest']['children']['held'])->toBe(1)
        ->and($approved['manifest']['ownership']['exchangeable'])->toBe(0)
        ->and($approved['manifest']['ownership']['unverified'])->toBe(1)
        ->and(json_encode($approved))->not->toContain('-sentinel')
        ->and(fileperms($fixture->directory.'/approved.json') & 0777)->toBe(0600);

    foreach (['entry_series', 'legacy_runs', 'legacy_origins', 'legacy_issues', 'legacy_children',
        'legacy_checkpoints', 'legacy_suppressions', 'publication_batches', 'recovery_keys'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }

    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":5')->assertSuccessful();
    $this->assertDatabaseCount('entry_series', 1);
    $this->assertDatabaseCount('legacy_origins', 5);
    $this->assertDatabaseCount('legacy_suppressions', 1);
    $this->assertDatabaseCount('legacy_children', 1);
    $this->assertDatabaseCount('legacy_checkpoints', 2);
    $this->assertDatabaseHas('observations', ['source' => 'legacy', 'submitted_at' => '2026-03-15 16:00:01.123456+00']);
    $this->assertDatabaseHas('metric_facts', ['metric' => 'gross_month', 'amount' => '4000', 'source' => 'legacy']);
    $this->assertDatabaseMissing('metric_facts', ['metric' => 'net_month']);
    $this->assertDatabaseCount('entry_grants', 0);
    $this->assertDatabaseCount('recovery_keys', 0);
    $this->assertDatabaseCount('publication_batches', 0);
    $this->assertDatabaseCount('entry_private_details', 0);
    $this->assertDatabaseCount('entry_private_context', 0);
    $series = DB::table('entry_series')->value('id');
    $history = (new EntryService)->history($series);

    $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":0')->assertSuccessful();
    $this->artisan($command, ['--reconcile' => true, '--run' => $run])->expectsOutputToContain('"verified":true')->assertSuccessful();
    $this->artisan($command, ['--reconcile' => true, '--run' => $run])->assertSuccessful();
    expect((new EntryService)->history($series))->toBe($history);
    $this->assertDatabaseCount('revisions', 1);

    $this->artisan($command, ['--rollback' => true, '--run' => $run])->expectsOutputToContain('"removed":1')->assertSuccessful();
    $this->assertDatabaseCount('entry_series', 0);
    $this->assertDatabaseCount('metric_facts', 0);
    $this->assertDatabaseCount('legacy_origins', 0);
    $this->assertDatabaseCount('legacy_suppressions', 1);
    $this->assertDatabaseHas('legacy_runs', ['status' => 'rolled_back']);
    $this->assertDatabaseCount('publication_batches', 0);
    expect($fixture->source->table('SalaryEntry')->count())->toBe(5);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('requires explicit mode, reviewed file, isolated target and opt-in for every mutation', function () {
    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command)->expectsOutputToContain('select_exactly_one_mode')->assertFailed();
    $this->artisan($command, ['--dry-run' => true, '--apply' => true])->assertFailed();
    $this->artisan($command, ['--apply' => true])->expectsOutputToContain('invalid_options')->assertFailed();
    $this->artisan($command, ['--rollback' => true])->assertFailed();
    $this->artisan($command, ['--dry-run' => true, '--manifest' => '../outside.json'])->assertFailed();
    $this->artisan($command, ['--dry-run' => true, '--as-of' => '2026-02-31T12:00:00Z'])->assertFailed();

    foreach ([
        ['legacy.enabled', false, 'disabled'],
        ['legacy.allow_shadow_writes', false, 'shadow_writes_disabled'],
        ['legacy.namespace', '', 'namespace_required'],
        ['legacy.manifest_key', 'short', 'manifest_key_required'],
        ['legacy.shadow_database', 'ww_demo', 'shadow_name_required'],
        ['legacy.shadow_database', 'wagewatchers', 'shadow_name_required'],
        ['legacy.shadow_database', 'ww_shadow_different', 'shadow_mismatch'],
        ['app.preview', true, 'isolated_environment_required'],
    ] as [$key, $value, $expected]) {
        $prior = config($key);
        config([$key => $value]);
        $this->artisan($command, ['--apply' => true, '--manifest' => 'approved.json'])->expectsOutputToContain($expected)->assertFailed();
        config([$key => $prior]);
    }

    $this->assertDatabaseCount('legacy_runs', 0);
});

it('stops before mutation on changed source data, altered policies, schema drift or a forged manifest', function () {
    $fixture = $this->fixture;
    $fixture->salary();
    $command = 'wagewatchers:migrate-legacy';
    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $path = $fixture->directory.'/approved.json';
    $original = file_get_contents($path);
    $fake = json_decode($original, true, flags: JSON_THROW_ON_ERROR);
    $fake['manifest']['parents']['imported'] = 9999;
    file_put_contents($path, json_encode($fake, JSON_THROW_ON_ERROR));
    $this->artisan($command, $apply)->expectsOutputToContain('invalid_manifest')->assertFailed();
    file_put_contents($path, $original);

    $fixture->source->table('SalaryEntry')->where('id', 1)->update(['grossSalary' => '4001']);
    $this->artisan($command, $apply)->expectsOutputToContain('source_digest_drift')->assertFailed();
    $fixture->source->table('SalaryEntry')->where('id', 1)->update(['grossSalary' => '4000']);
    $fixture->policy(['rows' => [1 => ['full_time_hours' => '40']]] + LegacyFixture::POLICY);
    $this->artisan($command, $apply)->expectsOutputToContain('policy_digest_drift')->assertFailed();
    $fixture->policy(LegacyFixture::POLICY);
    $fixture->source->statement('ALTER TABLE "SalaryEntry" ADD COLUMN unreviewed_column text');
    $this->artisan($command, $apply)->expectsOutputToContain('schema_drift')->assertFailed();
    $this->assertDatabaseCount('legacy_runs', 0);
    $this->assertDatabaseCount('entry_series', 0);
});

it('refuses a concurrent target writer and succeeds after it leaves', function () {
    $this->fixture->salary();
    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $writer = DB::build(['name' => 'ww_competing_writer'] + DB::connection()->getConfig());
    expect($writer->selectOne('SELECT pg_backend_pid() AS pid')->pid)->not->toBe(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid);
    $writer->beginTransaction();
    try {
        $writer->statement('LOCK TABLE entry_series IN ROW EXCLUSIVE MODE NOWAIT');
        $this->artisan($command, $apply)->expectsOutputToContain('protected_operation_failed')->assertFailed();
        $this->assertDatabaseCount('entry_series', 0);
        $this->assertDatabaseCount('legacy_runs', 0);
    } finally {
        $writer->rollBack();
        $writer->disconnect();
    }

    $this->artisan($command, $apply)->assertSuccessful();
    $this->assertDatabaseCount('entry_series', 1);
});

it('observes an exclusive advisory lock across migration batches', function () {
    $fixture = $this->fixture;
    $fixture->salary();
    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $fixture->source->selectOne('SELECT pg_advisory_lock(20261228, 400)');
    try {
        $this->artisan($command, ['--apply' => true, '--manifest' => 'approved.json'])->expectsOutputToContain('competing_run')->assertFailed();
        $this->assertDatabaseCount('legacy_runs', 0);
    } finally {
        $fixture->source->selectOne('SELECT pg_advisory_unlock(20261228, 400)');
    }
});

it('abandons a failed batch including its salary, then resumes from the last successful parent boundary', function () {
    $fixture = $this->fixture;
    $fixture->salary();
    $fixture->source->statement(<<<'SQL'
        INSERT INTO "SalaryEntry" ("id","isManualEntry","createdAt")
            SELECT i,false,'2026-03-15' FROM generate_series(2,200) i
        SQL);
    $fixture->salary(['id' => 201]);
    $fixture->source->table('EntryBenefit')->insert([
        'id' => 1, 'salaryEntryId' => 201, 'benefitKey' => 'unknown-sentinel',
        'valueText' => 'private-value-sentinel', 'createdAt' => '2026-03-16',
    ]);
    $policy = LegacyFixture::POLICY;
    $policy['rows'][201] = ['full_time_hours' => '38'];
    $fixture->policy($policy);
    $command = 'wagewatchers:migrate-legacy';
    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();

    DB::statement('ALTER TABLE legacy_children ADD CONSTRAINT synthetic_failure CHECK (false)');
    $this->artisan($command, $apply)->expectsOutputToContain('protected_operation_failed')->assertFailed();
    $this->assertDatabaseHas('legacy_runs', ['status' => 'loading']);
    $this->assertDatabaseCount('entry_series', 1);
    $this->assertDatabaseCount('legacy_origins', 200);
    $this->assertDatabaseCount('legacy_checkpoints', 1);
    $this->assertDatabaseCount('legacy_children', 0);
    $original = DB::table('entry_series')->value('id');

    DB::statement('ALTER TABLE legacy_children DROP CONSTRAINT synthetic_failure');
    $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":1')->assertSuccessful();
    $this->assertDatabaseHas('legacy_runs', ['status' => 'complete']);
    $this->assertDatabaseCount('entry_series', 2);
    $this->assertDatabaseHas('entry_series', ['id' => $original]);
    $this->assertDatabaseCount('legacy_origins', 201);
    $this->assertDatabaseCount('legacy_checkpoints', 2);
    $this->assertDatabaseCount('legacy_children', 1);
});

it('refuses to delete an altered, edited or newly authored shadow', function (string $mutation) {
    $fixture = $this->fixture;
    $fixture->salary();
    $command = 'wagewatchers:migrate-legacy';
    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $this->artisan($command, $apply)->assertSuccessful();
    $run = DB::table('legacy_runs')->value('id');
    $service = new EntryService;
    $series = DB::table('entry_series')->value('id');
    $entry = $service->history($series)[0];

    match ($mutation) {
        'profile' => DB::table('entry_profiles')->update(['sector' => 'government']),
        'private context' => DB::table('entry_private_context')->insert([
            'revision_id' => $entry['revision_id'], 'track' => $entry['input']['track'], 'work_life' => 3,
        ]),
        'correction' => $service->save(['gross' => '4250'] + $entry['input'], 'website', $series, $entry['observation_id'], 1),
        'new' => $service->save($entry['input']),
    };

    $this->artisan($command, $apply)->assertFailed();
    $this->artisan($command, ['--reconcile' => true, '--run' => $run])->assertFailed();
    $this->artisan($command, ['--rollback' => true, '--run' => $run])->assertFailed();
    $this->assertDatabaseCount('entry_series', $mutation === 'new' ? 2 : 1);
    $this->assertDatabaseHas('legacy_runs', ['status' => 'complete']);
    $this->assertDatabaseCount('legacy_origins', 1);
})->with(['profile', 'private context', 'correction', 'new']);

it('never revives a deleted imported salary, even from its original signed snapshot', function () {
    $fixture = $this->fixture;
    $fixture->salary();
    $command = 'wagewatchers:migrate-legacy';
    $apply = ['--apply' => true, '--manifest' => 'approved.json'];
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $this->artisan($command, $apply)->assertSuccessful();

    $series = DB::table('entry_series')->value('id');
    (new EntryService)->deleteSeries($series);
    $this->assertDatabaseHas('legacy_suppressions', ['reason' => 'erased']);
    $this->assertDatabaseHas('legacy_origins', ['series_id' => null, 'observation_id' => null, 'revision_id' => null]);
    $this->artisan($command, $apply)->expectsOutputToContain('business_digest_drift')->assertFailed();
    $this->assertDatabaseCount('entry_series', 0);
    $this->assertDatabaseCount('metric_facts', 0);
});

it('reports new, missing and changed source rows without silently replacing a generation', function () {
    $fixture = $this->fixture;
    $fixture->salary();
    $fixture->salary(['id' => 2, 'isManualEntry' => false]);
    $command = 'wagewatchers:migrate-legacy';
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'approved.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
    $this->artisan($command, ['--apply' => true, '--manifest' => 'approved.json'])->assertSuccessful();

    $fixture->source->table('SalaryEntry')->where('id', 1)->update(['grossSalary' => '4900']);
    $fixture->source->table('SalaryEntry')->where('id', 2)->delete();
    $fixture->salary(['id' => 3]);
    $this->artisan($command, ['--dry-run' => true, '--manifest' => 'changed.json', '--as-of' => LegacyFixture::CUTOFF])
        ->expectsOutputToContain('"added":1,"unchanged":0,"source_changed":1,"mapping_changed":0,"missing":1')->assertSuccessful();
    $this->artisan($command, ['--apply' => true, '--manifest' => 'changed.json'])->expectsOutputToContain('different_shadow_generation')->assertFailed();
    $this->assertDatabaseHas('metric_facts', ['metric' => 'gross_month', 'amount' => '4000.00']);
    config(['legacy.manifest_key' => random_bytes(32)]);
    $this->artisan($command, ['--dry-run' => true])->expectsOutputToContain('origin_namespace_or_key_changed')->assertFailed();
});
