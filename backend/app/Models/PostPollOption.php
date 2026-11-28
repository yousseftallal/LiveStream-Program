<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostPollOption extends Model
{
    public $timestamps = false;

    protected $table = 'post_poll_options';

    protected $fillable = ['poll_id', 'option_text', 'sort_order', 'created_at'];

    public function poll(): BelongsTo
    {
        return $this->belongsTo(PostPoll::class, 'poll_id');
    }
}
