<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LiveRoomParticipant extends Model
{
    public $timestamps = false;

    protected $table = 'live_room_participants';

    protected $fillable = ['room_id', 'user_id', 'role', 'joined_at', 'left_at', 'metadata'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'left_at' => 'datetime', 'metadata' => 'array'];
    }
}
