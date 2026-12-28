<?php

declare(strict_types=1);

namespace Tests\Feature\Legacy;

use App\Domain\Legacy\Inventory;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Isolated temporary PostgreSQL schema. The command gets a second, read-only transaction. */
final class LegacyFixture
{
    public readonly Connection $source;

    public readonly string $directory;

    public const string CUTOFF = '2026-10-10T12:00:00Z';

    public const array EMPLOYEE = [
        'id' => 1, 'createdAt' => '2026-03-15 17:00:01.123456+01', 'country' => 'BE',
        'age' => 32, 'education' => 'Bachelor', 'workExperience' => 7, 'sector' => 'manufacturing',
        'employeeCount' => '50-249', 'jobTitle' => 'Procesoperator', 'officialHours' => '38',
        'currency' => 'EUR', 'grossSalary' => '4000', 'netSalary' => '3100',
        'netCompensation' => '100', 'source' => 'website', 'isManualEntry' => true,
        'reviewStatus' => 'APPROVED', 'entryVersion' => 2, 'workerType' => 'blueCollar',
        'salaryBasis' => 'both', 'locationGranularity' => 'city', 'workProvince' => 'Antwerpen', 'workCity' => 'Anvers',
    ];

    public const array VERSION = [
        'reviewed_on' => '2026-10-01', 'experience_years' => true, 'month_from_submission' => true,
        'gross_period' => 'month', 'gross_basis' => 'fixed', 'weekly_hours' => true,
        'net_basis' => 'unknown', 'hourly_wage' => true, 'award_basis' => 'paid', 'provider_ex_vat' => true,
        'meal_face' => true, 'eco_annual' => true, 'commute_one_way' => true,
    ];

    public const array POLICY = [
        'versions' => ['2' => self::VERSION],
        'rows' => ['1' => ['full_time_hours' => '38']],
        'benefits' => [],
    ];

    public function __construct()
    {
        $database = DB::connection()->getDatabaseName();
        if (! app()->runningUnitTests() || ! in_array($database, ['ww_legacy', 'ww_test'], true)) {
            throw new RuntimeException('An isolated test database is required.');
        }

        // Rolled-back fixtures can trigger PostgreSQL maintenance during a later
        // test. Wait for it here and keep it outside this test transaction. The
        // importer still takes its own NOWAIT fence against concurrent writes.
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Run the fixture inside a test transaction.');
        }
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE t record;
            BEGIN
              FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename LOOP
                EXECUTE format('LOCK TABLE %I.%I IN SHARE UPDATE EXCLUSIVE MODE', current_schema(), t.tablename);
              END LOOP;
            END $$;
            SQL);

        $this->directory = sys_get_temp_dir().'/ww-legacy-test-'.Str::random(20);
        mkdir($this->directory, 0700);
        config(['database.connections.legacy_fixture' => DB::connection()->getConfig()]);
        DB::purge('legacy_fixture');
        $this->source = DB::connection('legacy_fixture');
        foreach ((new Inventory)->columns as $name => $columns) {
            $fields = [];
            foreach ($columns as $field => $description) {
                $default = $description['declared_default'];
                $default = match (true) {
                    $default === '' => '',
                    $default === 'now' => ' DEFAULT now()',
                    str_starts_with($default, '"') => " DEFAULT '".trim($default, '"')."'",
                    default => ' DEFAULT '.$default,
                };
                $fields[] = '"'.$field.'" '.$description['type']
                    .($description['nullable'] === 'no' ? ' NOT NULL' : '').$default;
            }
            $this->source->statement('CREATE TEMPORARY TABLE "'.$name.'" ('.implode(',', $fields).')');
        }

        $schema = $this->source->selectOne('SELECT nspname FROM pg_namespace WHERE oid = pg_my_temp_schema()')->nspname;
        config([
            'legacy.enabled' => true,
            'legacy.allow_shadow_writes' => true,
            'legacy.namespace' => 'synthetic_fixture',
            'legacy.fixture_connection' => 'legacy_fixture',
            'legacy.source_schema' => $schema,
            'legacy.shadow_database' => $database,
            'legacy.manifest_key' => random_bytes(32),
            'legacy.directory' => $this->directory,
            'legacy.policy_file' => 'conventions.json',
        ]);
        $this->policy(self::POLICY);
    }

    public function salary(array $overrides = []): void
    {
        $this->source->table('SalaryEntry')->insert($overrides + self::EMPLOYEE);
    }

    public function policy(array $policy): void
    {
        file_put_contents($this->directory.'/conventions.json', json_encode($policy, JSON_THROW_ON_ERROR));
    }

    public function close(): void
    {
        DB::purge('legacy_fixture');
        foreach (glob($this->directory.'/*.json') as $temporary) {
            unlink($temporary);
        }
        rmdir($this->directory);
    }
}
