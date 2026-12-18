<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;
use App\Support\Media\Events\MediaMoved;
use App\Support\MediaAdapters\KeepStorefrontSettingsInStep;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The store's side of the media library (App\Support\Media): where the store keeps library
 * paths, the Gate abilities the library authorizes with, and the storefront's cached settings
 * kept in step with the library's moves. A theme or extension registers its own places on
 * MediaReferences from its own provider.
 */
class MediaServiceProvider extends ServiceProvider
{
    /**
     * The library's abilities and the Media level that grants each: viewing is Read, and
     * adding, arranging and deleting files is Read/Write.
     *
     * @var array<string, string>
     */
    public const ABILITIES = [
        'media.view' => 'media.view',
        'media.upload' => 'media.edit',
        'media.edit' => 'media.edit',
        'media.delete' => 'media.edit',
    ];

    public function register(): void
    {
        $this->app->extend(MediaReferences::class, function (MediaReferences $references): MediaReferences {
            $references->register(ColumnReference::path('products', 'image', 'products', 'id'));
            $references->register(ColumnReference::path('product_images', 'path', 'products', 'product_id'));
            $references->register(ColumnReference::path('product_variants', 'image', 'products', 'product_id'));
            $references->register(ColumnReference::path('categories', 'image', 'categories'));
            $references->register(ColumnReference::path('brands', 'image', 'brands'));
            $references->register(ColumnReference::json('nav_menu_items', 'config', 'menus'));
            // Home page sliders keep their slide images in the section's settings.
            $references->register(ColumnReference::json('home_sections', 'settings', 'home page'));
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
        foreach (self::ABILITIES as $ability => $permission) {
            Gate::define($ability, fn ($user): bool => $user instanceof User && $user->hasPermission($permission));
        }

        Event::listen(MediaMoved::class, [KeepStorefrontSettingsInStep::class, 'moved']);
        // A move rewrites the stored paths in place; the cached home page list must follow.
        Event::listen(MediaMoved::class, function (): void {
            \App\Support\HomePage::forget();
        });
    }
}
