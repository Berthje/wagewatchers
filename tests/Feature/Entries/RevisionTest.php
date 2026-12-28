<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;

it('creates later observations and corrects one period without publishing any superseded amount', function () {
    $service = new EntryService;
    $march = $service->save(Example::PACKAGE, source: 'legacy');
    $id = $march['series_id'];
    $may = $service->save(['effective_month' => '2026-05', 'gross' => '4100'] + Example::EMPLOYEE, seriesId: $id);
    $july = $service->save(['effective_month' => '2026-07', 'gross' => '4200'] + Example::EMPLOYEE, seriesId: $id);

    expect(DB::table('publication_state')->value('epoch'))->toBe(0);
    $correction = $service->save(['effective_month' => '2026-04', 'gross' => '3999'] + Example::EMPLOYEE,
        seriesId: $id, observationId: $march['observation_id'], expectedRevision: 1);

    expect($correction['revision'])->toBe(2)
        ->and($correction['revision_id'])->not->toBe($march['revision_id'])
        ->and($correction['observation_id'])->toBe($march['observation_id'])
        ->and($service->history($id))->toBe([$july, $may, $correction])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(1);

    $this->assertDatabaseCount('observations', 3);
    $this->assertDatabaseCount('revisions', 4);
    $this->assertDatabaseCount('metric_facts', 9);
    $this->assertDatabaseHas('derived_amounts', ['revision_id' => $march['revision_id'], 'metric' => 'net_month']);
    $this->assertDatabaseMissing('metric_facts', ['revision_id' => $march['revision_id']]);
    $this->assertDatabaseHas('metric_facts', [
        'revision_id' => $correction['revision_id'], 'metric' => 'gross_month', 'amount' => '3999.00',
        'source' => 'legacy', 'effective_month' => '2026-04-01',
    ]);

    $updated = $service->save(['effective_month' => '2026-06', 'gross' => '4150'] + Example::EMPLOYEE,
        seriesId: $id, observationId: $may['observation_id'], expectedRevision: 1);

    $this->assertDatabaseHas('observations', ['id' => $march['observation_id'], 'ends_before' => '2026-06-01']);
    $this->assertDatabaseHas('observations', ['id' => $updated['observation_id'], 'ends_before' => '2026-07-01']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('serialises a second correction against the last committed revision', function () {
    $service = new EntryService;
    $first = $service->save(Example::EMPLOYEE);
    $id = $first['series_id'];
    $observation = $first['observation_id'];
    $second = $service->save(['gross' => '4100'] + Example::EMPLOYEE, 'website', $id, $observation, 1);

    try {
        $service->save(['gross' => '4200'] + Example::EMPLOYEE, 'website', $id, $observation, 1);
        $this->fail('A stale correction must fail.');
    } catch (ValidationException $error) {
        expect($error->errors())->toHaveKey('expected_revision');
    }

    expect($service->history($id))->toBe([$second])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(1);
    $this->assertDatabaseCount('revisions', 2);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('rejects invalid identifiers, an unrelated observation, missing revision or invalid provenance', function () {
    $service = new EntryService;
    $first = $service->save(Example::EMPLOYEE, seriesId: '', observationId: '');
    $second = $service->save(Example::EMPLOYEE);
    $id = $first['series_id'];
    $period = $first['observation_id'];

    foreach ([
        fn () => $service->save(Example::EMPLOYEE, 'external'),
        fn () => $service->save(Example::EMPLOYEE, 'website', null, $period, 1),
        fn () => $service->save(Example::EMPLOYEE, 'website', $id, $period),
        fn () => $service->save(Example::EMPLOYEE, 'website', $id, null, 1),
        fn () => $service->save(Example::EMPLOYEE, 'website', $id, $second['observation_id'], 1),
        fn () => $service->save(Example::EMPLOYEE, 'website', (string) Str::uuid()),
        fn () => $service->deleteObservation($id, $second['observation_id']),
        fn () => $service->deleteObservation($id, $period),
        fn () => $service->deleteSeries('bogus'),
        fn () => $service->history('bogus'),
    ] as $invalid) {
        expect($invalid)->toThrow(ValidationException::class);
    }
    expect($service->history($id))->toBe([$first])
        ->and($service->history($second['series_id']))->toBe([$second])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(0);
});

it('rejects overlapping or reordered timeline changes without losing prior answers', function () {
    $service = new EntryService;
    $march = $service->save(Example::PACKAGE);
    $id = $march['series_id'];
    $may = $service->save(['effective_month' => '2026-05'] + Example::EMPLOYEE, seriesId: $id);
    $july = $service->save(['effective_month' => '2026-07'] + Example::EMPLOYEE, seriesId: $id);

    foreach (['2026-02', '2026-03', '2026-07', '2026-08'] as $month) {
        expect(fn () => $service->save(['effective_month' => $month] + Example::EMPLOYEE,
            'website', $id, $may['observation_id'], 1))->toThrow(ValidationException::class);
    }
    foreach (['2026-03', '2026-04', '2026-07'] as $month) {
        expect(fn () => $service->save(['effective_month' => $month] + Example::EMPLOYEE, seriesId: $id))
            ->toThrow(ValidationException::class);
    }

    expect($service->history($id))->toBe([$july, $may, $march])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(0);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('erases a corrected middle period, the newest one and finally all linked private rows', function () {
    $service = new EntryService;
    $march = $service->save(Example::PACKAGE);
    $id = $march['series_id'];
    $may = $service->save(['effective_month' => '2026-05'] + Example::EMPLOYEE, seriesId: $id);
    $july = $service->save(['effective_month' => '2026-07'] + Example::EMPLOYEE, seriesId: $id);

    $service->save(['effective_month' => '2026-05'] + Example::PACKAGE, 'website', $id, $may['observation_id'], 1);
    $service->deleteObservation($id, $may['observation_id']);

    expect($service->history($id))->toBe([$july, $march]);
    $this->assertDatabaseMissing('revisions', ['observation_id' => $may['observation_id']]);
    $this->assertDatabaseHas('observations', ['id' => $march['observation_id'], 'ends_before' => '2026-07-01']);

    $service->deleteObservation($id, $july['observation_id']);
    $this->assertDatabaseHas('observations', ['id' => $march['observation_id'], 'ends_before' => null]);

    $service->deleteSeries($id);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    expect($service->history($id))->toBe([])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(4);

    foreach (['entry_series', 'observations', 'revisions', 'entry_profiles', 'entry_private_details',
        'employee_pay', 'money_receipts', 'receipt_lines', 'entry_warnings', 'components', 'component_values',
        'derived_amounts', 'entry_breakdowns', 'metric_facts'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

it('can remove an older period without moving the latest effective month', function () {
    $service = new EntryService;
    $first = $service->save(Example::EMPLOYEE);
    $second = $service->save(['effective_month' => '2026-06'] + Example::EMPLOYEE, seriesId: $first['series_id']);
    $this->assertDatabaseHas('observations', ['id' => $first['observation_id'], 'is_initial' => true]);
    $this->assertDatabaseHas('observations', ['id' => $second['observation_id'], 'is_initial' => false]);
    $service->deleteObservation($first['series_id'], $first['observation_id']);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    $this->assertDatabaseMissing('observations', ['series_id' => $first['series_id'], 'is_initial' => true]);
    expect($service->history($first['series_id']))->toBe([$second]);
});

it('rolls back every private mutation if publication invalidation cannot complete', function () {
    $service = new EntryService;
    $first = $service->save(Example::PACKAGE);
    $id = $first['series_id'];
    $second = $service->save(['effective_month' => '2026-06'] + Example::EMPLOYEE, seriesId: $id);

    DB::table('publication_state')->where('id', 1)->delete();
    foreach ([
        fn () => $service->save(Example::EMPLOYEE, 'website', $id, $first['observation_id'], 1),
        fn () => $service->deleteObservation($id, $first['observation_id']),
        fn () => $service->deleteSeries($id),
    ] as $write) {
        expect($write)->toThrow(RuntimeException::class)
            ->and($service->history($id))->toBe([$second, $first]);
        $this->assertDatabaseCount('metric_facts', 10);
        $this->assertDatabaseCount('revisions', 2);
    }
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('prunes superseded payloads by correction time and leaves older active periods intact', function () {
    $service = new EntryService;
    $this->travelTo('2026-03-15 12:00:00');
    $first = $service->save(Example::PACKAGE);
    $id = $first['series_id'];
    $this->travelTo('2026-06-01 12:00:00');
    $second = $service->save(['gross' => '4100'] + Example::PACKAGE, 'website', $id, $first['observation_id'], 1);
    $this->travelTo('2026-06-20 12:00:00');
    $third = $service->save(Example::EMPLOYEE, 'website', $id, $first['observation_id'], 2);
    $latest = $service->save(['effective_month' => '2026-06'] + Example::EMPLOYEE, seriesId: $id);
    $this->travelTo('2026-07-01 11:59:59');
    expect($service->pruneCorrections())->toBe(0);
    $this->travelTo('2026-07-01 12:00:00');
    expect($service->pruneCorrections())->toBe(1);
    $this->assertDatabaseMissing('entry_private_details', ['revision_id' => $first['revision_id']]);
    $this->assertDatabaseHas('entry_private_details', ['revision_id' => $second['revision_id']]);
    $this->travelTo('2026-08-01 12:00:00');
    expect($service->pruneCorrections())->toBe(1)
        ->and($service->pruneCorrections())->toBe(0)
        ->and($service->history($id))->toBe([$latest, $third])
        ->and(DB::table('publication_state')->value('epoch'))->toBe(2);

    $this->assertDatabaseCount('entry_private_details', 0);
    $this->assertDatabaseCount('revisions', 2);
    $this->assertDatabaseCount('metric_facts', 6);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    $this->travelBack();
});
