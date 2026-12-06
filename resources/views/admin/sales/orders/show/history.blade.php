{{-- The order's history, newest first: each status it took, whether the customer was emailed,
     the comment, when, and who made the change. A comment is shown as text; a tracking link
     written into one keeps its words. Deleting an entry asks first. --}}
<section class="sheet card" aria-labelledby="order-history-title" data-panel="history">
    <div class="sheet__head"><h2 class="sheet__title" id="order-history-title">History</h2></div>
    @if ($order->histories->isEmpty())
        <p class="note">No history records.</p>
    @else
        <ol class="hist" aria-label="History">
            @foreach ($order->histories->sortByDesc('created_at') as $history)
                <li class="hist__item" data-history="{{ (int) $history->id }}">
                    <div class="hist__head">
                        <strong>{{ $history->order_status_name ?? 'No status' }}</strong>
                        @if ($history->notify_customer)<x-ui.badge data-told>Told</x-ui.badge>@endif
                        <span class="mono hist__date">{{ $history->created_at?->format('Y-m-d H:i') }}</span>
                        @if ($mayEdit)
                            <form method="POST" action="{{ route('admin.orders.history.destroy', [$order, $history->id]) }}" class="hist__del">
                                @csrf
                                @method('DELETE')
                                <x-ui.button variant="ghost" size="row" icon="trash" type="submit" label="Delete this history entry"
                                    data-confirm="Delete this history entry?"
                                    data-confirm-text="This removes the status change from the order's history. This cannot be undone."
                                    data-confirm-label="Delete" />
                            </form>
                        @endif
                    </div>
                    @if ($history->comment)<p class="prewrap hist__note">{{ strip_tags($history->comment) }}</p>@endif
                    @if ($history->created_by_name)<span class="note">by {{ $history->created_by_name }}</span>@endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
