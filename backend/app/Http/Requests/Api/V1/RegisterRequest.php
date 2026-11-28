<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['bail', 'required', 'string', 'alpha_dash:ascii', 'min:3', 'max:32', 'unique:users,username'],
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'email' => ['bail', 'required', 'email:rfc', 'max:254', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['male', 'female'])],
        ];
    }
}
