{{-- The store's own action on the customer page's header: Sign in as, which opens the storefront
     as this customer. It shows to everyone who may open the record; signing in needs Read/Write on
     customers, and the route refuses anyone else. It asks first through the kit's
     confirm; the admin session stays open, and Stop impersonating returns to this page. --}}
@php
    $admin = auth()->user();
@endphp
@if ($customer !== null && $admin instanceof \App\Models\User && $admin->hasPermission('customers.view') && Route::has('admin.customers.impersonate'))
    <x-ui.button :href="route('admin.customers.impersonate', $customer)" data-sign-in-as
        :data-confirm="'Sign in as '.trim($customer->first_name.' '.$customer->last_name).'?'"
        data-confirm-text="The store opens as this customer, with their cart and their prices. Your admin session stays open, and Stop impersonating brings you back here."
        data-confirm-label="Sign in as customer">Sign in as</x-ui.button>
@endif
