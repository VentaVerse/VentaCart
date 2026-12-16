<x-store-layout title="Contact us">
    @php
        $vEmail = \App\Support\StoreIdentity::email();
        $vPhone = \App\Support\StoreIdentity::phone();
        $vAddress = \App\Support\StoreIdentity::address();
        $vTopics = ['General question', 'Order question', 'Product question', 'Returns', 'Other'];
    @endphp
    @include('partials.crumbs', ['vCrumbs' => [['Contact us', null]]])

    <div class="wrap contact-page">
        <div class="contact-side">
            <header class="page-head">
                <h1>Contact us</h1>
                <p>Have a question about a product or an order? Send us a message and we will reply by email.</p>
            </header>
            @if ($vEmail || $vPhone || $vAddress)
                <ul class="contact-list">
                    @if ($vEmail)<li><span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-mail"/></svg></span><span><b>Email</b><a href="mailto:{{ $vEmail }}">{{ $vEmail }}</a></span></li>@endif
                    @if ($vPhone)<li><span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-phone"/></svg></span><span><b>Phone</b><a href="tel:{{ preg_replace('/[^0-9+]/', '', $vPhone) }}">{{ $vPhone }}</a></span></li>@endif
                    @if ($vAddress)<li><span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-pin"/></svg></span><span><b>Address</b><span>{{ $vAddress }}</span></span></li>@endif
                </ul>
            @endif
        </div>

        <form class="panel form-grid" method="post" action="{{ route('contact.submit') }}">
            @csrf
            @if (session('success'))
                <p class="notice notice-ok" role="status"><svg class="i" aria-hidden="true"><use href="#i-check"/></svg> {{ session('success') }}</p>
            @endif
            @if ($errors->any())
                <p class="notice notice-error" role="alert"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> {{ $errors->first() }}</p>
            @endif
            <label class="field"><span>Name</span><input class="input" type="text" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="100" required></label>
            <label class="field"><span>Email</span><input class="input" type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="190" required></label>
            <label class="field"><span>Topic</span>
                <select class="select" name="subject" required>
                    <option value="">Choose a topic</option>
                    @foreach ($vTopics as $vTopic)
                        <option value="{{ $vTopic }}" @selected(old('subject') === $vTopic)>{{ $vTopic }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Message</span><textarea class="textarea" name="message" rows="6" maxlength="5000" required>{{ old('message') }}</textarea></label>
            <x-turnstile />
            <button class="btn btn-primary" type="submit">Send message <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></button>
        </form>
    </div>
</x-store-layout>
