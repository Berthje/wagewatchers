<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Entries\Validation\EntryValidator;
use App\Domain\Entries\Validation\LegacyPayrollGaps;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;
use Tests\Feature\Ownership\Browser;

it('never accepts legacy exceptions through preview, normal entry saves or submitted input flags', function () {
    $service = new EntryService;
    $browser = new Browser($this);
    foreach ([
        Arr::except(Example::EMPLOYEE, 'full_time_hours'),
        ['role' => 'other'] + Example::EMPLOYEE,
        ['allow_unknown_norm' => true] + Example::EMPLOYEE,
        ['allow_unmatched_role' => true] + Example::EMPLOYEE,
        ['payrollGaps' => 'both'] + Example::EMPLOYEE,
        ['source' => 'legacy'] + Example::EMPLOYEE,
    ] as $invalid) {
        expect(fn () => $service->preview($invalid))->toThrow(ValidationException::class);
        foreach (['website', 'demo', 'legacy'] as $source) {
            expect(fn () => $service->save($invalid, $source))->toThrow(ValidationException::class);
        }
        $browser->send('POST', 'preview', ['input' => $invalid])->assertStatus(422);
    }
    $this->assertDatabaseCount('observations', 0);
});

it('limits reviewed validation to the exact approved gap and excludes every private text field', function () {
    $validator = new EntryValidator;
    $noNorm = Arr::except(Example::EMPLOYEE, 'full_time_hours');
    $noRole = ['role' => 'other'] + Example::EMPLOYEE;
    $both = ['role' => 'other'] + $noNorm;
    $validate = fn (array $input, LegacyPayrollGaps $gaps) => $validator->normalizeReviewedPayroll($input, '2026-03', $gaps);

    expect($validate($noNorm, LegacyPayrollGaps::Norm))->not->toHaveKey('full_time_hours')
        ->and($validate($noRole, LegacyPayrollGaps::Role))->not->toHaveKey('raw_title')
        ->and($validate($both, LegacyPayrollGaps::Both))->not->toHaveKeys(['raw_title', 'full_time_hours']);
    foreach ([
        [$noNorm, LegacyPayrollGaps::Role], [$noRole, LegacyPayrollGaps::Norm],
        [$both, LegacyPayrollGaps::Norm], [$both, LegacyPayrollGaps::Role],
        [Example::EMPLOYEE, LegacyPayrollGaps::Both],
        [['period' => 'year'] + $both, LegacyPayrollGaps::Both],
        [['period' => 'hour'] + $both, LegacyPayrollGaps::Both],
        [['weekly_hours' => null] + $both, LegacyPayrollGaps::Both],
        [['gross' => null, 'net_amount' => '2200', 'net_basis' => 'salary_only'] + $both, LegacyPayrollGaps::Both],
        [Example::PROFILE + ['track' => 'student', 'rate' => '14', 'basis' => 'net'], LegacyPayrollGaps::Norm],
    ] as [$invalid, $gap]) {
        expect(fn () => $validate($invalid, $gap))->toThrow(ValidationException::class);
    }
    foreach (['raw_title', 'company_name', 'notes', 'agreement', 'pay_scale'] as $private) {
        expect(fn () => $validate([$private => 'private'] + $both, LegacyPayrollGaps::Both))->toThrow(ValidationException::class);
    }

    config(['legacy.enabled' => false, 'legacy.allow_shadow_writes' => false]);
    expect(fn () => (new EntryService)->saveReviewedPayroll($both, LegacyPayrollGaps::Both))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('observations', 0);
});

it('rejects missing norms and unmatched projections in PostgreSQL without the linked approved origin and issue ledger', function () {
    $service = new EntryService;
    $assertIntegrity = function (callable $change): void {
        try {
            DB::transaction(function () use ($change) {
                $change();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('An unapproved exception was persisted.');
        } catch (QueryException $error) {
            expect($error->getCode())->toBe('23514');
        }
    };
    foreach (['website', 'demo', 'legacy'] as $source) {
        $entry = $service->save(Example::EMPLOYEE, $source);
        $id = $entry['revision_id'];
        $assertIntegrity(fn () => DB::table('employee_pay')->where('revision_id', $id)->update(['full_time_hours' => null]));
        $assertIntegrity(fn () => DB::table('metric_facts')->where('revision_id', $id)->update(['hours_band' => null]));
        $assertIntegrity(fn () => DB::table('metric_facts')->where('revision_id', $id)->update(['role' => 'other', 'family' => 'other']));
        $private = $service->save(['role' => 'other', 'raw_title' => 'Example role'] + Example::EMPLOYEE, $source);
        $this->assertDatabaseMissing('metric_facts', ['revision_id' => $private['revision_id']]);
    }

    config(['legacy.enabled' => true, 'legacy.allow_shadow_writes' => true]);
    $withoutNorm = Arr::except(Example::EMPLOYEE, 'full_time_hours');
    $assertIntegrity(fn () => $service->saveReviewedPayroll($withoutNorm, LegacyPayrollGaps::Norm));
    $assertIntegrity(fn () => $service->saveReviewedPayroll(['role' => 'other'] + Example::EMPLOYEE, LegacyPayrollGaps::Role));
    $assertIntegrity(fn () => $service->saveReviewedPayroll(['role' => 'other'] + $withoutNorm, LegacyPayrollGaps::Both));
    $this->assertDatabaseCount('observations', 6);
    $this->assertDatabaseCount('legacy_origins', 0);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('can reverse and reapply the guarded schema around ordinary pay without altering a fact', function () {
    $migration = require database_path('migrations/2026_12_28_080000_allow_reviewed_legacy_payroll_gaps.php');
    $service = new EntryService;
    $entry = $service->save(Example::PACKAGE);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    $facts = fn () => DB::table('metric_facts')->orderBy('metric')->get()->toJson();
    $nullable = fn () => DB::table('information_schema.columns')
        ->where('table_schema', 'public')->where('table_name', 'employee_pay')
        ->where('column_name', 'full_time_hours')->value('is_nullable');
    $before = $facts();
    $migration->down();
    expect($nullable())->toBe('NO')->and($facts())->toBe($before);
    $migration->up();
    expect($nullable())->toBe('YES')->and($facts())->toBe($before)
        ->and($service->history($entry['series_id']))->toBe([$entry]);
});
