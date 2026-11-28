<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveRoomResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'cover_url' => $this->cover_url,
            'status' => $this->status,
            'visibility' => $this->visibility,
            'current_viewer_count' => (int) $this->current_viewer_count,
            'started_at' => $this->started_at?->toISOString(),
            'host' => $this->whenLoaded('host', fn (): array => [
                'id' => $this->host->id,
                'username' => $this->host->username,
                'display_name' => $this->host->profile?->display_name,
                'avatar_url' => $this->host->profile?->avatar_url,
                'country_code' => $this->host->profile?->country_code,
            ]),
        ];
    }
}
