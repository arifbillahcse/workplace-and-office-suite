<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune')->daily()->withoutOverlapping();
Schedule::command('groupware:backup')->dailyAt('02:15')->withoutOverlapping()->onOneServer();
