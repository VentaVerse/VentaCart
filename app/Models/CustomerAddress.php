<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = [
        'customer_id', 'first_name', 'last_name', 'company',
        'address_1', 'address_2', 'city', 'district', 'barangay', 'state', 'postcode',
        'country_id', 'telephone', 'is_default',
    ];

    /**
     * country and country_code are copies of the chosen country's name and
     * code, kept for readers that do not join countries. They follow
     * country_id and are never set directly.
     */
    protected static function booted(): void
    {
        static::saving(function (self $address): void {
            if (! $address->isDirty('country_id') && ($address->country_id === null || $address->country_code !== null)) {
                return;
            }

            $country = $address->country_id === null
                ? null
                : Country::query()->whereKey($address->country_id)->first(['name', 'iso2']);

            $address->country = $country?->name;
            $address->country_code = $country === null ? null : strtoupper((string) $country->iso2);
        });
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The country row behind country_id. Not named country(): that name is
     * the column holding the country's name.
     */
    public function countryRecord(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    /** The number with its country's dialling code, for display. */
    public function getTelephoneDisplayAttribute(): ?string
    {
        return \App\Support\Phone::display($this->telephone, $this->countryRecord?->phone_code);
    }
}
