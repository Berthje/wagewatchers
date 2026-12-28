<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('wagewatchers:prune')->hourly()->withoutOverlapping();
Schedule::command('wagewatchers:rates')->weekdays()->dailyAt('17:15')->timezone('Europe/Brussels')->withoutOverlapping();
Schedule::command('wagewatchers:publish')->weeklyOn(1, '02:15')->withoutOverlapping();
Schedule::command('wagewatchers:publish --if-revoked')->everyFiveMinutes()->withoutOverlapping(15);
