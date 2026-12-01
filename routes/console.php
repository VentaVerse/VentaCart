<?php

use App\Models\ScheduledTask;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ==========================================================================
// Default scheduled tasks, managed in the admin (Settings > Scheduled tasks).
// Each enabled row registers its command with the scheduler using the
// cron_expression stored in DB. Admins edit schedule and enabled flag
// through the admin UI; routes/console.php stays untouched.
//
// The try/catch is deliberate: on a fresh install, Artisan boots this file
// before `php artisan migrate` creates the scheduled_tasks table. Without the
// guard, every artisan command would crash. When the table is missing we
// silently register nothing and let the admin finish installation.
// ==========================================================================
try {
    ScheduledTask::runnable()->get()->each(function (ScheduledTask $scheduledTask) {
        $outputLog = $scheduledTask->outputLogPath();
        @mkdir(dirname($outputLog), 0775, true);

        Schedule::command($scheduledTask->command)
            ->cron($scheduledTask->cron_expression)
            ->withoutOverlapping()
            ->sendOutputTo($outputLog)
            ->onSuccess(function () use ($scheduledTask, $outputLog) {
                $scheduledTask->recordRun('success', @file_get_contents($outputLog) ?: null);
            })
            ->onFailure(function () use ($scheduledTask, $outputLog) {
                $scheduledTask->recordRun('failed', @file_get_contents($outputLog) ?: null);
            });
    });
} catch (\Throwable $e) {
    Log::error('Scheduled task scheduler registration failed', ['error' => $e->getMessage()]);
}
