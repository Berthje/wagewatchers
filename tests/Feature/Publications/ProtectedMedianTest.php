<?php

declare(strict_types=1);

use App\Domain\Publications\DisclosurePartition;
use App\Domain\Publications\ReleaseService;
use App\Domain\Publications\Statistics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

it('offers a bounded one-way comparison without splitting prior disclosure classes or sharing it with other scopes', function () {
    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    $entries = Synthetic::employees(120, fn ($i) => [
        'sector' => ($i % 2 === 0) ? 'technology' : 'manufacturing',
        'weekly_hours' => ($i % 2 === 0) ? '38' : '35',
        'full_time_hours' => ($i % 2 === 0) ? '38' : '35',
        'gross' => (string) (3000 + 20 * intdiv($i, 2)),
    ]);

    // Each prior class contains five people from each sector. Neither sector can
    // be released as a point estimate, even by filtering to whole classes.
    $ledger = new DisclosurePartition;
    $technology = [];
    foreach (array_chunk($entries, 10) as $class) {
        $members = [];
        foreach ($class as $index => $entry) {
            $members[$entry['series_id']] = hash('sha256', $entry['revision_id']);
            if ($index % 2 === 0) {
                $technology[$entry['series_id']] = $members[$entry['series_id']];
            }
        }
        expect($ledger->admit($members))->toBeTrue();
    }
    expect($ledger->admit($technology))->toBeFalse()
        ->and($ledger->wholeGroups($technology))->toBe([]);
    foreach ($ledger->classes() as $id => $size) {
        DB::table('publication_classes')->insert(compact('id', 'size'));
    }
    DB::table('publication_members')->insert(iterator_to_array($ledger->memberships()));
    $history = static fn () => [
        DB::table('publication_classes')->orderBy('id')->get()->toJson(),
        DB::table('publication_members')->orderBy('series_id')->get()->toJson(),
    ];
    $before = $history();

    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $service = app(ReleaseService::class);
    $first = $service->publish();
    $selection = ['sector' => 'technology'];
    $report = $service->explore($selection);
    expect($history())->toBe($before)
        ->and($service->explore()['p50'])->toEqual(3600)
        ->and($report['available'])->toBeTrue()
        ->and($report['release'])->toBe($first)
        ->and($report['median_band'])->toBe([3400, 3800])
        ->and($report['by_experience'])->toBe([])
        ->and($report['options']['include_outliers'])->toBe([false])
        ->and(array_intersect_key($report, Statistics::EMPTY))->toEqual(['sample' => '50+'] + Statistics::EMPTY);
    // The hour and sector groups coincide in this fixture. Their intersection
    // must not become selectable simply because each one-way result is valid.
    $hours = ['weekly_hours' => '38_39'];
    expect($service->explore($hours)['median_band'])->toBe($report['median_band'])
        ->and($service->explore($selection + $hours)['available'])->toBeFalse()
        ->and($service->browse($selection, 'weekly_hours'))->toBe([]);
    $sectors = $service->listing([], 'sector', ['sector']);
    $selected = $service->listing($selection, null, ['role', 'experience']);
    expect($sectors['axes'])->toContain('sector')
        ->and($sectors['rows']['technology']['median_band'])->toBe($report['median_band'])
        ->and($sectors['rows']['technology']['p50'])->toBeNull()
        ->and(array_keys($selected['rows']))->toBe(['selection'])
        ->and($selected['rows']['selection']['median_band'])->toBe($report['median_band'])
        ->and($service->explore($selection + ['metric' => 'gross_year']))->toHaveKey('median_band');

    // With no statistical outliers, the two headline views share the same summary.
    // Their pages and option indexes must still distinguish the ordinary-only band.
    expect($service->explore(['include_outliers' => true])['available'])->toBeTrue()
        ->and($service->browse(['include_outliers' => true], 'sector'))->toBe([])
        ->and($service->wrapped(2026)['available'])->toBeTrue()
        ->and($service->wrapped(2026, $selection)['available'])->toBeFalse();
    foreach ([['include_outliers' => true], ['role' => 'process_operator'], ['metric' => 'gross_fte_month'], ['metric' => 'tc_year']] as $extra) {
        $unavailable = $service->explore($selection + $extra);
        expect($unavailable['available'])->toBeFalse()
            ->and($unavailable)->not->toHaveKey('median_band');
    }

    $private = DB::table('publication_bands')->orderBy('selection')->get();
    expect($private)->toHaveCount(8);
    foreach ($private as $range) {
        expect(array_sum(json_decode($range->buckets, true, flags: JSON_THROW_ON_ERROR)))->toBe(60);
    }
    $public = DB::table('publication_pages')->pluck('payload')->implode('')
        .DB::table('publication_snapshots')->value('projection');
    expect($public)->not->toContain('buckets', $entries[0]['series_id'], $entries[0]['revision_id'], hash('sha256', $entries[0]['revision_id']));

    ReleaseService::invalidate();
    expect($service->explore($selection)['available'])->toBeFalse()
        ->and(DB::table('publication_pages')->count())->toBe(0)
        ->and(DB::table('publication_bands')->orderBy('selection')->get())->toEqual($private);
    $next = $service->rebuildRevoked();
    $restored = $service->explore($selection);
    expect($next)->not->toBe($first)
        ->and($restored['release'])->toBe($next)
        ->and($restored['median_band'])->toBe($report['median_band'])
        ->and($history())->toBe($before);
});
