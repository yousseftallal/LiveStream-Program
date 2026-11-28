<?php

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('live-room.{roomId}', function ($user, int $roomId): bool {
    return DB::table('live_rooms')
        ->where('id', $roomId)
        ->where('status', 'live')
        ->where(function ($query) use ($user): void {
            $query->where('host_user_id', $user->id)
                ->orWhereExists(function ($participants) use ($user): void {
                    $participants->selectRaw('1')
                        ->from('live_room_participants')
                        ->whereColumn('live_room_participants.room_id', 'live_rooms.id')
                        ->where('live_room_participants.user_id', $user->id)
                        ->whereNull('live_room_participants.left_at');
                });
        })
        ->exists();
});
