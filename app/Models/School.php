<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A school (tenant). country_code, currency_code, default_locale and timezone form its
 * regional settings (permission settings.regional).
 */
#[Fillable([
    'code', 'name', 'tax_id', 'country_code', 'currency_code', 'default_locale', 'timezone',
    'low_balance_threshold_units', 'active', 'created_by', 'updated_by',
])]
class School extends Model
{
    protected $table = 'schools';

    protected function casts(): array
    {
        return [
            'low_balance_threshold_units' => 'integer',
            'active' => 'boolean',
        ];
    }
}
