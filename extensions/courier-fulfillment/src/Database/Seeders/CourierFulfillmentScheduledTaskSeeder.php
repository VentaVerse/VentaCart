<?php

namespace Extensions\CourierFulfillment\Database\Seeders;

use App\Models\ScheduledTask;
use App\Services\CronExpressionBuilder;
use Illuminate\Database\Seeder;

/**
 * Registers the courier status-poll as a managed scheduled task so it appears in
 * Settings > Scheduled tasks and is driven by the global schedule:run cron, rather
 * than a schedule hardcoded in the service provider.
 *
 * firstOrCreate (like core's ScheduledTaskSeeder): once the row exists the admin
 * owns its schedule/enabled flag; re-seeding never overwrites their edits.
 */
class CourierFulfillmentScheduledTaskSeeder extends Seeder
{
    public function run(): void
    {
        $preset = 'every_n_minutes';
        $params = ['minute' => 10];

        $scheduledTask = ScheduledTask::firstOrCreate(
            ['key' => 'courier_poll_status'],
            [
                'extension' => 'courier-fulfillment',
                'name' => 'Courier Status Polling',
                'command' => 'courier:poll-status',
                'description' => 'Fetches the latest courier status for in-flight (booked, non-terminal) orders from each enabled courier.',
                'schedule_preset' => $preset,
                'schedule_params' => $params,
                'cron_expression' => CronExpressionBuilder::build($preset, $params),
                'enabled' => true,
            ]
        );
        // A row seeded before ownership existed: claim it, touching nothing else.
        if ($scheduledTask->extension === null) {
            $scheduledTask->update(['extension' => 'courier-fulfillment']);
        }
    }
}
