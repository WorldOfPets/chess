<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('chess:sync-clocks')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('chess:analyze-pending --limit=1')
    ->everyTenMinutes()
    ->withoutOverlapping();
