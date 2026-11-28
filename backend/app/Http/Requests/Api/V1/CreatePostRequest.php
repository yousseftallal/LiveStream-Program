<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreatePostRequest extends FormRequest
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
            'content_text' => ['nullable', 'string', 'max:5000', 'required_without:poll'],
            'visibility' => ['sometimes', 'in:public,followers,private'],
            'poll' => ['nullable', 'array:question,options,allows_multiple,closes_at'],
            'poll.question' => ['required_with:poll', 'string', 'max:240'],
            'poll.options' => ['required_with:poll', 'array', 'min:2', 'max:6'],
            'poll.options.*' => ['required', 'string', 'distinct:ignore_case', 'max:120'],
            'poll.allows_multiple' => ['sometimes', 'boolean'],
            'poll.closes_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
