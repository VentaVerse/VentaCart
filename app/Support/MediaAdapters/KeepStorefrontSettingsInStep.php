<?php

namespace App\Support\MediaAdapters;

use App\Services\ThemeService;
use App\Support\Media\Events\MediaMoved;

/**
 * Keeps the storefront's cached settings and menus in step with the library: a move may
 * rewrite the paths they hold. The library removes a moved or deleted picture's cache copies
 * itself. It fires its events after the commit, so a refused write changes nothing here.
 */
class KeepStorefrontSettingsInStep
{
    public function moved(MediaMoved $event): void
    {
        app(ThemeService::class)->clearCache();
    }
}
