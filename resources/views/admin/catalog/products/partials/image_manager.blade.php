{{-- The product's images, in order: the first is the main image. The hidden images_json input
     carries the ordered list of {path, url}; the shared media library adds images to it. Each tile
     moves by drag, by its arrows, or with Ctrl and the arrow keys, and is removed by its x. The
     behavior is imageManager() in resources/js/pages/product-form.js, inside the Images sheet. --}}
<input type="hidden" name="images_json" :value="JSON.stringify(items)">

{{-- Adding stages the images, and this page's Save writes them. --}}
<x-media-picker name="__product_images" root="products" kind="products" mode="multi" bare
    @media:picked="addPaths($event.detail.paths, $event.detail.files)" />

<ol class="photos" aria-label="Images, in order. The first is the main image." x-show="items.length > 0" x-ref="grid">
    <template x-for="(item, index) in items" :key="item.path">
        <li class="photo" draggable="true" tabindex="0" :class="dragFrom === index && 'is-dragging'"
            :aria-label="(index === 0 ? 'Main image' : 'Image ' + (index + 1)) + ' of ' + items.length + '. Use Ctrl with the arrow keys to reorder.'"
            @dragstart="dragStart(index, $event)" @dragover.prevent="dragOver($event)" @drop.prevent="drop(index)" @dragend="dragFrom = null"
            @keydown.ctrl.arrow-left.prevent="moveItem(index, index - 1)" @keydown.ctrl.arrow-right.prevent="moveItem(index, index + 1)"
            @keydown.meta.arrow-left.prevent="moveItem(index, index - 1)" @keydown.meta.arrow-right.prevent="moveItem(index, index + 1)">
            <span class="photo__pic"><img :src="item.url" alt="" loading="lazy" draggable="false"></span>
            <span class="photo__main badge badge--info" x-show="index === 0">Main</span>
            <span class="photo__name mono" x-text="item.path.split('/').pop()"></span>
            <span class="photo__acts">
                <x-ui.button size="row" variant="ghost" icon="chevron-left" label="Move earlier" data-photo-move="-1" x-on:click="moveItem(index, index - 1)" />
                <x-ui.button size="row" variant="ghost" icon="chevron-right" label="Move later" data-photo-move="1" x-on:click="moveItem(index, index + 1)" />
                <x-ui.button size="row" variant="ghost" icon="x" label="Remove this image" class="rm" x-on:click="removeItem(index)" />
            </span>
        </li>
    </template>
</ol>
<x-ui.empty icon="image" title="No images yet" line="Add images from the media library." class="empty--flush" x-show="items.length === 0" />
