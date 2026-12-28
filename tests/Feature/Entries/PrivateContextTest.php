<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Entries\Models\PrivateContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Entries\Example;
use Tests\Feature\Ownership\Browser;

it('leaves the existing response and analytical projections unchanged when context is omitted', function () {
    $service = new EntryService;
    $empty = ['working_days' => ' ', 'remote_days' => null, 'work_life' => '', 'agreement' => null, 'pay_scale' => ' ', 'director_gross_month' => ''];
    $plain = $service->preview(Example::PACKAGE);
    expect($service->preview(Example::PACKAGE + $empty))->toBe($plain)
        ->and(array_intersect_key($plain['input'], $empty))->toBe([]);
    $saved = $service->save(Example::PACKAGE + $empty, 'legacy');
    expect($service->history($saved['series_id']))->toBe([$saved]);
    $this->assertDatabaseCount('entry_private_context', 0);
});

it('round trips paired fractional days and a whole private rating for every work arrangement', function (array $pay) {
    $service = new EntryService;
    $input = Example::PROFILE + $pay;
    $base = $service->preview($input);
    $reported = $service->save($input + ['working_days' => '4.25', 'remote_days' => 1.5, 'work_life' => '4']);
    expect($reported['input'])->toMatchArray(['working_days' => '4.25', 'remote_days' => '1.50', 'work_life' => 4])
        ->and($reported['metrics'])->toBe($base['metrics'])
        ->and($reported['warnings'])->toBe($base['warnings'])
        ->and($reported['breakdown'])->toBe($base['breakdown'])
        ->and($service->history($reported['series_id']))->toBe([$reported]);
    $this->assertDatabaseHas('entry_private_context', [
        'revision_id' => $reported['revision_id'], 'track' => $pay['track'],
        'working_days' => '4.25', 'remote_days' => '1.50', 'work_life' => 4,
    ]);
    $facts = DB::table('metric_facts')->get();
    expect($facts)->toHaveCount(count($base['metrics']))
        ->and(json_encode($facts, JSON_THROW_ON_ERROR))->not->toContain(...PrivateContext::FIELDS);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
})->with([
    'employee' => [Example::EMPLOYEE],
    'freelance company' => [['track' => 'freelance_company', 'turnover' => '65000']],
    'sole trader' => [['track' => 'freelance_sole_trader', 'rate' => '82', 'rate_unit' => 'hour']],
    'stipend' => [['track' => 'stipend_fellowship', 'award' => '2200', 'basis' => 'paid']],
    'regulated fee' => [['track' => 'regulated_fee', 'rate' => '540', 'rate_unit' => 'case']],
    'student' => [['track' => 'student', 'rate' => '15', 'basis' => 'gross']],
]);

it('encrypts the two employee labels separately and excludes all private answers from serialization and facts', function () {
    $service = new EntryService;
    $context = [
        'working_days' => 7, 'remote_days' => 0, 'work_life' => 1,
        'agreement' => '  Fictional agreement  ', 'pay_scale' => str_repeat('é', 80),
    ];
    $entry = $service->save(Example::PACKAGE + $context);
    $row = DB::table('entry_private_context')->first();
    $model = PrivateContext::query()->findOrFail($entry['revision_id']);
    expect($entry['input'])->toMatchArray(['working_days' => '7.00', 'remote_days' => '0.00', 'work_life' => 1])
        ->and($model->toArray())->toBe([])
        ->and($model->agreement)->toBe('Fictional agreement')
        ->and($model->pay_scale)->toBe(str_repeat('é', 80))
        ->and($row->agreement)->not->toContain($model->agreement)
        ->and($row->pay_scale)->not->toContain($model->pay_scale)
        ->and($row->pay_scale)->not->toBe($row->agreement)
        ->and($service->history($entry['series_id']))->toBe([$entry]);
    foreach (['entry_profiles', 'entry_private_details', 'employee_pay', 'metric_facts', 'derived_amounts'] as $table) {
        expect(json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            ->not->toContain($model->agreement, $model->pay_scale, ...PrivateContext::FIELDS);
    }
});

it('keeps company directors personal remuneration distinct from turnover, rates and revenue scenarios', function (string $amount, string $normalized) {
    $service = new EntryService;
    $input = Example::PROFILE + [
        'track' => 'freelance_company', 'turnover' => '120000', 'rate' => '600',
        'rate_unit' => 'day', 'hours_per_day' => '8', 'billable_days' => 210,
    ];
    $base = $service->preview($input);
    $entry = $service->save($input + ['director_gross_month' => $amount]);
    expect($entry['input']['director_gross_month'])->toBe($normalized)
        ->and($entry['metrics'])->toBe($base['metrics'])
        ->and($entry['metrics']['annual_revenue'])->toBe('120000.00')
        ->and($entry['warnings'])->toBe($base['warnings'])
        ->and($entry['breakdown'])->toBe($base['breakdown'])
        ->and($entry['breakdown']['revenue_scenario'])->toBe('126000.00')
        ->and($service->history($entry['series_id']))->toBe([$entry])
        ->and(DB::table('entry_private_context')->value('director_gross_month'))->toBe($normalized)
        ->and(DB::table('metric_facts')->orderBy('metric')->pluck('metric')->all())->toBe(['annual_revenue', 'day_rate', 'hour_rate']);
    $this->assertDatabaseMissing('derived_amounts', ['metric' => 'director_gross_month']);
})->with([['0', '0.00'], ['2580.2', '2580.20'], ['999999999999.99', '999999999999.99']]);

it('validates malformed, unpaired and inapplicable answers before any write', function (array $input, string $field) {
    try {
        (new EntryService)->save($input + Example::PROFILE);
        $this->fail('Invalid context was accepted.');
    } catch (ValidationException $error) {
        expect($error->errors())->toHaveKey($field);
    }
    $this->assertDatabaseCount('entry_series', 0);
    $this->assertDatabaseCount('entry_private_context', 0);
})->with([
    'remote only' => [['remote_days' => 0] + Example::EMPLOYEE, 'working_days'],
    'working only' => [['working_days' => '4'] + Example::EMPLOYEE, 'remote_days'],
    'zero working days' => [['working_days' => 0, 'remote_days' => 0] + Example::EMPLOYEE, 'working_days'],
    'too many working days' => [['working_days' => '7.01', 'remote_days' => 3] + Example::EMPLOYEE, 'working_days'],
    'too many remote days' => [['working_days' => 7, 'remote_days' => 8] + Example::EMPLOYEE, 'remote_days'],
    'remote greater than working' => [['working_days' => '2.50', 'remote_days' => '2.51'] + Example::EMPLOYEE, 'remote_days'],
    'negative' => [['working_days' => 2, 'remote_days' => '-1'] + Example::EMPLOYEE, 'remote_days'],
    'third decimal' => [['working_days' => '3.001', 'remote_days' => 1] + Example::EMPLOYEE, 'working_days'],
    'work life too low' => [['work_life' => 0] + Example::EMPLOYEE, 'work_life'],
    'work life too high' => [['work_life' => 6] + Example::EMPLOYEE, 'work_life'],
    'work life fractional' => [['work_life' => 3.5] + Example::EMPLOYEE, 'work_life'],
    'work life decimal string' => [['work_life' => '3.0'] + Example::EMPLOYEE, 'work_life'],
    'work life boolean' => [['work_life' => true] + Example::EMPLOYEE, 'work_life'],
    'work life object' => [['work_life' => []] + Example::EMPLOYEE, 'work_life'],
    'agreement length' => [['agreement' => str_repeat('Ü', 81)] + Example::EMPLOYEE, 'agreement'],
    'pay scale length' => [['pay_scale' => str_repeat('U', 81)] + Example::EMPLOYEE, 'pay_scale'],
    'agreement control' => [['agreement' => "Sample\ntext"] + Example::EMPLOYEE, 'agreement'],
    'pay scale object' => [['pay_scale' => ['foo']] + Example::EMPLOYEE, 'pay_scale'],
    'student agreement' => [['track' => 'student', 'rate' => '16', 'basis' => 'gross', 'agreement' => 'A'], 'agreement'],
    'sole trader pay scale' => [['track' => 'freelance_sole_trader', 'turnover' => '35000', 'pay_scale' => 'B'], 'pay_scale'],
    'employee director pay' => [['director_gross_month' => '0'] + Example::EMPLOYEE, 'director_gross_month'],
    'sole trader director pay' => [['track' => 'freelance_sole_trader', 'turnover' => '100', 'director_gross_month' => '20'], 'director_gross_month'],
    'director income not a substitute' => [['track' => 'freelance_company', 'director_gross_month' => '2000'], 'rate'],
    'director negative' => [['track' => 'freelance_company', 'turnover' => '1', 'director_gross_month' => '-10'], 'director_gross_month'],
    'director binary float' => [['track' => 'freelance_company', 'turnover' => '1', 'director_gross_month' => 10.25], 'director_gross_month'],
    'director fractional cent' => [['track' => 'freelance_company', 'turnover' => '1', 'director_gross_month' => '3150.009'], 'director_gross_month'],
]);

it('explains invalid private context in all four supported languages without echoing private text', function () {
    $messages = [];
    foreach (['en', 'fr', 'nl', 'de'] as $locale) {
        app()->setLocale($locale);
        foreach ([
            ['working_days' => '3'],
            ['working_days' => '2', 'remote_days' => '3'],
            ['work_life' => 99],
            ['pay_scale' => str_repeat('Secret', 20)],
        ] as $case => $input) {
            try {
                (new EntryService)->preview(Example::EMPLOYEE + $input);
                $this->fail('Malformed input accepted.');
            } catch (ValidationException $error) {
                $message = Arr::flatten($error->errors())[0];
                expect($message)->not->toContain('Secret', ':max');
                $messages[$case][] = $message;
            }
        }
    }
    foreach ($messages as $translations) {
        expect(array_unique($translations))->toHaveCount(4);
    }
});

it('scopes answers to the authorized history and replaces them on correction', function () {
    $owner = new Browser($this);
    $other = new Browser($this);
    $payload = Browser::submission(['agreement' => 'Sample private convention', 'pay_scale' => 'Example pay band', 'work_life' => 3]);
    $owner->send('POST', 'preview', ['input' => $payload['input']])
        ->assertOk()->assertJsonPath('input.agreement', 'Sample private convention');
    $this->assertDatabaseCount('entry_private_context', 0);
    $entry = $owner->send('POST', 'entries', $payload)->assertCreated()->json('entry');
    $owner->send('GET', 'entries')->assertJsonPath('entries.0.input.pay_scale', 'Example pay band');
    $other->send('GET', 'entries')->assertJsonPath('entries', [])->assertDontSee('Sample private convention');

    $path = 'entries/'.$entry['series_id'].'/'.$entry['observation_id'];
    $edit = ['input' => Example::EMPLOYEE + ['working_days' => '0.25', 'remote_days' => '0.25', 'work_life' => 5], 'expected_revision' => 1];
    $other->send('PATCH', $path, $edit)->assertNotFound();
    $owner->send('PATCH', $path, $edit)->assertOk()->assertJsonPath('entry.revision', 2);
    $owner->send('GET', 'entries')->assertJsonPath('entries.0.input.remote_days', '0.25')
        ->assertJsonPath('entries.0.input.work_life', 5)
        ->assertJsonMissingPath('entries.0.input.agreement')->assertJsonMissingPath('entries.0.input.pay_scale');
    $this->assertDatabaseCount('entry_private_context', 2);
    $owner->send('PATCH', $path, ['input' => Example::EMPLOYEE, 'expected_revision' => 2])->assertOk();
    $owner->send('GET', 'entries')->assertJsonMissingPath('entries.0.input.remote_days')->assertJsonMissingPath('entries.0.input.work_life');
    $this->assertDatabaseCount('entry_private_context', 2);
    $owner->send('DELETE', 'entries/'.$entry['series_id'], ['confirm' => true])->assertOk();
    $this->assertDatabaseCount('entry_private_context', 0);
});

it('cascades context erasure during pruning, period deletion and series deletion', function () {
    $service = new EntryService;
    $first = $service->save(Example::EMPLOYEE + ['work_life' => 3]);
    $id = $first['series_id'];
    $current = $service->save(Example::EMPLOYEE + ['work_life' => 4],
        seriesId: $id, observationId: $first['observation_id'], expectedRevision: 1);
    $later = $service->save(['effective_month' => '2026-04', 'work_life' => 5] + Example::EMPLOYEE, seriesId: $id);
    expect($service->history($id))->toBe([$later, $current]);
    $this->assertDatabaseCount('entry_private_context', 3);
    $this->travel(31)->days();
    expect($service->pruneCorrections())->toBe(1);
    $this->assertDatabaseMissing('entry_private_context', ['revision_id' => $first['revision_id']]);
    $service->deleteObservation($id, $later['observation_id']);
    $this->assertDatabaseCount('entry_private_context', 1);
    $this->assertDatabaseHas('entry_private_context', ['revision_id' => $current['revision_id']]);
    $service->deleteSeries($id);
    $this->assertDatabaseCount('entry_private_context', 0);
});

it('enforces track, pair, bounds and presence constraints independently in PostgreSQL', function () {
    $service = new EntryService;
    $employee = $service->save(Example::EMPLOYEE);
    $company = $service->save(Example::PROFILE + ['track' => 'freelance_company', 'turnover' => '160000']);
    $emp = ['revision_id' => $employee['revision_id'], 'track' => 'employee'];
    $firm = ['revision_id' => $company['revision_id'], 'track' => 'freelance_company'];
    foreach ([
        $emp, $emp + ['working_days' => 5], $emp + ['remote_days' => 1],
        $emp + ['working_days' => 0, 'remote_days' => 0], $emp + ['working_days' => 8, 'remote_days' => 0],
        $emp + ['working_days' => 4, 'remote_days' => 5], $emp + ['working_days' => 4, 'remote_days' => -1],
        $emp + ['work_life' => 0], $emp + ['work_life' => 6],
        $emp + ['director_gross_month' => '1'], $firm + ['director_gross_month' => '-1'],
        $firm + ['director_gross_month' => 'NaN'], $firm + ['agreement' => 'invalid'], $firm + ['pay_scale' => 'invalid'],
        ['track' => 'freelance_company', 'director_gross_month' => '10'] + $emp,
    ] as $row) {
        try {
            DB::transaction(fn () => DB::table('entry_private_context')->insert($row));
            $this->fail('Invalid context persisted.');
        } catch (QueryException $error) {
            expect($error->getCode())->toBeIn(['23503', '23514']);
        }
    }
    $this->assertDatabaseCount('entry_private_context', 0);
});
