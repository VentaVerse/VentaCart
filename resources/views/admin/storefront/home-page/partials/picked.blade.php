{{-- One picked product or category in an ordered list: its name, the hidden id the form sends,
     and the controls that move or remove it. $field is the input name (product_ids[] or
     category_ids[]); the template the page copies passes "__id__" and "__name__". --}}
<li class="hpick" data-repeat-item data-pick-id="{{ $id }}">
    <input type="hidden" name="{{ $field }}" value="{{ $id }}">
    <span class="hpick__name" data-pick-name>{{ $name }}</span>
    @if (! empty($note))<span class="hpick__note">{{ $note }}</span>@endif
    <span class="hitem__tools">
        <x-ui.button variant="ghost" size="row" icon="arrow-up" label="Move up" data-repeat-up />
        <x-ui.button variant="ghost" size="row" icon="arrow-down" label="Move down" data-repeat-down />
        <x-ui.button variant="ghost" size="row" icon="x" label="Remove" data-repeat-remove />
    </span>
</li>
