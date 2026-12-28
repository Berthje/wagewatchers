<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use App\Domain\Publications\Statistics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $this->releases = app(ReleaseService::class);
});

it('reveals no signal for empty or tiny cells and never publishes demo or legacy facts as website data', function () {
    $blank = $this->releases->explore();
    expect($blank['available'])->toBeFalse()
        ->and($blank['sample'])->toBeNull()
        ->and($blank['p50'])->toBeNull()
        ->and($this->releases->browse([]))->toBe([])
        ->and($this->releases->wrapped(2026)['locations'])->toBe([]);
    Synthetic::employees(9);
    Synthetic::employees(12, source: 'demo');
    Synthetic::employees(12, source: 'legacy');
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect($this->releases->explore())->toBe($blank)
        ->and(DB::table('publication_snapshots')->count())->toBe(0)
        ->and(DB::table('publication_scores')->distinct()->count('observation_id'))->toBe(9)
        ->and(fn () => $this->releases->publish(true))->toThrow(RuntimeException::class, 'disabled');
    config(['app.preview' => true]);
    expect(fn () => $this->releases->publish(true))->toThrow(RuntimeException::class, 'disabled');
});

it('publishes the selected pay basis, private-safe groups and approved options only', function () {
    $entries = Synthetic::employees(40, fn ($i) => [
        'experience' => $i < 20 ? '3_5' : '6_10',
        'benefits' => ['company_car' => ['present' => $i % 2 === 0]],
        'company_name' => 'Synthetic restricted employer', 'notes' => 'Synthetic restricted note',
    ]);
    $id = $this->releases->publish();
    $filters = [
        'country' => 'BE', 'track' => 'employee', 'metric' => 'gross_month',
        'region' => 'flanders', 'role' => 'process_operator', 'hours_band' => 'full_time', 'sector' => 'manufacturing',
    ];
    $result = $this->releases->explore($filters);
    expect($result['available'])->toBeTrue()
        ->and($result['release'])->toBe($id)
        ->and($result['period'])->toBe(['from' => '2026-01', 'to' => '2026-12'])
        ->and($result['sample'])->toBe('20–49')
        ->and($result['p10'])->toBeNull()
        ->and($result['p25'])->toEqual(2500)
        ->and($result['p50'])->toEqual(2950)
        ->and($result['p75'])->toEqual(3450)
        ->and($result['benefits'])->toBe(['company_car' => 50])
        ->and($result['benefit_samples'])->toBe(['company_car' => '20–49'])
        ->and($result['by_experience'])->toHaveKeys(['3_5', '6_10'])
        ->and($result['by_experience']['3_5']['benefits'])->toBe(['company_car' => 50])
        ->and($result['options']['experience'])->toBe(['3_5', '6_10'])
        ->and($result['options']['include_outliers'])->toBe([false, true])
        ->and($result['options']['metric'])->toContain('gross_month', 'gross_year', 'gross_fte_month')
        ->and($result['options']['metric'])->not->toContain('net_month');

    $rows = $this->releases->browse($filters, 'experience');
    expect($rows)->toHaveKeys(['3_5', '6_10'])
        ->and($rows['6_10']['release'])->toBe($id)
        ->and($rows['6_10']['filters']['experience'])->toBe('6_10')
        ->and($rows['6_10']['p25'])->toEqual(2500)
        ->and($this->releases->browse($filters))->toBe([])
        ->and($this->releases->browse([], 'company_name'))->toBe([])
        ->and($this->releases->explore(['benefit' => 'company_car'])['sample'])->toBe('20–49');
    $stored = DB::table('publication_snapshots')->value('projection').DB::table('publication_pages')->pluck('payload')->implode('');
    expect($stored)->not->toContain('Synthetic restricted', $entries[0]['series_id'], $entries[0]['observation_id'],
        $entries[0]['revision_id'], 'submitted_at', 'modified_z', 'peers', 'company_name', 'notes');

    $this->releases->wrapped(2026, $filters);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->releases->explore($filters);
    $this->releases->wrapped(2026, $filters);
    $this->releases->browse($filters, 'experience');
    $reads = DB::getQueryLog();
    DB::disableQueryLog();
    expect($reads)->toHaveCount(6);
    foreach ($reads as $read) {
        expect($read['query'])->toContain('publication_state')->not->toContain('metric_facts', 'observations', 'publication_scores');
    }
});

it('retains explicit thin choices and offers only approved wider selections', function () {
    Synthetic::employees(24);
    $this->releases->publish();
    $result = $this->releases->explore(['role' => 'process_operator', 'experience' => '11_plus']);
    expect($result['available'])->toBeFalse()
        ->and($result['filters']['experience'])->toBe('11_plus')
        ->and($result['alternatives'][0]['role'])->toBe('process_operator')
        ->and($result['alternatives'][0])->not->toHaveKey('experience');
    foreach ($result['alternatives'] as $candidate) {
        expect($this->releases->explore($candidate)['available'])->toBeTrue();
    }
    foreach ([
        ['company_name' => 'Private'], ['metric' => 'day_rate'], ['country' => 'NL'],
        ['include_outliers' => 'maybe'], ['age' => ['25_34']], ['city' => 'antwerp'],
        ['role' => 'process_operator', 'family' => 'health'], ['year' => '2026.1'],
    ] as $invalid) {
        expect($this->releases->explore($invalid)['available'])->toBeFalse();
    }
    expect($this->releases->wrapped(2026, ['year' => 2025])['available'])->toBeFalse();
});

it('selects one latest eligible observation per series and agrees with PostgreSQL ordered sets', function () {
    $entries = Synthetic::employees(15);
    foreach ($entries as $i => $entry) {
        app(EntryService::class)->save([
            'effective_month' => '2026-10', 'gross' => (string) (3000 + 109 * $i),
        ] + $entry['input'], seriesId: $entry['series_id']);
    }
    $this->releases->publish();
    $result = $this->releases->explore();
    expect($result['sample'])->toBe('10–19')
        ->and($result['p50'])->toEqual(3750)
        ->and($result['p25'])->toBeNull()
        ->and($result['benefits'])->toBe([])
        ->and($this->releases->browse([]))->toBe([])
        ->and($this->releases->explore(['role' => 'process_operator'])['available'])->toBeFalse();
    $sorted = DB::table('metric_facts')->where('metric', 'gross_month')
        ->where('effective_month', '2026-10-01')->orderBy('amount')->pluck('amount')->all();
    foreach ([10, 25, 50, 75, 90] as $percent) {
        $pg = DB::selectOne("SELECT percentile_cont(?::float8) WITHIN GROUP (ORDER BY amount) AS p
            FROM metric_facts WHERE metric = 'gross_month' AND effective_month = '2026-10-01'", [$percent / 100]);
        expect((float) Statistics::percentile($sorted, $percent))->toEqualWithDelta((float) $pg->p, 0.000001);
    }
});
