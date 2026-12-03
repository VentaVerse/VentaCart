{{-- The email campaigns: each with its subject, audience, recipients, status and when it was
     sent, its row menu (Open, Duplicate, and Delete behind the kit's confirm while it has not been
     sent), and the pager. Templates and New campaign sit in the header. On a phone each campaign
     is a card. --}}
@php
    $total = $campaigns->total();
    $states = ['sent' => 'good', 'queued' => 'info', 'failed' => 'bad', 'draft' => 'neutral'];
@endphp
<x-admin.page title="Email campaigns" :line="match ($total) { 0 => null, 1 => '1 campaign.', default => number_format($total).' campaigns.' }"
    :styles="['resources/css/pages/marketing.css', 'extensions/email-campaigns/resources/css/email-campaigns.css']">
    <x-slot:actions>
        <x-ui.button :href="route('admin.email-campaigns.templates.index')">Templates</x-ui.button>
        @if ($total > 0)
            <x-ui.button variant="primary" icon="plus" :href="route('admin.email-campaigns.create')">New campaign</x-ui.button>
        @endif
    </x-slot:actions>

    @if ($total === 0)
        <section class="sheet" aria-label="Email campaigns">
            <x-ui.empty icon="megaphone" title="No campaigns yet" line="A campaign is one email sent to a group of customers who have not opted out.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.email-campaigns.create')">New campaign</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Email campaigns" phone="cards" class="table-marketing table-campaigns">
            <x-slot:head>
                <tr>
                    <th>Subject</th>
                    <th>Audience</th>
                    <th class="num">Recipients</th>
                    <th class="col-status">Status</th>
                    <th class="col-date">Sent</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($campaigns as $campaign)
                @php
                    $cid = (int) $campaign->id;
                    $edit = route('admin.email-campaigns.edit', $campaign);
                @endphp
                <tr data-campaign="{{ $cid }}">
                    <td class="is-wide" data-label="Subject"><a class="rowlink" href="{{ $edit }}">{{ $campaign->subject }}</a></td>
                    <td data-label="Audience">{{ $audienceLabels[$campaign->audience_type] ?? $campaign->audience_type }}</td>
                    <td class="num" data-label="Recipients"><span class="mono">{{ number_format((int) $campaign->recipients_total) }}</span></td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$states[$campaign->status] ?? 'neutral'">{{ ucfirst($campaign->status) }}</x-ui.badge></td>
                    <td class="col-date" data-label="Sent">@if ($campaign->sent_at)<span class="mono">{{ $campaign->sent_at->format('Y-m-d H:i') }}</span>@else<span class="mk-quiet">Not yet</span>@endif</td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$campaign->subject" :id="'campaign-menu-'.$cid">
                            <x-ui.menu-item icon="pencil" :href="$edit">Open</x-ui.menu-item>
                            <form method="POST" action="{{ route('admin.email-campaigns.duplicate', $campaign) }}">
                                @csrf
                                <x-ui.menu-item icon="copy" type="submit">Duplicate</x-ui.menu-item>
                            </form>
                            @if ($campaign->status !== 'sent')
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.email-campaigns.destroy', $campaign) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$campaign->subject.'?'"
                                        data-confirm-text="This permanently removes the campaign. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$campaigns" :default="20" param="per" />
    @endif
</x-admin.page>
