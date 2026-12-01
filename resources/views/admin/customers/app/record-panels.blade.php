{{-- The store's own panels on the customer page, under the orders: the customer's activity, and
     their store credit while the store credit extension is on. --}}
@php
    $activities = $customer->activities()->limit(100)->get();
    $hasCredit = Route::has('admin.store-credit.adjust') && View::exists('store-credit::customer-panel');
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
@if ($hasCredit)
    @include('store-credit::customer-panel', ['customer' => $customer, 'mayEdit' => $mayEdit])
@endif
