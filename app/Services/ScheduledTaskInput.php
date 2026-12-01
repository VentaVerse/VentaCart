<?php

namespace App\Services;

use App\Http\Requests\Admin\ScheduledTaskUpdateRequest;
use App\Models\ScheduledTask;
use Illuminate\Support\Facades\Validator;

/**
 * Saves a scheduled task's switch and schedule from an extension's OWN settings
 * form, so the control can live where the feature lives (owner ruling,
 * 2026-08-30) while the row stays the one the global Scheduled tasks page and
 * the schedule:run heartbeat read.
 *
 * The form carries the fields under scheduled_task[<key>][enabled |
 * schedule_preset | schedule_params][...], which is what x-admin.scheduled-task
 * renders. A controller validates the whole request first (its own keys),
 * then hands the request input here for the scheduled task part.
 */
class ScheduledTaskInput
{
    /**
     * @param  array<string, mixed>  $input  the request's full input
     * @return ScheduledTask|null the row written, or null when the form carried
     *   nothing for this key (the panel was not on the page)
     *
     * @throws \Illuminate\Validation\ValidationException with the errors keyed
     *   scheduled_task.<key>.<field>, so they land beside the fields that raised them
     */
    public static function apply(string $key, array $input): ?ScheduledTask
    {
        $fields = $input['scheduled_task'][$key] ?? null;
        if (! is_array($fields)) {
            return null;
        }

        $scheduledTask = ScheduledTask::where('key', $key)->first();
        if (! $scheduledTask) {
            return null;
        }

        $prefix = "scheduled_task.{$key}.";
        Validator::make($input, ScheduledTaskUpdateRequest::rulesFor($fields['schedule_preset'] ?? null, $prefix))->validate();

        $preset = (string) $fields['schedule_preset'];
        $params = array_map('intval', (array) ($fields['schedule_params'] ?? []));

        $scheduledTask->update([
            'schedule_preset' => $preset,
            'schedule_params' => $params,
            'cron_expression' => CronExpressionBuilder::build($preset, $params),
            'enabled'         => filter_var($fields['enabled'] ?? $scheduledTask->enabled, FILTER_VALIDATE_BOOL),
        ]);

        return $scheduledTask;
    }
}
