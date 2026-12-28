<?php

declare(strict_types=1);

use App\Domain\Publications\ReleaseService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

/** Inspect the real Laravel cron expression and overlap filters, without spawning a second test database process. */
function scheduledPublisher(string $instant): bool
{
    test()->travelTo(CarbonImmutable::parse($instant));
    $due = app(Schedule::class)->dueEvents(app())->filter(
        static fn (Event $event) => str_contains($event->command, 'wagewatchers:publish')
            && ! str_contains($event->command, '--if-revoked')
            && $event->filtersPass(app())
    );
    expect($due->count())->toBeLessThanOrEqual(1);

    return $due->isNotEmpty();
}

it('opens on 20 December, keeps the Jan–Nov distribution and resumes the Monday schedule', function () {
    $this->travelTo(CarbonImmutable::parse('2026-04-15T12:00:00Z'));
    Synthetic::employees(20);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T12:00:00Z'));
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    $service = app(ReleaseService::class);
    expect($service->wrapped(2026)['available'])->toBeFalse()
        ->and(scheduledPublisher('2026-12-18T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-19T22:59:59Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-19T23:00:00Z'))->toBeTrue();
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect($service->wrapped(2026)['available'])->toBeTrue()
        ->and($service->wrapped(2026)['period'])->toBe(['from' => '2026-01', 'to' => '2026-11'])
        ->and(scheduledPublisher('2026-12-20T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-21T02:15:00Z'))->toBeTrue();
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect(scheduledPublisher('2026-12-22T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-01-04T02:15:00Z'))->toBeTrue()
        ->and(scheduledPublisher('2027-01-09T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-01-11T02:15:00Z'))->toBeTrue();
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect($service->wrapped(2026)['available'])->toBeTrue()
        ->and(DB::table('publication_editions')->where('edition', 2026)->count())->toBe(1);
});

it('catches a missed midnight once and does not retry a successful empty release', function () {
    expect(scheduledPublisher('2026-12-19T23:00:00Z'))->toBeTrue()
        ->and(scheduledPublisher('2026-12-20T00:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-20T23:00:00Z'))->toBeTrue();
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect(DB::table('publication_state')->value('active_id'))->toBeNull()
        ->and(scheduledPublisher('2026-12-21T02:15:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-21T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2026-12-28T02:15:00Z'))->toBeTrue()
        ->and(scheduledPublisher('2027-01-08T23:00:00Z'))->toBeFalse();
});

it('recognizes a prior-season batch as stale and avoids a second launch when December 20 is Monday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22T23:00:00Z'));
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect(scheduledPublisher('2027-01-09T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-12-19T23:00:00Z'))->toBeTrue();
    $this->artisan('wagewatchers:publish')->assertSuccessful();
    expect(scheduledPublisher('2027-12-20T02:15:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-12-27T02:15:00Z'))->toBeTrue();
});

it('allows a final recovery at the start of January 9 and none from January 10', function () {
    expect(scheduledPublisher('2027-01-08T23:00:00Z'))->toBeTrue()
        ->and(scheduledPublisher('2027-01-09T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-01-10T23:00:00Z'))->toBeFalse()
        ->and(scheduledPublisher('2027-07-14T22:00:00Z'))->toBeFalse();
});
