{{-- Logs: the latest calls the ERP made to the store's API, with a link to the full, filterable
     log, and the output each scheduled task wrote on its last run, read from the file the
     scheduler writes it to. --}}
@php
    $tz = config('app.timezone', 'UTC');
    $resultTone = fn (int $code) => $code >= 500 ? 'bad' : ($code >= 400 ? 'warn' : 'good');
@endphp
<x-admin.settings-shell active="logs">
    <x-ui.settings-sheet title="ERP sync" :line="$syncLogCount === 0 ? 'No calls from the ERP yet.' : 'The latest calls the ERP made to this store.'">
        @if ($syncLogCount > 0)
            <x-slot:tools>
                <x-ui.button size="row" variant="ghost" :href="route('admin.api-sync-logs.index')">See all {{ number_format($syncLogCount) }}</x-ui.button>
            </x-slot:tools>
        @endif
        @if ($syncLogs->isEmpty())
            <div class="set-sheet__pad"><p class="note">Each call the ERP makes is listed here, with its result.</p></div>
        @else
            <div class="tscroll">
                <table class="table table--phone-columns">
                    <thead>
                        <tr>
                            <th class="set-when">When</th>
                            <th>Call</th>
                            <th class="hide-phone">SKU</th>
                            <th class="col-status">Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($syncLogs as $log)
                            <tr>
                                <td class="set-when"><span class="mono">{{ $log->created_at?->timezone($tz)->format('M j, H:i') }}</span></td>
                                <td><span class="mono">{{ $log->method }}</span> {{ $log->endpoint }}</td>
                                <td class="hide-phone"><span class="mono">{{ $log->sku ?: '' }}</span></td>
                                <td class="col-status"><span class="badge badge--{{ $resultTone((int) $log->status_code) }}">{{ $log->status_code }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Scheduled task output" line="What each task wrote on its last run.">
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
