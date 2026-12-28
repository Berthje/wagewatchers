<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('wagewatchers:prune')->hourly()->withoutOverlapping();
Schedule::command('wagewatchers:publish')->weeklyOn(1, '02:15')->withoutOverlapping();
