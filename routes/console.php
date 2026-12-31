<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('almirah:sweep')->hourly()->withoutOverlapping();
