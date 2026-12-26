<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('seatline:tick')->everyMinute();
Schedule::command('seatline:prune')->dailyAt('08:00');
