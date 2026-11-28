<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiveRoom extends Model
{
    protected $table = 'live_rooms';

    protected $fillable = ['host_user_id', 'category_id', 'title', 'cover_url', 'status', 'provider', 'provider_channel_id', 'provider_metadata', 'visibility', 'started_at', 'ended_at', 'peak_viewer_count', 'current_viewer_count'];

    protected function casts(): array
    {
        return ['provider_metadata' => 'array', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_user_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(LiveRoomParticipant::class, 'room_id');
    }
}
