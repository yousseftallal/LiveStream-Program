<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftTransaction extends Model
{
    public $timestamps = false;

    protected $table = 'gift_transactions';

    protected $guarded = ['id'];
}
