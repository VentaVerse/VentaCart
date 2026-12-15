<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A named raw value: a breakpoint, color, font, font size, spacing or items per row. */
class Variable extends Model
{
    protected $table = 'xelga_variables';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
