{{-- Payments: how buyers pay. Each payment extension as a row of the extensions list, with its
     name (a link to its page while it is on), what it does, its status, and the same main
     button and row menu as the Extensions list. Where a method may appear is set on its page's
     Availability tab. --}}
@php
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'neutral' => 'neutral'];
@endphp
<x-admin.page title="Payments" line="How buyers pay. Where a method may appear is set on its page's Availability tab.">
    @if ($noMethodEnabled)
        <x-slot:banners>
            <x-ui.banner state="warn" data-no-payment-method><strong>No payment method is enabled.</strong> The storefront cannot check out until one below is enabled.</x-ui.banner>
        </x-slot:banners>
    @endif

    @if ($cards->isEmpty())
        <section class="sheet" aria-label="Payments">
            <x-ui.empty icon="wallet" title="No payment extensions" line="Upload a payment extension under Extensions to add one." />
        </section>
    @else
        <x-ui.table caption="Payments" class="ex-list" data-payments>
            <x-slot:head>
                <tr>
                    <th>Payment method</th>
                    <th class="hide-phone ex-col-ver">Version</th>
                    <th class="hide-phone ex-col-state">Status</th>
                    <th class="ex-col-act"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($cards as $module)
                @php
                    $version = filled($module['version'] ?? null) ? 'v'.$module['version'] : null;
                    $badge = $tones[$module['state_tone'] ?? 'neutral'] ?? 'neutral';
                @endphp
                <tr data-extension="{{ $module['name'] }}" @class(['is-off' => in_array($module['state'], ['disabled', 'not_installed'], true)])>
                    <td class="who ex-who">
                        @if ($module['configure'])
                            <a class="rowlink" href="{{ $module['configure'] }}">{{ $module['title'] }}</a>
                        @else
                            <span class="ex-name">{{ $module['title'] }}</span>
                        @endif
                        @if (filled($module['description'] ?? null))
                            <span class="who__sub ex-desc">{{ $module['description'] }}</span>
                        @endif
                        @if (filled($module['home'] ?? null))
                            <span class="who__sub"><span data-home>{{ $module['home'] }}</span></span>
                        @endif
                        <span class="ex-phone ex-phone-badge"><x-ui.badge :state="$badge">{{ $module['state_label'] }}</x-ui.badge></span>
                    </td>
                    <td class="hide-phone ex-col-ver">@if ($version)<span class="mono">{{ $version }}</span>@endif</td>
                    <td class="hide-phone ex-col-state"><x-ui.badge :state="$badge">{{ $module['state_label'] }}</x-ui.badge></td>
                    <td class="ex-col-act">@include('admin.extensions.partials.row-actions')</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
