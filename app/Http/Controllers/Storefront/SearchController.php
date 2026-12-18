<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ProductListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function results(Request $request)
    {
        $query = $this->searchText($request);
        $sort = ProductListing::searchSort($request->input('sort'));

        $products = Product::where('is_active', true);

        if ($query) {
            $products->where(function ($q) use ($query) {
                $q->where('name', 'LIKE', "%{$query}%")
                  ->orWhere('sku', 'LIKE', "%{$query}%")
                  ->orWhere('description', 'LIKE', "%{$query}%");
            });
        }

        // The choices are counted before the shopper's own filters narrow the list.
        $filters = \App\Support\FilterChoices::for($products);
        \App\Support\FilterChoices::apply($products, $request);
        ProductListing::applySort($products, $sort);

        $products = $products->with(['images', 'specials', 'discounts', 'brand', \App\Support\ProductAttributes::CARD_RELATION])
            ->when(\App\Support\Reviews::enabled(), fn ($rq) => $rq

                ->withAvg(['reviews as reviews_avg_rating' => fn($q) => $q->where('status', 'approved')], 'rating')

                ->withCount(['reviews as reviews_count' => fn($q) => $q->where('status', 'approved')]))
            ->paginate(ProductListing::perPage())->withQueryString();

        return view('search.results', compact('products', 'query', 'sort', 'filters'));
    }

    public function autocomplete(Request $request): JsonResponse
    {
        $query = $this->searchText($request);

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $products = Product::where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('name', 'LIKE', "%{$query}%")
                  ->orWhere('sku', 'LIKE', "%{$query}%");
            })
            ->with(['images', 'specials', 'discounts'])
            ->limit(6)
            ->get()
            ->map(fn (Product $product) => [
                'name' => $product->name,
                'slug' => $product->slug,
                'price' => \App\Support\Pricing::display($product)->price,
                'image' => $this->thumbnail($product),
                'url' => route('product.show', $product->slug),
            ]);

        return response()->json($products);
    }

    /**
     * The product's main picture as a small sized copy, as its card shows it, else its
     * first gallery picture, else null. Many products have only a main picture and no
     * gallery, so reading the gallery alone would leave their suggestion bare.
     */
    private function thumbnail(Product $product): ?string
    {
        $gallery = $product->images->sortBy('sort_order')->first()?->path;

        return \App\Support\Images\ImageCache::url($product->image, 'product_thumb')
            ?? \App\Support\Images\ImageCache::url($gallery, 'product_thumb');
    }

    /**
     * The search box sends one string. Anything else in q (a list from
     * q[]=..., say) reads as no search rather than failing the request.
     */
    private function searchText(Request $request): string
    {
        $query = $request->query('q', '');

        return is_string($query) ? trim($query) : '';
    }
}
