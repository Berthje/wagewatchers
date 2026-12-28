<?php

use App\Console\Commands\PublishStatistics;
use App\Domain\Publications\ReleasePolicy;
use Illuminate\Support\Facades\Schedule;

Schedule::command('wagewatchers:prune')->hourly()->withoutOverlapping();
Schedule::command('wagewatchers:rates')->weekdays()->dailyAt('17:15')->timezone('Europe/Brussels')->withoutOverlapping();
Schedule::command('wagewatchers:publish')->dailyAt('00:00')->timezone(ReleasePolicy::EDITION_ZONE)
    ->when(static fn () => PublishStatistics::due(opening: true))
    ->createMutexNameUsing('wagewatchers:publisher')->withoutOverlapping(120);
Schedule::command('wagewatchers:publish')->weeklyOn(1, '02:15')
    ->when(static fn () => PublishStatistics::due(opening: false))
    ->createMutexNameUsing('wagewatchers:publisher')->withoutOverlapping(120);
Schedule::command('wagewatchers:publish --if-revoked')->everyFiveMinutes()
    ->createMutexNameUsing('wagewatchers:publisher')->withoutOverlapping(15);
