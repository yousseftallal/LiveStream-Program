<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostPollVote extends Model
{
    public $timestamps = false;

    protected $table = 'post_poll_votes';

    protected $fillable = ['poll_id', 'option_id', 'user_id', 'created_at'];
}
