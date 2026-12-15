@extends('xelga::panel.layout')

{{-- One kind of saved item: the list beside its editor, drawn by the panel script from the data
     below (every variable and style, so pickers and samples work without asking again). --}}
@section('page')
    <div class="xp-work" id="xp-work">
        <div class="xp-loading"><x-ui.icon name="loader" /></div>
    </div>
    <script type="application/json" id="xp-boot">@json($boot)</script>
    <x-media-library />
@endsection
