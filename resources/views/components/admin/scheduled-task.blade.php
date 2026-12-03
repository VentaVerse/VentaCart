@props(['key', 'title', 'note' => null])
@php
    // One scheduled task's switch and schedule, on the page of the feature that
    // owns it, drawn as a block of that page's settings form. The row is the
    // same one Settings, Scheduled tasks lists and the schedule:run heartbeat
    // reads; this is a second door, never a copy.
    // The owning extension seeds the row; a missing row renders nothing
    // rather than inventing one here.
    $scheduledTask = \App\Models\ScheduledTask::where('key', $key)->first();
    $heartbeatMissing = $scheduledTask ? \App\Models\ScheduledTask::heartbeatMissing() : false;
    $crontabLine = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
    $tz = config('app.timezone');
    $field = fn (string $name) => 'scheduled_task[' . $key . '][' . $name . ']';
    $param = fn (string $name) => 'scheduled_task[' . $key . '][schedule_params][' . $name . ']';
@endphp
@if ($scheduledTask)
    {{-- A block of the page's settings form, in the kit's settings sheet. --}}
    <div class="task-sheet" x-data="vScheduledTask({{ \Illuminate\Support\Js::from([
            'preset' => $scheduledTask->schedule_preset,
            'params' => $scheduledTask->schedule_params ?: (object) [],
            'runUrl' => route('admin.scheduled-tasks.runNow', $scheduledTask),
        ]) }})">
    <x-ui.settings-sheet :title="$title" :line="$note" :id="'sheet-task-'.$key">
        <x-slot:tools>
            <button type="button" class="btn btn--secondary btn--row" @click="run()" :disabled="running"
                    title="Runs the job as it is saved, not as it is being edited">
                <span x-show="!running">Run now</span>
                <span x-show="running" x-cloak>Running</span>
            </button>
        </x-slot:tools>

        {{-- Heartbeat: a state, not an instruction. Without it an operator switches a job on,
             watches nothing happen, and blames the job. --}}
        @if ($heartbeatMissing)
            <div class="set-sheet__pad" role="status">
                <p class="note note--warn"><x-ui.icon name="alert" />The schedule:run cron is not running on this server.</p>
                <input type="text" readonly value="{{ $crontabLine }}" onclick="this.select()" class="input mono" aria-label="Crontab line">
            </div>
        @endif

        <x-ui.switch :name="$field('enabled')" :label="$scheduledTask->name" :checked="(bool) $scheduledTask->enabled" :id="'task-'.$key.'-enabled'" />

        <div class="set-sheet__pad">
            <div class="grid grid--2">
                <div class="field">
                    <span class="label"><label for="task-{{ $key }}-preset">Frequency</label></span>
                    <select id="task-{{ $key }}-preset" name="{{ $field('schedule_preset') }}" class="select" x-model="preset" @change="onPresetChange()">
                        <option value="every_n_minutes">Every N minutes</option>
                        <option value="hourly">Hourly</option>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>

                {{-- One block per frequency. Inputs outside the chosen block are disabled, and a
                     disabled input does not submit, so the row stores only the parameters its
                     frequency uses. --}}
                <div class="field" x-show="preset === 'every_n_minutes'">
                    <span class="label"><label for="task-{{ $key }}-interval">Interval</label></span>
                    <select id="task-{{ $key }}-interval" name="{{ $param('minute') }}" class="select" x-model.number="params.minute" :disabled="preset !== 'every_n_minutes'">
                        @foreach (\App\Services\CronExpressionBuilder::ALLOWED_MINUTE_INTERVALS as $n)
                            <option value="{{ $n }}">Every {{ $n }} {{ $n === 1 ? 'minute' : 'minutes' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" x-show="preset === 'hourly'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-hourly">Minute of the hour</label></span>
                    <input id="task-{{ $key }}-hourly" type="number" min="0" max="59" step="1" name="{{ $param('minute') }}" class="input mono"
                           x-model.number="params.minute" :disabled="preset !== 'hourly'">
                </div>
                <div class="field" x-show="preset === 'daily'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-daily">Time of day</label></span>
                    <input id="task-{{ $key }}-daily" type="time" class="input mono" :value="time()" @input="setTime($event)">
                    <input type="hidden" name="{{ $param('hour') }}" :value="params.hour" :disabled="preset !== 'daily'">
                    <input type="hidden" name="{{ $param('minute') }}" :value="params.minute" :disabled="preset !== 'daily'">
                </div>
                <div class="field" x-show="preset === 'weekly'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-weekday">Day</label></span>
                    <select id="task-{{ $key }}-weekday" name="{{ $param('day_of_week') }}" class="select" x-model.number="params.day_of_week" :disabled="preset !== 'weekly'">
                        @foreach (\App\Services\CronExpressionBuilder::DAYS_OF_WEEK as $i => $day)
                            <option value="{{ $i }}">{{ $day }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" x-show="preset === 'weekly'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-weekly-time">Time</label></span>
                    <input id="task-{{ $key }}-weekly-time" type="time" class="input mono" :value="time()" @input="setTime($event)">
                    <input type="hidden" name="{{ $param('hour') }}" :value="params.hour" :disabled="preset !== 'weekly'">
                    <input type="hidden" name="{{ $param('minute') }}" :value="params.minute" :disabled="preset !== 'weekly'">
                </div>
                <div class="field" x-show="preset === 'monthly'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-monthday">Day of month</label><button type="button" class="help" data-tip="Capped at 28 so no month is skipped." aria-label="About Day of month">?</button></span>
                    <select id="task-{{ $key }}-monthday" name="{{ $param('day_of_month') }}" class="select" x-model.number="params.day_of_month" :disabled="preset !== 'monthly'">
                        @for ($d = 1; $d <= 28; $d++)
                            <option value="{{ $d }}">{{ $d }}</option>
                        @endfor
                    </select>
                </div>
                <div class="field" x-show="preset === 'monthly'" x-cloak>
                    <span class="label"><label for="task-{{ $key }}-monthly-time">Time</label></span>
                    <input id="task-{{ $key }}-monthly-time" type="time" class="input mono" :value="time()" @input="setTime($event)">
                    <input type="hidden" name="{{ $param('hour') }}" :value="params.hour" :disabled="preset !== 'monthly'">
                    <input type="hidden" name="{{ $param('minute') }}" :value="params.minute" :disabled="preset !== 'monthly'">
                </div>
            </div>
            @error('scheduled_task.' . $key . '.schedule_params.minute')
                <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
            @enderror
            <p class="note note--after">
                <span x-text="preview()"></span>
                <code class="mono" x-text="cron()"></code>
            </p>
            <p class="note note--under">
                @if ($scheduledTask->last_run_at)
                    Last run <span class="mono">{{ $scheduledTask->last_run_at->timezone($tz)->format('M j, Y H:i') }}</span>
                    @if ($scheduledTask->last_run_status === 'failed')
                        <x-ui.badge state="bad">Failed</x-ui.badge>
                    @elseif ($scheduledTask->enabled && $scheduledTask->isUnhealthy())
                        <x-ui.badge state="warn">Overdue</x-ui.badge>
                    @else
                        <x-ui.badge state="good">{{ ucfirst($scheduledTask->last_run_status ?: 'ran') }}</x-ui.badge>
                    @endif
                @else
                    Never run
                @endif
                <span x-show="ran" x-cloak x-text="ran"></span>
            </p>
        </div>
    </x-ui.settings-sheet>
    </div>
@endif
