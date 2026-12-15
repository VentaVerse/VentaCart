@extends('xelga::panel.layout')

{{-- A part of the panel that is not built yet. --}}
@section('page')
    <div class="xp-off">
        <x-ui.empty icon="layers" :title="$current['label']" line="Coming in a later step" />
    </div>
@endsection
