<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Entries\Example;

it('enforces typed relational boundaries and reconciliation even for direct SQL changes', function () {
    $service = new EntryService;
    $entry = $service->save(Example::PACKAGE);
    $id = $entry['revision_id'];

    $invalid = [
        'missing pay detail' => fn () => DB::table('employee_pay')->where('revision_id', $id)->delete(),
        'wrong pay family' => fn () => DB::table('student_pay')->insert([
            'revision_id' => $id, 'track' => 'student', 'rate' => '25.00', 'basis' => 'gross',
        ]),
        'missing profile' => fn () => DB::table('entry_profiles')->where('revision_id', $id)->delete(),
        'missing explicit deduction' => fn () => DB::table('receipt_lines')->where('component', 'included_other')->delete(),
        'mismatched residual' => fn () => DB::table('money_receipts')->where('revision_id', $id)->update(['net' => '2700.01']),
        'duplicate deduction' => fn () => DB::table('receipt_lines')->insert([
            'revision_id' => $id, 'component' => 'included_mobility', 'amount' => '300.00',
        ]),
        'different country pack' => fn () => DB::table('components')->where('component', 'meal_vouchers')->update(['country' => 'NL']),
        'multiple typed values' => fn () => DB::table('component_values')->where('field', 'count')->update(['boolean_value' => true]),
        'amount instead of count' => fn () => DB::table('component_values')->where('field', 'count')->update([
            'kind' => 'money', 'integer_value' => null, 'decimal_value' => '3.50', 'currency' => 'EUR',
        ]),
        'currency mismatch' => fn () => DB::table('component_values')->where('field', 'face_value')->update(['currency' => 'USD']),
        'invalid choice' => fn () => DB::table('component_values')->where('field', 'energy')->update(['option_code' => 'europe']),
        'value on absent line' => fn () => DB::table('component_values')->where('component', 'pension')->update(['component' => 'insurance']),
        'pack mutation' => fn () => DB::table('component_definitions')->where('component', 'company_car')->update(['valuation' => 'annual']),
        'private text in fact map' => fn () => DB::table('metric_facts')->where('revision_id', $id)->update(['benefits' => '{"notes":"text"}']),
        'fact amount drift' => fn () => DB::table('metric_facts')->where('metric', 'net_month')->update(['amount' => '3100.00']),
        'unmatched role in facts' => fn () => DB::table('metric_facts')->where('revision_id', $id)->update(['role' => 'other']),
        'dangling interval' => fn () => DB::table('observations')->where('id', $entry['observation_id'])->update(['ends_before' => '2026-04-01']),
    ];

    foreach ($invalid as $name => $change) {
        try {
            DB::transaction(function () use ($change) {
                $change();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Database accepted '.$name);
        } catch (QueryException $error) {
            // Assert an integrity failure. A syntax error would not prove the invariant.
            expect($error->getCode())->toBeIn(['23503', '23505', '23514']);
        }
    }

    expect($service->history($entry['series_id']))->toBe([$entry]);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('blocks replaying a superseded fact against the same observation and amount', function () {
    $service = new EntryService;
    $entry = $service->save(Example::EMPLOYEE);
    $service->save(Example::EMPLOYEE, 'website', $entry['series_id'], $entry['observation_id'], 1);

    try {
        DB::transaction(fn () => DB::table('metric_facts')->where('metric', 'gross_year')->update(['revision_id' => $entry['revision_id']]));
        $this->fail('A superseded fact must fail even when the amount matches.');
    } catch (QueryException $error) {
        expect($error->getCode())->toBe('23503');
    }
});
