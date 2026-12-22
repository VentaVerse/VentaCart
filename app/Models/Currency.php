<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    /** The request cache key for byCode(); forgotten when currencies change. */
    public const BY_CODE_KEY = 'currencies_by_code';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'symbol', 'rate', 'is_default', 'is_enabled'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
            'is_default' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * Every currency by code, enabled or not, read once per request. An order
     * keeps the currency it was charged in even after that currency is
     * switched off, so its symbol must still be found.
     */
    public static function byCode(string $code): ?self
    {
        $all = \App\Support\RequestCache::remember(self::BY_CODE_KEY, fn () => self::query()->get()->keyBy('code'));

        return $all->get($code);
    }

    protected static function booted(): void
    {
        static::saving(function (Currency $currency) {
            $currency->updated_at = now();
        });
    }
}
