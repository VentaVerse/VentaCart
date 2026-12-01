<?php

namespace App\Models;

use App\Support\Customers\Models\CustomerGroup as BaseCustomerGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * A store's customer group. Groups belong to a store, so names are unique and one group is the
 * default within each store.
 */
class CustomerGroup extends BaseCustomerGroup
{
    /** The cache key of the default group's id, shared with pricing, shipping and payment rules. */
    public const DEFAULT_ID_CACHE_KEY = 'default_customer_group_id';

    protected $fillable = ['store_id', 'name', 'description', 'is_default'];

    protected static function booted(): void
    {
        static::creating(function (self $group): void {
            $group->store_id ??= (int) config('app.store_id', 1);
        });
    }

    /** The groups of the same store, this one included. */
    public function siblings(): Builder
    {
        return parent::siblings()->where('store_id', $this->store_id ?? (int) config('app.store_id', 1));
    }

    /**
     * The store's default customer group id (cached). Shares the cache key
     * with CartService::resolvePrice so pricing, shipping and payment rules
     * all resolve "no group" to the same default group.
     */
    public static function defaultId(): ?int
    {
        return Cache::remember(
            self::DEFAULT_ID_CACHE_KEY,
            3600,
            fn () => static::where('is_default', true)->value('id')
        );
    }

    /**
     * Resolve an effective customer group id. Guests and unregistered
     * customers (admin order entry) have no group; they resolve to the store
     * default group so Default-group pricing, shipping and payment rules
     * apply to them instead of matching nothing.
     */
    public static function effectiveId(?int $groupId): ?int
    {
        return $groupId ?? static::defaultId();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function specials(): HasMany
    {
        return $this->hasMany(ProductSpecial::class);
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(ProductDiscount::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
