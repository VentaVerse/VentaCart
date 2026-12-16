<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A menu composed by hand in an earlier release: main, footer, or any the
 * merchant named. Themes find one by its key.
 *
 * Read only. The store menu is now built from categories switched on with
 * "Show in the store menu", and the footer links from pages switched on with
 * "Show in the store footer", so nothing writes these tables any more. They
 * are kept so a theme can import a custom menu; a later release drops them.
 */
class NavMenu extends Model
{
    protected $fillable = ['key', 'name'];

    public function items(): HasMany
    {
        return $this->hasMany(NavMenuItem::class, 'menu_id')->orderBy('sort_order')->orderBy('id');
    }
}
