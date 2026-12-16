<?php

namespace App\Models;

use App\Support\HomePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One section of a theme's home page list: a banner slider, a banner row, a product row, a
 * category row or a text block. The type's own choices live in settings, in
 * the shape App\Http\Requests\Admin\Storefront\HomeSectionRequest saves.
 *
 * @property int $id
 * @property string $theme
 * @property string $type
 * @property ?string $heading
 * @property bool $is_enabled
 * @property int $sort_order
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property ?array $settings
 */
class HomeSection extends Model
{
    public const TYPE_SLIDER = 'slider';

    public const TYPE_BANNERS = 'banners';

    public const TYPE_PRODUCTS = 'products';

    public const TYPE_CATEGORIES = 'categories';

    public const TYPE_BRANDS = 'brands';

    public const TYPE_TEXT = 'text';

    /** Type => the name the admin shows, in the order the Add menu lists them. */
    public const TYPES = [
        self::TYPE_SLIDER => 'Banner slider',
        self::TYPE_BANNERS => 'Banner row',
        self::TYPE_PRODUCTS => 'Product row',
        self::TYPE_CATEGORIES => 'Category row',
        self::TYPE_BRANDS => 'Brand logos',
        self::TYPE_TEXT => 'Text block',
    ];

    /** Where a product row takes its products from => the name the admin shows. */
    public const SOURCES = [
        'latest' => 'Latest',
        'best_sellers' => 'Best sellers',
        'specials' => 'On sale',
        'category' => 'A category',
        'hand_picked' => 'Hand picked',
    ];

    public const LIMIT_MIN = 4;

    public const LIMIT_MAX = 24;

    public const LIMIT_DEFAULT = 8;

    /** The most slides one slider holds, and the most hand-picked products or categories in a row. */
    public const SLIDES_MAX = 10;

    public const PICKS_MAX = 24;

    /** A banner row holds two or three banners side by side. */
    public const BANNERS_MIN = 2;

    public const BANNERS_MAX = 3;

    protected $fillable = [
        'theme', 'type', 'heading', 'is_enabled', 'sort_order', 'starts_at', 'ends_at', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The storefront reads the list from the cache; any change refreshes it.
        static::saved(fn () => HomePage::forget());
        static::deleted(fn () => HomePage::forget());
    }

    public function scopeForTheme(Builder $query, string $theme): Builder
    {
        return $query->where('theme', $theme);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    /** One setting of the section's type, or $default when it is not set. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return ($this->settings ?? [])[$key] ?? $default;
    }

    /** True when the schedule includes $at (now by default); on/off is not part of it. */
    public function inSchedule(?Carbon $at = null): bool
    {
        $at ??= now();

        return ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }
}
