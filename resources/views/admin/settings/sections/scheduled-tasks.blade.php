@php
    $tz = config('app.timezone', 'UTC');
    $daysOfWeek = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $crontabLine = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
    $lastRun = $scheduledTasks->max('last_run_at');
    $heartbeatMissing = \App\Models\ScheduledTask::heartbeatMissing();
@endphp
{{-- Scheduled tasks: the one line the server's cron runs, and the tasks it starts. Each task is a
     row: its name (which opens its timetable) with its last run under it, its timetable, and its
     on switch; the switches save together from the header or the save bar. The row menu runs it
     now (behind the kit's confirm, only while it is on) or edits its timetable, which saves on its
     own. --}}
<x-admin.settings-shell active="scheduled-tasks">
    @if ($scheduledTasks->isNotEmpty())
        <x-slot:actions>
            <x-ui.save-actions form="tasks-form" />
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar form="tasks-form" />
        </x-slot:savebar>
    @endif
    {{-- None of the tasks run at all unless this line is in the server's crontab. --}}
    <x-ui.settings-sheet title="Cron line" line="Add this line to your hosting panel once. Every scheduled task runs from it.">
        <div class="set-sheet__pad">
            <div class="set-code">
                <textarea id="cron-line" class="set-code__text" rows="1" readonly aria-label="Cron line" spellcheck="false" data-select-all>{{ $crontabLine }}</textarea>
                <x-ui.button size="row" icon="copy" data-copy="cron-line">Copy</x-ui.button>
            </div>
            <p class="note">
                @if ($heartbeatMissing)
                    <span class="badge badge--warn">Not running</span>
                    {{ $lastRun ? 'No task has run since '.\Illuminate\Support\Carbon::parse($lastRun)->timezone($tz)->format('M j, Y H:i').'.' : 'No task has run yet.' }}
                    Check that the line is in the server's crontab.
                @else
                    <span class="badge badge--good">Running</span>
                    Last run {{ \Illuminate\Support\Carbon::parse($lastRun)->timezone($tz)->format('M j, Y H:i') }}.
                @endif
            </p>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Tasks" :line="'Each task runs on its own timetable. Times are in '.$tz.'.'">
        <div class="set-tasks" x-data="scheduledTasksTab({
                updateUrlTemplate: @js(route('admin.scheduled-tasks.update', ['scheduledTask' => '__ID__'])),
                runUrlTemplate: @js(route('admin.scheduled-tasks.runNow', ['scheduledTask' => '__ID__'])),
            })">
            @if ($scheduledTasks->isEmpty())
                <x-ui.empty icon="history" title="No scheduled tasks yet" line="Tasks that core and the extensions register show here." />
            @else
                <x-ui.form id="tasks-form" mode="supplied" method="PUT" :action="route('admin.scheduled-tasks.update-all')">
                    <div class="tscroll">
                        <table class="table table--phone-columns table-tasks">
                            <caption class="sr-only">Scheduled tasks</caption>
                            <thead>
                                <tr>
                                    <th>Task</th>
                                    <th class="hide-phone">Runs</th>
                                    <th class="col-status">On</th>
                                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($scheduledTasks as $scheduledTask)
                                    @php
                                        // A plain PHP array handed to @js(): the one path that escapes
                                        // correctly for a JS expression position.
                                        $editPayload = [
                                            'id' => $scheduledTask->id,
                                            'name' => $scheduledTask->name,
                                            'command' => $scheduledTask->command,
                                            'schedule_preset' => $scheduledTask->schedule_preset,
                                            'schedule_params' => $scheduledTask->schedule_params ?: (object) [],
                                            'cron_expression' => $scheduledTask->cron_expression,
                                        ];
                                        $held = $scheduledTask->heldByDisabledExtension();
                                    @endphp
                                    <tr data-task="{{ $scheduledTask->id }}" x-data="{ enabled: @js((bool) $scheduledTask->enabled), running: false }" x-bind:class="{ 'is-off': !enabled }">
                                        <td class="who">
                                            <span class="who__line">
                                                <button type="button" class="rowlink task-name" data-open="task-editor" x-on:click="openEditor(@js($editPayload))">{{ $scheduledTask->name }}</button>
                                                @if ($scheduledTask->description)
                                                    <button type="button" class="help" data-tip="{{ $scheduledTask->description }}" aria-label="About {{ $scheduledTask->name }}: {{ $scheduledTask->description }}">?</button>
                                                @endif
                                            </span>
                                            <span class="who__sub">
                                                <span class="task-runs-phone">{{ $scheduledTask->schedule_description }}</span>
                                                @if ($held)
                                                    <x-ui.badge state="neutral" :title="'Runs again when the '.$held.' extension is enabled'">Off with {{ $held }}</x-ui.badge>
                                                @elseif ($scheduledTask->last_run_status === 'success')
                                                    <x-ui.badge state="good">Success</x-ui.badge>
                                                @elseif ($scheduledTask->last_run_status === 'failed')
                                                    <x-ui.badge state="bad">Failed</x-ui.badge>
                                                @elseif ($scheduledTask->last_run_status === 'running')
                                                    <x-ui.badge state="warn">Running</x-ui.badge>
                                                @else
                                                    <x-ui.badge state="neutral">Never run</x-ui.badge>
                                                @endif
                                                @if ($scheduledTask->last_run_at)
                                                    <span class="mono">{{ $scheduledTask->last_run_at->timezone($tz)->format('M j, Y H:i') }}</span>
                                                @endif
                                            </span>
                                        </td>
                                        <td class="hide-phone">
                                            {{ $scheduledTask->schedule_description }}
                                            <span class="rowsub mono">{{ $scheduledTask->cron_expression }}</span>
                                        </td>
                                        <td class="col-status">
                                            <label class="switch">
                                                <input type="hidden" name="rows[{{ $scheduledTask->id }}][enabled]" value="0">
                                                <input type="checkbox" role="switch" name="rows[{{ $scheduledTask->id }}][enabled]" value="1" x-model="enabled"
                                                    @checked($scheduledTask->enabled) aria-label="{{ $scheduledTask->name }} enabled">
                                                <span class="switch__track" aria-hidden="true"></span>
                                            </label>
                                        </td>
                                        <td class="col-menu">
                                            <x-ui.row-menu :label="'Actions for '.$scheduledTask->name" :id="'task-menu-'.$scheduledTask->id">
                                                <x-ui.menu-item icon="activity" x-bind:disabled="!enabled || running"
                                                    x-bind:title="enabled ? '' : 'Enable this scheduled task to run it manually'"
                                                    data-confirm="Run this scheduled task now?"
                                                    :data-confirm-text="$scheduledTask->command.' runs immediately, on top of its schedule. It can take up to five minutes and does everything a scheduled run does, including sending any email it sends.'"
                                                    data-confirm-label="Run now"
                                                    x-on:click="runNow({{ $scheduledTask->id }}, {{ \Illuminate\Support\Js::from($scheduledTask->command) }}, $data)"><span x-text="running ? 'Running…' : 'Run now'">Run now</span></x-ui.menu-item>
                                                <x-ui.menu-item icon="history" data-open="task-editor" x-on:click="openEditor({{ \Illuminate\Support\Js::from($editPayload) }})">Edit timetable</x-ui.menu-item>
                                            </x-ui.row-menu>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.form>
            @endif

            {{-- The timetable editor, filled from the row whose Edit was pressed; it saves on its own. --}}
            <x-ui.modal id="task-editor" title="Edit timetable">
                <div class="task-edit">
                    <p class="task-edit__what"><strong x-text="editor.name"></strong> <span class="mono" x-text="editor.command"></span></p>

                    <div class="field">
                        <span class="label"><label for="task-edit-preset">Frequency</label></span>
                        <select class="select" id="task-edit-preset" x-model="editor.preset" x-on:change="onPresetChange()">
                            <option value="every_n_minutes">Every N minutes</option>
                            <option value="hourly">Hourly</option>
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                        </select>
                    </div>

                    <div class="field" x-show="editor.preset === 'every_n_minutes'">
                        <span class="label"><label for="task-edit-interval">Interval</label></span>
                        <select class="select" id="task-edit-interval" x-model.number="editor.params.minute">
                            <template x-for="n in [1, 5, 10, 15, 20, 30]" :key="n">
                                <option x-bind:value="n" x-text="'Every ' + n + ' minute' + (n === 1 ? '' : 's')"></option>
                            </template>
                        </select>
                        <p class="note note--under" x-show="editor.params.minute === 1">Fires every minute and puts steady load on the server. Only for time-sensitive tasks.</p>
                    </div>

                    <div class="field" x-show="editor.preset === 'hourly'">
                        <span class="label"><label for="task-edit-minute">Minute of the hour (0-59)</label></span>
                        <input type="number" min="0" max="59" step="1" class="input mono" id="task-edit-minute" x-model.number="editor.params.minute">
                    </div>

                    <div class="field" x-show="editor.preset === 'daily'">
                        <span class="label"><label for="task-edit-daily">Time of day</label></span>
                        <input type="time" class="input mono" id="task-edit-daily" x-bind:value="formatTime(editor.params.hour, editor.params.minute)" x-on:input="setTimeFromEvent($event)">
                    </div>

                    <div class="grid task-edit__pair" x-show="editor.preset === 'weekly'">
                        <div class="field">
                            <span class="label"><label for="task-edit-dow">Day</label></span>
                            <select class="select" id="task-edit-dow" x-model.number="editor.params.day_of_week">
                                @foreach ($daysOfWeek as $i => $day)
                                    <option value="{{ $i }}">{{ $day }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <span class="label"><label for="task-edit-weekly">Time</label></span>
                            <input type="time" class="input mono" id="task-edit-weekly" x-bind:value="formatTime(editor.params.hour, editor.params.minute)" x-on:input="setTimeFromEvent($event)">
                        </div>
                    </div>

                    <div class="grid task-edit__pair" x-show="editor.preset === 'monthly'">
                        <div class="field">
                            <span class="label">
                                <label for="task-edit-dom">Day of month</label>
                                <button type="button" class="help" data-tip="Capped at 28 to avoid month-end gaps." aria-label="About Day of month: capped at 28 to avoid month-end gaps.">?</button>
                            </span>
                            <select class="select" id="task-edit-dom" x-model.number="editor.params.day_of_month">
                                <template x-for="d in 28" :key="d">
                                    <option x-bind:value="d" x-text="d"></option>
                                </template>
                            </select>
                        </div>
                        <div class="field">
                            <span class="label"><label for="task-edit-monthly">Time</label></span>
                            <input type="time" class="input mono" id="task-edit-monthly" x-bind:value="formatTime(editor.params.hour, editor.params.minute)" x-on:input="setTimeFromEvent($event)">
                        </div>
                    </div>

                    <div class="task-edit__preview">
                        <span class="label">Preview</span>
                        <span x-text="previewText()"></span>
                        <span class="mono ink-3" x-text="previewCron()"></span>
                    </div>

                    <p class="field__error" x-show="editor.error" x-text="editor.error"></p>
                </div>
                <x-slot:foot>
                    <x-ui.button data-close>Cancel</x-ui.button>
                    <x-ui.button variant="primary" x-on:click="saveEditor()" x-bind:disabled="editor.saving"><span x-text="editor.saving ? 'Saving…' : 'Save timetable'">Save timetable</span></x-ui.button>
                </x-slot:foot>
            </x-ui.modal>
        </div>
    </x-ui.settings-sheet>

    @push('scripts')
    <script>
        window.scheduledTasksTab = function (config) {
            return {
                updateUrlTemplate: config.updateUrlTemplate,
                runUrlTemplate: config.runUrlTemplate,

                editor: {
                    saving: false,
                    error: null,
                    id: null,
                    name: '',
                    command: '',
                    preset: 'daily',
                    params: { hour: 0, minute: 0, day_of_week: 0, day_of_month: 1 },
                },

                urlFor(template, id) {
                    return template.replace('__ID__', id);
                },

                toast(text, ok = true) {
                    window.Alpine.store('toasts').push(text, ok ? 'good' : 'bad');
                },

                // Run from the row menu once the kit's confirm says so; row is the row's own
                // Alpine data, which owns `running`.
                async runNow(id, command, row) {
                    row.running = true;
                    this.toast('Running ' + command + '… This can take up to 5 minutes.');
                    try {
                        const res = await fetch(this.urlFor(this.runUrlTemplate, id), {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.success) {
                            const msg = data.message || ('HTTP ' + res.status);
                            this.toast(command + ' failed: ' + msg + (data.output ? ': ' + data.output.slice(0, 150) : ''), false);
                        } else {
                            this.toast(command + ' completed' + (data.message ? ': ' + data.message : '') + (data.output ? ': ' + data.output.slice(0, 150) : ''));
                        }
                    } catch (e) {
                        this.toast('Run failed: ' + (e.message || 'Network error'), false);
                    } finally {
                        row.running = false;
                    }
                },

                openEditor(task) {
                    this.editor.id = task.id;
                    this.editor.name = task.name;
                    this.editor.command = task.command;
                    this.editor.preset = task.schedule_preset;
                    this.editor.error = null;

                    const p = task.schedule_params || {};
                    this.editor.params = {
                        minute: typeof p.minute === 'number' ? p.minute : (task.schedule_preset === 'every_n_minutes' ? 15 : 0),
                        hour: typeof p.hour === 'number' ? p.hour : 0,
                        day_of_week: typeof p.day_of_week === 'number' ? p.day_of_week : 0,
                        day_of_month: typeof p.day_of_month === 'number' ? p.day_of_month : 1,
                    };
                },

                onPresetChange() {
                    if (this.editor.preset === 'every_n_minutes') {
                        const allowed = [1, 5, 10, 15, 20, 30];
                        if (!allowed.includes(this.editor.params.minute)) {
                            this.editor.params.minute = 15;
                        }
                    }
                },

                formatTime(h, m) {
                    const pad = (n) => String(n).padStart(2, '0');
                    return pad(h || 0) + ':' + pad(m || 0);
                },

                setTimeFromEvent(evt) {
                    const v = evt.target.value || '00:00';
                    const [h, m] = v.split(':').map(Number);
                    this.editor.params.hour = isNaN(h) ? 0 : h;
                    this.editor.params.minute = isNaN(m) ? 0 : m;
                },

                previewText() {
                    const p = this.editor.params;
                    const pad = (n) => String(n).padStart(2, '0');
                    const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
                    switch (this.editor.preset) {
                        case 'every_n_minutes':
                            return p.minute === 1 ? 'Runs every minute.' : 'Runs every ' + p.minute + ' minutes.';
                        case 'hourly':
                            return 'Runs hourly at minute ' + p.minute + '.';
                        case 'daily':
                            return 'Runs daily at ' + pad(p.hour) + ':' + pad(p.minute) + '.';
                        case 'weekly':
                            return 'Runs every ' + days[p.day_of_week] + ' at ' + pad(p.hour) + ':' + pad(p.minute) + '.';
                        case 'monthly':
                            return 'Runs on day ' + p.day_of_month + ' of each month at ' + pad(p.hour) + ':' + pad(p.minute) + '.';
                    }
                    return '';
                },

                previewCron() {
                    const p = this.editor.params;
                    switch (this.editor.preset) {
                        case 'every_n_minutes':
                            return p.minute === 1 ? '* * * * *' : '*/' + p.minute + ' * * * *';
                        case 'hourly':
                            return p.minute + ' * * * *';
                        case 'daily':
                            return p.minute + ' ' + p.hour + ' * * *';
                        case 'weekly':
                            return p.minute + ' ' + p.hour + ' * * ' + p.day_of_week;
                        case 'monthly':
                            return p.minute + ' ' + p.hour + ' ' + p.day_of_month + ' * *';
                    }
                    return '';
                },

                async saveEditor() {
                    this.editor.saving = true;
                    this.editor.error = null;

                    const p = this.editor.params;
                    let params = {};
                    switch (this.editor.preset) {
                        case 'every_n_minutes': params = { minute: p.minute }; break;
                        case 'hourly':          params = { minute: p.minute }; break;
                        case 'daily':           params = { hour: p.hour, minute: p.minute }; break;
                        case 'weekly':          params = { day_of_week: p.day_of_week, hour: p.hour, minute: p.minute }; break;
                        case 'monthly':         params = { day_of_month: p.day_of_month, hour: p.hour, minute: p.minute }; break;
                    }

                    try {
                        const res = await fetch(this.urlFor(this.updateUrlTemplate, this.editor.id), {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                                'X-HTTP-Method-Override': 'PATCH',
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                _method: 'PATCH',
                                schedule_preset: this.editor.preset,
                                schedule_params: params,
                            }),
                        });

                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.success) {
                            this.editor.error = data.message || ('Save failed (HTTP ' + res.status + ')');
                            return;
                        }

                        this.toast('Schedule updated: ' + this.editor.name);
                        // Reload so the table reflects the schedule and cron
                        // expression exactly as the server rendered them.
                        setTimeout(() => window.location.reload(), 600);
                    } catch (e) {
                        this.editor.error = e.message || 'Network error';
                    } finally {
                        this.editor.saving = false;
                    }
                },
            };
        };
    </script>
    @endpush
</x-admin.settings-shell>
