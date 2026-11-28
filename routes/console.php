<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('aeromonitor:sync')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('aeromonitor:backup')
    ->dailyAt('02:00')
    ->withoutOverlapping();

Schedule::command('aeromonitor:prune')
    ->dailyAt('02:30')
    ->withoutOverlapping();
