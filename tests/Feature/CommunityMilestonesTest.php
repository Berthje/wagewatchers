<?php

use App\Support\CommunityMilestones;
use Illuminate\Support\Carbon;

it('keeps coarse archive landmarks separate from the current salary selection', function () {
    $this->travelTo(Carbon::parse('2026-07-14 08:00:00'));
    config(['app.past_milestones' => '2025-12=400,2026-03=700,2026-06=1100']);

    expect(CommunityMilestones::approved())->toBe([
        ['month' => '2025-12', 'minimum' => 400],
        ['month' => '2026-03', 'minimum' => 700],
        ['month' => '2026-06', 'minimum' => 1100],
    ]);

    config(['app.preview' => true]);
    expect(CommunityMilestones::approved())->toBe([]);
});

it('does not expose malformed, precise, non-monotone or future archive data', function ($value) {
    config(['app.past_milestones' => $value]);
    expect(CommunityMilestones::approved())->toBe([]);
})->with([
    null, '', '2025-06=400,2025-09=600,2025-12=707',
    '2025-06=400,2025-09=600,2025-12=600',
    '2025-06=400,2025-09=600,2025-06=900',
    '2025-06=400,2025-09=600,2099-12=900',
    '2025-06=400,2025-09=600,free text',
    '2025-06=400,2025-09=600',
]);
