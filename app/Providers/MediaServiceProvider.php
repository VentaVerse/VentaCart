<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Media\ColumnReference;
use App\Support\Media\Contracts\BrandNames;
use App\Support\Media\MediaReferences;
use App\Support\Media\Events\MediaDeleted;
use App\Support\Media\Events\MediaMoved;
use App\Support\Media\Events\MediaUploaded;
use App\Support\MediaAdapters\KeepStorefrontCopiesInStep;
use App\Support\MediaAdapters\StoreBrandNames;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The store's side of the media library (App\Support\Media): where the store keeps library
 * paths, the Gate abilities the library authorizes with, how a brand is named for the product
 * folders, and the storefront copies kept in step with the library's changes. A theme or extension registers its own places on MediaReferences from its
 * own provider.
 */
class MediaServiceProvider extends ServiceProvider
{
    /** The library's abilities, each granted by the admin permission of the same slug. */
    public const ABILITIES = ['media.view', 'media.upload', 'media.edit', 'media.delete'];

    public function register(): void
    {
        $this->app->bind(BrandNames::class, StoreBrandNames::class);

        $this->app->extend(MediaReferences::class, function (MediaReferences $references): MediaReferences {
            $references->register(ColumnReference::path('products', 'image', 'products', 'id'));
            $references->register(ColumnReference::path('product_images', 'path', 'products', 'product_id'));
            $references->register(ColumnReference::path('product_variants', 'image', 'products', 'product_id'));
            $references->register(ColumnReference::path('categories', 'image', 'categories'));
            $references->register(ColumnReference::path('brands', 'image', 'brands'));
            $references->register(ColumnReference::json('nav_menu_items', 'config', 'menus'));
            // Theme settings of type media and images, and any other setting holding a library path.
            $references->register(ColumnReference::json('settings', 'value', 'settings'));
            $references->register(ColumnReference::path('blog_posts', 'featured_image', 'blog posts'));
            // An order line keeps showing its photo after a move, but a past order does not
            // hold a picture back from a delete.
            $references->register(ColumnReference::path('order_products', 'image', 'past orders', countsAsUse: false));

            return $references;
        });
    }

    /**
     * The library's page and endpoints sit under the admin's own prefix, which a store may
     * change in its settings; AppServiceProvider has read it by the time this boots, and the
     * library mounts its routes only once every provider has booted.
     */
    public function followAdminPrefix(): void
    {
        config(['media.routes.prefix' => trim((string) config('admin.prefix', 'admin'), '/') ?: 'admin']);
    }

    public function boot(): void
    {
        $this->followAdminPrefix();

        // A super admin passes every ability before these are asked (AdminPermissionServiceProvider).
        foreach (self::ABILITIES as $ability) {
            Gate::define($ability, fn ($user): bool => $user instanceof User && $user->hasPermission($ability));
        }

        Event::listen(MediaUploaded::class, [KeepStorefrontCopiesInStep::class, 'uploaded']);
        Event::listen(MediaMoved::class, [KeepStorefrontCopiesInStep::class, 'moved']);
        Event::listen(MediaDeleted::class, [KeepStorefrontCopiesInStep::class, 'deleted']);
    }
}
