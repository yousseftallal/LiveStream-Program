<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    protected $table = 'wallets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['available_balance' => 'integer', 'held_balance' => 'integer', 'version' => 'integer'];
    }
}
