<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MealPrice extends Model
{
    protected $table = 'meal_prices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_until' => 'date'];
    }
}
