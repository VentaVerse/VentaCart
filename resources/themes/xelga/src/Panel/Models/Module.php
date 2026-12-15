<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved module (a slider, a banner, a products block...); its id is the number shown for custom CSS. */
class Module extends Model
{
    protected $table = 'xelga_modules';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'status' => 'array', 'enabled' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
