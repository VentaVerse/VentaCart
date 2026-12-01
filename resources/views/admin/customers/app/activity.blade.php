{{-- The customer's activity, on the customer page's Activity tab. --}}
@php
    $activities = $customer->activities()->limit(100)->get();
@endphp
<section class="sheet" aria-labelledby="customer-activity-title" data-activity>
    <div class="sheet__head"><h2 class="sheet__title" id="customer-activity-title">Activity</h2></div>
    @if ($activities->isEmpty())
        <p class="note">No activity recorded yet.</p>
    @else
        <ol class="hist" aria-label="Activity">
            @foreach ($activities as $activity)
                <li class="hist__item">
                    <div class="hist__head">
                        <span>{{ $activity->description }}</span>
                        <span class="mono hist__date" title="{{ $activity->created_at?->diffForHumans() }}">{{ $activity->created_at?->format('Y-m-d H:i') }}</span>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
