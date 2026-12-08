<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tms:generate-scheduled-tasks')
    ->everyMinute()
    ->withoutOverlapping();
