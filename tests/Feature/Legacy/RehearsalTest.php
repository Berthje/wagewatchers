<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\ManifestFiles;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;

it('rehearses a 2052-row shadow generation across six units, including a no-write retry and complete rollback', function () {
    $fixture = new LegacyFixture;
    try {
        $fixture->source->statement(<<<'SQL'
            INSERT INTO "SalaryEntry" ("id", "createdAt", "country", "age", "education", "workExperience",
                "jobTitle", "officialHours", "currency", "grossSalary", "hourlyRate", "dayRate", "bursaryAmount",
                "source", "isManualEntry", "reviewStatus", "entryVersion", "workerType", "salaryBasis", "mealVouchers")
            SELECT id, CASE WHEN id IN (2047,2048) THEN '2027-01-01' ELSE '2026-03-15' END::timestamptz,
                CASE WHEN grp IN (1,3,5) THEN 'NL' ELSE 'BE' END,
                33, 'bachelor', 7, 'Process operator', CASE WHEN grp = 0 THEN 38 END, 'EUR',
                CASE WHEN grp = 0 THEN amount END, CASE WHEN grp IN (1,4,5) THEN amount END,
                CASE WHEN grp = 2 THEN amount END, CASE WHEN grp = 3 THEN amount END,
                'website', id <= 2048, 'APPROVED', CASE WHEN id BETWEEN 2041 AND 2046 THEN 99 ELSE 2 END,
                CASE grp WHEN 0 THEN 'blueCollar' WHEN 3 THEN 'phdResearcher' WHEN 5 THEN 'intern' ELSE 'freelancer' END,
                CASE WHEN grp IN (0,5) THEN 'gross' END, CASE WHEN grp = 0 THEN 10 END
            FROM (
                SELECT i AS id, i % 6 AS grp, 100 + ((139 * i) % 39001) / 10.0 AS amount
                FROM generate_series(1,2052) i
            ) AS fixture
            SQL);
        $fixture->source->statement(<<<'SQL'
            INSERT INTO "BenefitDefinition" ("id","key","category","valueType","countries","workerTypes","createdAt")
            VALUES (1,'meal','cash','amount','{BE}','{blueCollar}','2025-01-01')
            SQL);
        $fixture->source->statement(<<<'SQL'
            INSERT INTO "EntryBenefit" ("id","salaryEntryId","benefitKey","valueNumeric","currency","createdAt")
            SELECT i, i * 6, 'meal', 10, 'EUR', '2026-03-15' FROM generate_series(1,340) i
            SQL);

        $policy = LegacyFixture::POLICY;
        $policy['benefits']['meal'] = [
            'versions' => ['2'], 'countries' => ['BE'], 'category' => 'cash', 'type' => 'amount',
            'component' => 'meal_vouchers', 'field' => 'face_value', 'unit' => 'eur_per_voucher',
        ];
        for ($id = 1; $id <= 2040; $id++) {
            $policy['rows'][$id] = match ($id % 6) {
                0 => ['full_time_hours' => '38'],
                1 => ['track' => 'freelance_sole_trader', 'legal_form' => 'eenmanszaak'],
                2 => ['track' => 'freelance_company', 'legal_form' => 'bv'],
                3 => [],
                4 => ['track' => 'regulated_fee', 'fee_unit' => 'hour', 'fee_ex_vat' => true],
                5 => ['track' => 'student', 'student_basis' => 'gross'],
            };
        }
        $fixture->policy($policy);
        $command = 'wagewatchers:migrate-legacy';
        $this->artisan($command, ['--dry-run' => true, '--manifest' => 'rehearsal.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
        $approved = (new ManifestFiles(LegacyEnvironment::configured(false)))->read('rehearsal.json');
        $run = $approved['run'];

        expect($approved['manifest']['parents'])->toEqual(['imported' => 2040, 'held' => 6, 'quarantined' => 2, 'excluded' => 4, 'suppressed' => 0])
            ->and($approved['manifest']['children']['merged'])->toBe(340)
            ->and($approved['manifest']['parity'])->toHaveCount(6);
        $this->assertDatabaseCount('observations', 0);
        $apply = ['--apply' => true, '--manifest' => 'rehearsal.json'];
        $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":2052')->assertSuccessful();
        $this->assertDatabaseCount('legacy_origins', 2052);
        $this->assertDatabaseCount('legacy_children', 340);
        $this->assertDatabaseCount('legacy_checkpoints', 11);
        $this->assertDatabaseCount('revisions', 2040);
        $this->assertDatabaseCount('components', 340);
        $this->assertDatabaseCount('publication_batches', 0);
        $this->assertDatabaseCount('entry_grants', 0);
        $this->assertDatabaseCount('recovery_keys', 0);

        // Independent source and target ordered-set calculations across like units.
        $before = $fixture->source->select(<<<'SQL'
            SELECT id % 6 AS grp, count(*) AS n,
                percentile_cont(ARRAY[0.10,0.25,0.50,0.75,0.90]) WITHIN GROUP (
                    ORDER BY coalesce("grossSalary", "hourlyRate", "dayRate", "bursaryAmount")::text::numeric
                )::text AS distribution
            FROM "SalaryEntry" WHERE id <= 2040 GROUP BY 1 ORDER BY 1
            SQL);
        $after = DB::select(<<<'SQL'
            SELECT CASE track WHEN 'employee' THEN 0 WHEN 'freelance_sole_trader' THEN 1
                WHEN 'freelance_company' THEN 2 WHEN 'stipend_fellowship' THEN 3 WHEN 'regulated_fee' THEN 4
                WHEN 'student' THEN 5 END AS grp, count(*) AS n,
                percentile_cont(ARRAY[0.10,0.25,0.50,0.75,0.90]) WITHIN GROUP (ORDER BY amount)::text AS distribution
            FROM metric_facts WHERE source = 'legacy'
                AND metric IN ('gross_month', 'hour_rate', 'day_rate', 'award_paid_month', 'fee_hour', 'student_gross_hour')
            GROUP BY 1 ORDER BY 1
            SQL);
        expect($before)->toHaveCount(6)->and($after)->toHaveCount(6);
        foreach ($before as $position => $sourceGroup) {
            $targetGroup = $after[$position];
            expect($targetGroup->grp)->toBe($sourceGroup->grp)
                ->and($targetGroup->n)->toBe(340)
                ->and($sourceGroup->n)->toBe(340);

            $expected = explode(',', trim($sourceGroup->distribution, '{}'));
            $actual = explode(',', trim($targetGroup->distribution, '{}'));
            expect($actual)->toHaveCount(5);
            foreach ($expected as $key => $percentile) {
                expect($actual[$key])->toBe($percentile);
            }
        }

        $mutations = 0;
        $observe = true;
        DB::listen(function (QueryExecuted $event) use (&$mutations, &$observe): void {
            if ($observe && preg_match('/^\s*(insert|update|delete|truncate|alter|drop|create)\b/i', $event->sql)) {
                $mutations++;
            }
        });
        $this->artisan($command, $apply)->expectsOutputToContain('"written_origins":0')->assertSuccessful();
        $this->artisan($command, ['--reconcile' => true, '--run' => $run])->expectsOutputToContain('"verified":true')->assertSuccessful();
        $observe = false;
        expect($mutations)->toBe(0);
        $this->assertDatabaseCount('revisions', 2040);
        $this->artisan($command, ['--rollback' => true, '--run' => $run])->expectsOutputToContain('"removed":2040')->assertSuccessful();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach (['entry_series', 'observations', 'revisions', 'legacy_origins', 'legacy_children', 'legacy_issues', 'components', 'metric_facts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        expect($fixture->source->table('SalaryEntry')->count())->toBe(2052)
            ->and($fixture->source->table('EntryBenefit')->count())->toBe(340);
    } finally {
        $fixture->close();
    }
})->group('legacy-rehearsal');
