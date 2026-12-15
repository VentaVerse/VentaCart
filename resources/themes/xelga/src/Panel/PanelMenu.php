<?php

namespace Themes\Xelga\Panel;

/**
 * The panel's menu, in the order each part is built from the ones above
 * it: Variables, Styles, Header, Footer, Modules, Product extras, Layouts,
 * Skins, System. A menu with one page has no submenu; group headings
 * (Modules, Skins) sit between their pages.
 */
final class PanelMenu
{
    /** Sections whose pages are built; every other page shows that it comes later. */
    public const BUILT = ['variables', 'styles'];

    /**
     * @return list<array{key: string, label: string, icon: string, pages: list<array{slug?: string, label: string, heading?: bool}>}>
     */
    public static function sections(): array
    {
        $typePages = fn (string $section) => array_map(
            fn (string $key) => ['slug' => PanelTypes::get($key)['slug'], 'label' => PanelTypes::get($key)['label'], 'type' => $key],
            PanelTypes::inSection($section),
        );

        return [
            ['key' => 'variables', 'label' => 'Variables', 'icon' => 'sliders', 'pages' => $typePages('variables')],
            ['key' => 'styles', 'label' => 'Styles', 'icon' => 'palette', 'pages' => $typePages('styles')],
            ['key' => 'header', 'label' => 'Header', 'icon' => 'layout', 'pages' => self::pages([['headers', 'Headers'], ['menus', 'Menus']])],
            ['key' => 'footer', 'label' => 'Footer', 'icon' => 'divider', 'pages' => self::pages([['footers', 'Footers']])],
            ['key' => 'modules', 'label' => 'Modules', 'icon' => 'box', 'pages' => self::grouped([
                'General purpose' => [['slider', 'Slider'], ['banners', 'Banners'], ['image-with-text', 'Image with text'], ['shop-the-look', 'Shop the look'], ['store-promises', 'Store promises'], ['text', 'Text'], ['customer-reviews', 'Customer reviews'], ['newsletter', 'Newsletter'], ['contact-details', 'Contact details'], ['logo', 'Logo'], ['divider', 'Divider'], ['gallery', 'Gallery'], ['countdown', 'Countdown']],
                'Catalog' => [['products', 'Products'], ['categories', 'Categories'], ['brand-logos', 'Brand logos'], ['filter', 'Filter']],
                'Menus' => [['links-menu', 'Links menu'], ['icons', 'Icons'], ['category-menu', 'Category menu']],
                'Blog' => [['blog-posts', 'Blog posts'], ['blog-categories', 'Blog categories'], ['blog-search', 'Blog search']],
                'Special purpose' => [['announcement-bar', 'Announcement bar'], ['popup', 'Popup'], ['mobile-bottom-bar', 'Mobile bottom bar'], ['notice', 'Notice']],
            ])],
            ['key' => 'product-extras', 'label' => 'Product extras', 'icon' => 'tag', 'pages' => self::pages([['product-blocks', 'Product blocks'], ['product-tabs', 'Product tabs']])],
            ['key' => 'layouts', 'label' => 'Layouts', 'icon' => 'grid', 'pages' => self::pages([['layouts', 'Layouts']])],
            ['key' => 'skins', 'label' => 'Skins', 'icon' => 'wand', 'pages' => self::grouped([
                'Global' => [['general', 'General'], ['notifications', 'Notifications'], ['countdown', 'Countdown']],
                'Products' => [['products', 'Products'], ['product-page', 'Product page']],
                'Pages' => [['account', 'Account'], ['cart', 'Cart'], ['category', 'Category'], ['checkout', 'Checkout'], ['contact', 'Contact'], ['information', 'Information'], ['brands', 'All brands'], ['search', 'Search'], ['wishlist', 'Wishlist'], ['sitemap', 'Sitemap'], ['maintenance', 'Maintenance'], ['not-found', 'Not found'], ['blog', 'Blog'], ['blog-post', 'Blog post'], ['order-confirmation', 'Order confirmation'], ['write-review', 'Write a review'], ['extension-pages', 'Extension pages']],
                'Other' => [['image-sizes', 'Image sizes'], ['catalog-mode', 'Catalog mode'], ['header', 'Header'], ['footer', 'Footer']],
            ])],
            ['key' => 'system', 'label' => 'System', 'icon' => 'settings', 'pages' => self::pages([['starting-looks', 'Starting looks'], ['settings', 'Settings'], ['custom-code', 'Custom code'], ['import-export', 'Import / Export']])],
        ];
    }

    public static function section(string $key): ?array
    {
        foreach (self::sections() as $section) {
            if ($section['key'] === $key) {
                return $section;
            }
        }

        return null;
    }

    /** The section's pages without the group headings. */
    public static function pagesOf(array $section): array
    {
        return array_values(array_filter($section['pages'], fn (array $p) => empty($p['heading'])));
    }

    private static function pages(array $pairs): array
    {
        return array_map(fn (array $p) => ['slug' => $p[0], 'label' => $p[1]], $pairs);
    }

    private static function grouped(array $groups): array
    {
        $out = [];
        foreach ($groups as $heading => $pairs) {
            $out[] = ['label' => $heading, 'heading' => true];
            array_push($out, ...self::pages($pairs));
        }

        return $out;
    }
}
