{{-- Flat Rate, the extension's page: its fixed-cost methods, each scoped to a geo zone or a
     customer group, with its cost and status and a row menu with Edit and Delete behind the
     kit's confirm. New flat rate and the extension's own actions sit in the header. --}}
@php
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('shipping-flat-rate');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page title="Flat Rate" line="Fixed-cost methods, each for a geo zone or a customer group." :trail="[['Shipping', route('admin.shipping-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        @if ($flatRates->isNotEmpty())
            <x-ui.button variant="primary" icon="plus" :href="route('admin.flat-rates.create')">New flat rate</x-ui.button>
        @endif
    </x-slot:actions>

    @if ($flatRates->isEmpty())
        <section class="sheet" aria-label="Flat rates">
            <x-ui.empty icon="truck" title="No flat rates yet" line="A fixed-cost method, scoped to a geo zone or a customer group.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.flat-rates.create')">New flat rate</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Flat rates">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="hide-phone">Geo zone</th>
                    <th class="hide-phone">Customer group</th>
                    <th class="num">Cost</th>
                    <th class="col-status hide-phone">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($flatRates as $fr)
                @php $edit = route('admin.flat-rates.edit', $fr); @endphp
                <tr data-flat-rate="{{ $fr->id }}" @class(['is-off' => ! $fr->is_active])>
                    <td>
                        <a class="rowlink" href="{{ $edit }}">{{ $fr->name ?: 'Unnamed' }}</a>
                        <span class="rowsub phone-only">{{ $fr->geoZone?->name ?? 'All zones' }}, {{ $fr->customerGroup?->name ?? 'all customers' }}{{ $fr->is_active ? '' : ', inactive' }}</span>
                    </td>
                    <td class="hide-phone">{{ $fr->geoZone?->name ?? 'All zones' }}</td>
                    <td class="hide-phone">{{ $fr->customerGroup?->name ?? 'All customers' }}</td>
                    <td class="num"><span class="mono">{{ store_money($fr->cost) }}</span></td>
                    <td class="col-status hide-phone"><x-ui.badge :state="$fr->is_active ? 'good' : 'neutral'">{{ $fr->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.($fr->name ?: 'this flat rate')" :id="'flat-menu-'.$fr->id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.flat-rates.destroy', $fr) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.($fr->name ?: 'this flat rate').'?'"
                                    data-confirm-text="The method stops being offered at checkout at once."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
