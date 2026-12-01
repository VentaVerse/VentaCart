<?php

namespace App\Support\Pricing\Models;

use App\Support\Pricing\DateWindow;
use App\Support\Pricing\PriceModels;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A special: a price for a time, between starts_at and ends_at on the store's clock. A null
 * customer_group_id is for every group and a null variation_id for every Variation. price_type
 * says whether value is a fixed price or a percent off. Ask isRunningAt() or the runningAt()
 * scope whether one applies now; never compare the dates by hand.
 */
class ProductSpecial extends Model
{
    protected $table = 'product_specials';

    protected $fillable = [
        'product_id', 'variation_id', 'customer_group_id', 'price_type', 'value', 'starts_at', 'ends_at',
        'created_by', 'created_by_name',
    ];

    // The dates have no datetime cast: a cast parses in PHP's default zone, while the columns
    // hold wall-clock time in the store's zone, which an app may set after boot.
    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'product_id' => 'integer',
            'variation_id' => 'integer',
            'customer_group_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /** A plain date given as the start opens at the start of that day. */
    protected function startsAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => $this->storedMoment($attributes['starts_at'] ?? null),
            set: fn ($value) => ['starts_at' => DateWindow::storage(DateWindow::start($value))],
        );
    }

    /** A plain date given as the end runs through the end of that day. */
    protected function endsAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => $this->storedMoment($attributes['ends_at'] ?? null),
            set: fn ($value) => ['ends_at' => DateWindow::storage(DateWindow::end($value))],
        );
    }

    /** Whether this special applies at $at (default now). */
    public function isRunningAt(?CarbonInterface $at = null): bool
    {
        return DateWindow::contains($this->starts_at, $this->ends_at, $at);
    }

    /** Specials whose window holds the moment; the stored strings compare as written. */
    public function scopeRunningAt(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $moment = DateWindow::moment($at)->format('Y-m-d H:i:s');
        $table = $this->getTable();

        return $query
            ->where(fn (Builder $inner) => $inner->whereNull("{$table}.starts_at")->orWhere("{$table}.starts_at", '<=', $moment))
            ->where(fn (Builder $inner) => $inner->whereNull("{$table}.ends_at")->orWhere("{$table}.ends_at", '>=', $moment));
    }

    /**
     * Specials that apply to the group: those for every group (NULL), plus the group's own. A
     * null group means no group, so only the every-group specials apply. The SQL form of
     * PriceResolver::forGroup().
     */
    public function scopeForGroup(Builder $query, ?int $customerGroupId): Builder
    {
        $column = $this->getTable().'.customer_group_id';

        return $query->where(fn (Builder $inner) => $customerGroupId === null
            ? $inner->whereNull($column)
            : $inner->whereNull($column)->orWhere($column, $customerGroupId));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('product'), 'product_id');
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('variation'), 'variation_id');
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(PriceModels::model('customer_group'), 'customer_group_id');
    }

    protected function storedMoment(mixed $raw): ?Carbon
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', substr((string) $raw, 0, 19), DateWindow::timezone());
    }
}
