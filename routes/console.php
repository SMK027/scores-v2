<?php

use Illuminate\Support\Facades\Schedule;

// Planificateur (cron du conteneur : `php artisan schedule:run` chaque minute)
Schedule::command('scores:purge-spaces')->everyMinute()->withoutOverlapping();
Schedule::command('scores:archive-logs')->daily();
Schedule::command('scores:rebuild-player-stats')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('scores:process-account-deletions')->dailyAt('00:10')->withoutOverlapping();
