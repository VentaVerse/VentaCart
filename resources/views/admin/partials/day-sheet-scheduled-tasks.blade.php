{{-- Scheduled task health, by name, in the dashboard's side. The tasks that need a look are rows,
     worst first (failed, then never run, then stalest), each with how long since it ran; the ones
     that are fine are one quiet line rather than a list, since this is read for exceptions. It
     reads $scheduledTaskHealth from the dashboard. --}}
<section class="sheet card" aria-labelledby="dash-tasks-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="dash-tasks-title">Scheduled tasks</h2>
        <div class="sheet__tools"><a class="link" href="{{ route('admin.scheduled-tasks.index') }}">Manage</a></div>
    </div>
    @if ($scheduledTaskHealth['total'] === 0)
        <p class="note">None configured.</p>
    @else
        @if ($scheduledTaskHealth['unhealthy']->isNotEmpty())
            <div class="kvs">
                @foreach ($scheduledTaskHealth['unhealthy'] as $scheduledTask)
                    <div class="kv">
                        <span>{{ $scheduledTask->name }}<small>{{ $scheduledTask->last_run_at ? 'Last ran '.$scheduledTask->last_run_at->diffForHumans() : 'Never run' }}</small></span>
                        <span><x-ui.badge :state="$scheduledTask->last_run_status === 'failed' ? 'bad' : 'warn'">{{ $scheduledTask->last_run_status === 'failed' ? 'Failed' : 'Overdue' }}</x-ui.badge></span>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($scheduledTaskHealth['unhealthy']->isEmpty())
            <p class="note">{{ $scheduledTaskHealth['total'] === 1 ? 'Running on schedule.' : 'All '.number_format($scheduledTaskHealth['total']).' running on schedule.' }}</p>
        @elseif ($scheduledTaskHealth['healthy'] > 0)
            <p class="note note--after">The other {{ number_format($scheduledTaskHealth['healthy']) }} {{ $scheduledTaskHealth['healthy'] === 1 ? 'is' : 'are' }} on schedule.</p>
        @endif
    @endif
</section>
