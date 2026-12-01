<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduledTaskUpdateRequest;
use App\Models\ScheduledTask;
use App\Services\CronExpressionBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class ScheduledTaskController extends Controller
{
    public function update(ScheduledTaskUpdateRequest $request, ScheduledTask $scheduledTask): JsonResponse
    {
        $preset = $request->input('schedule_preset');
        $params = $request->input('schedule_params', []);

        // Form inputs arrive as strings — coerce numeric params to int for
        // consistent JSON storage and matching with CronExpressionBuilder.
        $params = array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $params);

        $scheduledTask->update([
            'schedule_preset' => $preset,
            'schedule_params' => $params,
            'cron_expression' => CronExpressionBuilder::build($preset, $params),
        ]);

        return response()->json([
            'success' => true,
            'scheduled_task' => $this->toArray($scheduledTask->fresh()),
        ]);
    }

    /** One save for every task's on switch. */
    public function updateAll(\Illuminate\Http\Request $request)
    {
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.enabled' => ['boolean'],
        ]);

        $scheduledTasks = ScheduledTask::whereIn('id', array_keys($validated['rows']))->get()->keyBy('id');
        foreach ($validated['rows'] as $id => $row) {
            $scheduledTasks->get((int) $id)?->update([
                'enabled' => filter_var($row['enabled'] ?? false, FILTER_VALIDATE_BOOL),
            ]);
        }

        return redirect()->route('admin.scheduled-tasks.index')->with('success', 'Scheduled tasks saved.');
    }

    public function toggle(ScheduledTask $scheduledTask): JsonResponse
    {
        $scheduledTask->update(['enabled' => !$scheduledTask->enabled]);

        return response()->json([
            'success' => true,
            'enabled' => $scheduledTask->enabled,
            'message' => $scheduledTask->name . ' ' . ($scheduledTask->enabled ? 'enabled.' : 'disabled.'),
        ]);
    }

    /**
     * Manually trigger a scheduled task's artisan command.
     *
     * Runs synchronously — blocks the HTTP request for the command's duration.
     * Safe for Venta's commands which finish in seconds (currency:update,
     * sitemap:generate, stock:notify, etc.). If a future command becomes
     * long-running, wrap it in a queue job and ->dispatch() it from its handle().
     */
    public function runNow(ScheduledTask $scheduledTask): JsonResponse
    {
        if (!$scheduledTask->enabled) {
            return response()->json([
                'success' => false,
                'message' => 'Turn the task on first. A task that is off cannot be run by hand.',
            ], 422);
        }

        // Cap the single-invocation runtime at 5 minutes so a wedged command
        // doesn't hold an HTTP worker indefinitely. Most Venta commands finish
        // well under this.
        @set_time_limit(300);

        try {
            Artisan::call($scheduledTask->command);
            $output = Artisan::output();
            $scheduledTask->recordRun('success', $output);

            return response()->json([
                'success' => true,
                'message' => "Ran {$scheduledTask->command} successfully.",
                'output' => $output,
            ]);
        } catch (\Throwable $e) {
            Log::error("Scheduled task run failed: {$scheduledTask->command}", ['error' => $e->getMessage()]);
            $scheduledTask->recordRun('failed', $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Command failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function toArray(ScheduledTask $a): array
    {
        return [
            'id' => $a->id,
            'key' => $a->key,
            'name' => $a->name,
            'command' => $a->command,
            'schedule_preset' => $a->schedule_preset,
            'schedule_params' => $a->schedule_params,
            'cron_expression' => $a->cron_expression,
            'schedule_description' => $a->schedule_description,
            'enabled' => $a->enabled,
            'last_run_at' => $a->last_run_at?->toIso8601String(),
            'last_run_status' => $a->last_run_status,
        ];
    }
}
