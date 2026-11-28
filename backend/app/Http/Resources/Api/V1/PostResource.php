<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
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
            'user' => new UserResource($this->whenLoaded('user')),
            'content_text' => $this->content_text,
            'visibility' => $this->visibility,
            'published_at' => $this->published_at?->toISOString(),
            'media' => $this->whenLoaded('media'),
            'likes_count' => (int) ($this->like_count ?? 0),
            'comments_count' => (int) ($this->comment_count ?? 0),
            'liked_by_me' => (bool) ($this->liked_by_me ?? false),
            'poll' => $this->whenLoaded('poll', function (): ?array {
                if ($this->poll === null) {
                    return null;
                }

                return [
                    'id' => $this->poll->id,
                    'question' => $this->poll->question,
                    'allows_multiple' => $this->poll->allows_multiple,
                    'status' => $this->poll->status,
                    'closes_at' => $this->poll->closes_at?->toISOString(),
                    'options' => $this->poll->options->map(static fn ($option): array => [
                        'id' => $option->id,
                        'text' => $option->option_text,
                    ]),
                ];
            }),
        ];
    }
}
