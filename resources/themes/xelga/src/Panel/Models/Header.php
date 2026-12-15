<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved header: desktop and mobile layout, logo, icons, menu, top bar, search and mini cart. */
class Header extends Model
{
    protected $table = 'xelga_headers';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
