<?php

namespace Themes\Xelga\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved footer: its rows and columns placing modules, and five settings of its own. */
class Footer extends Model
{
    protected $table = 'xelga_footers';

    protected $fillable = ['name', 'settings'];

    protected $casts = ['settings' => 'array', 'is_default' => 'boolean'];
}
