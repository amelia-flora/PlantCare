<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('reminders:scan')->everyMinute()->withoutOverlapping(5);
