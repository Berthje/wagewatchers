<?php

declare(strict_types=1);

use App\Domain\Publications\DisclosurePartition;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

it('shows protected adoption only on the matching single group and never publishes an implied package', function () {
    $this->travelTo(Carbon::parse('2026-04-15 09:00:00 UTC'));
    $entries = Synthetic::employees(200, fn ($i) => [
        'sector' => $i % 2 === 0 ? 'technology' : 'manufacturing',
        'gross' => (string) (3000 + 10 * intdiv($i, 2)),
        'benefits' => [
            'insurance' => ['present' => ($i % 10) < 6],
            'company_car' => ['present' => ($i % 10) < 5],
        ],
    ]);
    // Deliberately blocked intersections of 5/10 in each sector. Insurance
    // has 60/100 respondents per sector, company car has 40/100 or 60/100.
    $ledger = new DisclosurePartition;
    foreach (array_chunk($entries, 10) as $class) {
        $members = [];
        foreach ($class as $entry) {
            $members[$entry['series_id']] = hash('sha256', $entry['revision_id']);
        }
        expect($ledger->admit($members))->toBeTrue();
    }
    foreach ($ledger->classes() as $id => $size) {
        DB::table('publication_classes')->insert(compact('id', 'size'));
    }
    DB::table('publication_members')->insert(iterator_to_array($ledger->memberships()));
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $service = app(ReleaseService::class);
    $service->publish();
    $country = $service->explore();
    expect($country['benefit_ranges'])->toBe(['insurance' => [50, 75]])
        ->and($country['benefits'])->toBe([])
        ->and($country['benefit_samples'])->toBe([])
        ->and($country['typical'])->toEqual(['experience' => '3_5', 'weekly_hours' => '38_39', 'age' => '25_34']);
    foreach (['technology' => [50, 75], 'manufacturing' => [25, 50]] as $sector => $car) {
        $f = compact('sector');
        $detail = $service->listing($f, null, ['role', 'experience']);
        $group = $detail['report'];
        expect($group)->toHaveKey('median_band')
            ->and($group['p50'])->toBeNull()
            ->and($group['benefit_ranges'])->toEqual(['insurance' => [50, 75], 'company_car' => $car])
            ->and($detail['rows']['selection']['benefit_ranges'])->toEqual($group['benefit_ranges'])
            ->and($service->browse([], 'sector')[$sector]['benefit_ranges'])->toEqual($group['benefit_ranges'])
            ->and($service->explore($f + ['benefit' => 'insurance'])['available'])->toBeFalse();
    }
    foreach ([$service->wrapped(2026), $service->explore(['include_outliers' => true]), $service->explore(['metric' => 'gross_fte_month'])] as $other) {
        expect($other)->not->toHaveKey('benefit_ranges')->and($other)->not->toHaveKey('typical');
    }
});
