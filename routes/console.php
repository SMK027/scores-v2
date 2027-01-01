<?php

use Illuminate\Support\Facades\Schedule;

// Planificateur (cron du conteneur : `php artisan schedule:run` chaque minute)
Schedule::command('scores:purge-spaces')->everyMinute()->withoutOverlapping();
Schedule::command('scores:archive-logs')->daily();
Schedule::command('scores:purge-idempotency-keys')->dailyAt('04:10');
Schedule::command('scores:rebuild-player-stats')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('scores:error-digest')->hourly()->withoutOverlapping();
// Pouls du planificateur, lu par la vérification de santé (App\Monitoring\HealthCheck).
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever(\App\Monitoring\HealthCheck::SCHEDULER_KEY, time()))
    ->everyMinute()->name('monitoring-heartbeat');
Schedule::command('scores:process-account-deletions')->dailyAt('00:10')->withoutOverlapping();
