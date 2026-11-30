<?php

namespace App\Support\MediaAdapters;

use App\Models\Brand;
use App\Support\Media\Contracts\BrandNames;

/** A brand's name for the media library's product folders, from the store's Brand model or its key. */
class StoreBrandNames implements BrandNames
{
    public function name(mixed $brand): ?string
    {
        if (is_int($brand) || (is_string($brand) && ctype_digit($brand))) {
            $brand = Brand::query()->find((int) $brand);
        }

        return $brand instanceof Brand ? $brand->name : null;
    }
}
