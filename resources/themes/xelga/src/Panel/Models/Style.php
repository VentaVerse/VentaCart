<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A named look of one kind of part (a button, a product card, a title...). */
class Style extends Model
{
    protected $table = 'xelga_styles';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
