{{-- Logs: the output each scheduled task wrote on its last run, read from the file the scheduler
     writes it to. Calls to the store's API are logged on the API page's Log tab. --}}
@php
    $tz = config('app.timezone', 'UTC');
@endphp
<x-admin.settings-shell active="logs">
    <x-ui.settings-sheet title="Scheduled task output">
        @forelse ($scheduledTasks as $task)
            @php $output = $task->lastOutput(); @endphp
            <details class="set-sheet__pad set-output">
                <summary class="set-output__head">
                    <span class="set-output__name">{{ $task->name }}</span>
                    <span class="set-output__when">
                        @if ($task->last_run_status === 'failed')
                            <span class="badge badge--bad">Failed</span>
                        @elseif ($task->last_run_status === 'success')
                            <span class="badge badge--good">Ran</span>
                        @elseif ($task->last_run_status === 'running')
                            <span class="badge badge--warn">Running</span>
                        @else
                            <span class="badge badge--neutral">Never run</span>
                        @endif
                        @if ($task->last_run_at)
                            <span class="mono">{{ $task->last_run_at->timezone($tz)->format('M j, H:i') }}</span>
                        @endif
                    </span>
                </summary>
                @if ($output !== null)
                    <pre class="set-output__text">{{ $output }}</pre>
                @elseif (filled($task->last_run_output))
                    <pre class="set-output__text">{{ $task->last_run_output }}</pre>
                @else
                    <p class="note">No output yet.</p>
                @endif
            </details>
        @empty
            <div class="set-sheet__pad"><p class="note">No scheduled tasks yet.</p></div>
        @endforelse
    </x-ui.settings-sheet>
</x-admin.settings-shell>
