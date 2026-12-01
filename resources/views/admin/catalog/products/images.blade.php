{{-- The Images tab: the product's pictures in order, the first marked Main, added from the shared
     media library and kept in images_json by the product image manager. --}}
<section class="sheet" aria-labelledby="product-photos-title" x-data="imageManager()">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-photos-title">Images</h2>
        <span class="help" tabindex="0" role="img" data-tip="Drag a picture, or use its arrows, to reorder. The first is the one the store shows first, marked Main."
            aria-label="About image order: drag a picture, or use its arrows, to reorder. The first is the one the store shows first, marked Main.">?</span>
        <div class="sheet__tools">
            <x-ui.button size="row" icon="plus" aria-haspopup="dialog" data-media-pick="photos" x-on:click="openPicker($event)">Add images</x-ui.button>
        </div>
    </div>
    @error('images_json')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
    @include('admin.catalog.products.partials.image_manager')
</section>
