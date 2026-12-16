{{-- The session's messages and validation errors, for a page an extension draws. --}}
@foreach (['success' => 'ok', 'status' => 'ok', 'error' => 'error'] as $vKey => $vTone)
    @if (is_string(session($vKey)) && session($vKey) !== '')
        <p class="notice notice-{{ $vTone }}" role="{{ $vTone === 'error' ? 'alert' : 'status' }}"><svg class="i" aria-hidden="true"><use href="#i-{{ $vTone === 'error' ? 'alert' : 'check' }}"/></svg> {{ session($vKey) }}</p>
    @endif
@endforeach
@if ($errors->any())
    <div class="notice notice-error" role="alert">
        <svg class="i" aria-hidden="true"><use href="#i-alert"/></svg>
        <ul>@foreach ($errors->all() as $vError)<li>{{ $vError }}</li>@endforeach</ul>
    </div>
@endif
