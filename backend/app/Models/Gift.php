<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gift extends Model
{
    protected $table = 'gifts';

    protected $fillable = ['category_id', 'animation_id', 'code', 'name', 'icon_url', 'price_coins', 'is_active', 'sort_order', 'available_from', 'available_until'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'available_from' => 'datetime', 'available_until' => 'datetime'];
    }
}
