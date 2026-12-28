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

it('records explicitly shared weekly home days separately without requiring a private schedule or work mode', function (mixed $days, string $stored) {
    $service = new EntryService;
    $plain = $service->preview(Example::EMPLOYEE);
    $entry = $service->save(Example::EMPLOYEE + ['telework_days' => $days]);

    expect($entry['input']['telework_days'])->toBe($stored)
        ->and($entry['input'])->not->toHaveKeys(['work_mode', 'working_days', 'remote_days'])
        ->and($entry['metrics'])->toBe($plain['metrics'])
        ->and($entry['breakdown'])->toBe($plain['breakdown'])
        ->and($service->history($entry['series_id']))->toBe([$entry]);
    $this->assertDatabaseHas('employee_telework', ['revision_id' => $entry['revision_id'], 'telework_days' => $stored]);
    $this->assertDatabaseCount('entry_private_context', 0);
    $service->deleteSeries($entry['series_id']);
    $this->assertDatabaseCount('employee_telework', 0);
})->with([[0, '0.00'], ['0.25', '0.25'], [2.5, '2.50'], ['7', '7.00']]);

it('never promotes an old private answer or inserts an empty telework column in sealed profiles', function () {
    $service = new EntryService;
    foreach (['website', 'legacy', 'demo'] as $source) {
        $base = Example::EMPLOYEE + ['work_mode' => 'hybrid', 'working_days' => '5', 'remote_days' => '2.5'];
        $entry = $service->save($base + ['telework_days' => null], $source);
        expect($service->history($entry['series_id']))->toBe([$entry])
            ->and($entry['input'])->not->toHaveKey('telework_days')
            ->and($entry['input']['remote_days'])->toBe('2.50')
            ->and($service->preview($base + ['telework_days' => ' ']))->toBe($service->preview($base));
    }
    foreach (['entry_profiles', 'metric_facts', 'entry_private_context'] as $table) {
        expect((array) DB::table($table)->first())->not->toHaveKey('telework_days');
    }
    $this->assertDatabaseCount('employee_telework', 0);
});

it('limits new answers to website employees and rejects out-of-range or conflicting quantities', function () {
    $service = new EntryService;
    foreach (['7.01', '2.999', -1, false, 'zero', [], '1e0'] as $invalid) {
        expect(fn () => $service->preview(Example::EMPLOYEE + ['telework_days' => $invalid]))->toThrow(ValidationException::class);
    }
    $answer = ['telework_days' => '1.50'];
    $student = Example::PROFILE + ['track' => 'student', 'rate' => '14', 'basis' => 'net'];
    expect(fn () => $service->save($student + $answer))->toThrow(ValidationException::class)
        ->and(fn () => $service->preview(Example::EMPLOYEE + $answer + ['working_days' => 5, 'remote_days' => 2]))
        ->toThrow(ValidationException::class)
        ->and(fn () => (new EntryValidator)->normalizeReviewedPayroll(Arr::except(Example::EMPLOYEE, 'full_time_hours') + $answer,
            '2026-03', LegacyPayrollGaps::Norm))->toThrow(ValidationException::class);
    foreach (['legacy', 'demo'] as $source) {
        expect(fn () => $service->save(Example::EMPLOYEE + $answer, $source))->toThrow(ValidationException::class);
    }
    $this->assertDatabaseCount('employee_telework', 0);
    $this->assertDatabaseCount('observations', 0);
    $other = $service->save($student);
    $employee = $service->save(Example::EMPLOYEE);
    foreach ([[$other, 2], [$employee, '7.01'], [$employee, -1]] as [$entry, $days]) {
        expect(fn () => DB::transaction(fn () => DB::table('employee_telework')->insert([
            'revision_id' => $entry['revision_id'], 'telework_days' => $days,
        ])))->toThrow(QueryException::class);
    }
});

it('can remove comparison consent during an edit while preserving private days, including zero', function () {
    $device = new Browser($this);
    $schedule = ['working_days' => '4.5', 'remote_days' => '0'];
    $entry = $device->submit($schedule + ['telework_days' => '0'])['entry'];
    $device->send('GET', 'entries')->assertJsonPath('entries.0.input.telework_days', '0.00')
        ->assertJsonPath('entries.0.input.remote_days', '0.00');
    $device->send('PATCH', 'entries/'.$entry['series_id'].'/'.$entry['observation_id'], [
        'input' => Example::EMPLOYEE + $schedule, 'expected_revision' => 1,
    ])->assertOk()->assertJsonMissingPath('entry.input.telework_days');
    $device->send('GET', 'entries')->assertJsonMissingPath('entries.0.input.telework_days')
        ->assertJsonPath('entries.0.input.remote_days', '0.00');
    expect(DB::table('employee_telework as w')->join('observations as o', 'w.revision_id', '=', 'o.current_revision_id')->exists())->toBeFalse();
    $device->send('DELETE', 'entries/'.$entry['series_id'], ['confirm' => true])->assertOk();
    $this->assertDatabaseCount('employee_telework', 0);
});
