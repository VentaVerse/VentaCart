{{-- The last few things customers did (an order placed, something carted, a sign-in), newest
     first, in the dashboard's side: a glance at whether anyone is out there. The customer's own
     page carries their full history. $feedIcons maps each kind of act to a kit icon. --}}
<section class="sheet card" aria-labelledby="dash-activity-title">
    <div class="sheet__head"><h2 class="sheet__title" id="dash-activity-title">Customer activity</h2></div>
    @if ($activities->isEmpty())
        <p class="note">Nothing recorded yet.</p>
    @else
        <ul class="dfeed">
            @foreach ($activities as $activity)
                @php $who = $activity->customer ? $activity->customer->first_name.' '.$activity->customer->last_name : null; @endphp
                <li class="dfeed__row">
                    <span class="dfeed__ic dfeed__ic--{{ $activity->color }}"><x-ui.icon :name="$feedIcons[$activity->icon] ?? 'info'" /></span>
                    <span class="dfeed__body">
                        <span class="dfeed__what">
                            @if ($who !== null)
                                <a class="dfeed__who" href="{{ route('admin.customers.edit', $activity->customer) }}">{{ $who }}</a>
                            @else
                                <span class="dfeed__gone">A deleted customer</span>
                            @endif
                            {{ lcfirst($activity->description) }}
                        </span>
                        <span class="dfeed__when">{{ $activity->created_at->diffForHumans() }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
