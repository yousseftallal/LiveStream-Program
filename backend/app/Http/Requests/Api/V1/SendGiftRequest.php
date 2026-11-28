<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendGiftRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'gift_id' => ['required', 'integer', 'exists:gifts,id'],
            'receiver_user_id' => ['required', 'integer', 'exists:users,id'],
            'room_id' => ['nullable', 'integer', 'exists:live_rooms,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'idempotency_key' => ['required', 'string', 'min:12', 'max:128'],
        ];
    }
}
