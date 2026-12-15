<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A menu of the theme's own: items with one level of nesting and mega panels. */
class ThemeMenu extends Model
{
    protected $table = 'xelga_menus';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
