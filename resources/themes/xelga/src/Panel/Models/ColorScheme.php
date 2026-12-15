<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** Nine roles (background, text, accent...), each pointing at a named color. */
class ColorScheme extends Model
{
    protected $table = 'xelga_color_schemes';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
