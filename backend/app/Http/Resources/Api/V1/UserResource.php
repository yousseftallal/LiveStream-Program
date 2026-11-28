<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'username' => $this->username,
            'display_name' => $this->whenLoaded('profile', fn () => $this->profile?->display_name),
            'gender' => $this->whenLoaded('profile', fn () => $this->profile?->gender),
            'birth_date' => $this->whenLoaded('profile', fn () => $this->profile?->birth_date?->toDateString()),
            'bio' => $this->whenLoaded('profile', fn () => $this->profile?->bio),
            'avatar_url' => $this->whenLoaded('profile', fn () => $this->profile?->avatar_url),
            'country_code' => $this->whenLoaded('profile', fn () => $this->profile?->country_code),
            'region' => $this->whenLoaded('profile', fn () => $this->profile?->region),
            'city' => $this->whenLoaded('profile', fn () => $this->profile?->city),
            'account_status' => $this->account_status,
            'registered_at' => $this->registered_at?->toISOString(),
        ];
    }
}
