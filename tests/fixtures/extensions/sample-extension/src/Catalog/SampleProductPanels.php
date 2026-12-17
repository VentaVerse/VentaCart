<?php

namespace Tests\Fixtures\Extensions\SampleExtension\Catalog;

use App\Models\Product;
use Illuminate\Contracts\Support\Htmlable;

/** What the extension adds to the product page: a line of text, and a view. */
class SampleProductPanels
{
    public static function buy(Product $product): string
    {
        return 'Sold by Demo Shop';
    }

    public static function details(Product $product): Htmlable
    {
        return view('sample-extension::product-details', ['product' => $product]);
    }
}
