<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PostPoll extends Model
{
    protected $table = 'post_polls';

    protected $fillable = ['post_id', 'question', 'allows_multiple', 'status', 'closes_at'];

    protected function casts(): array
    {
        return ['allows_multiple' => 'boolean', 'closes_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'post_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(PostPollOption::class, 'poll_id')->orderBy('sort_order');
    }
}
