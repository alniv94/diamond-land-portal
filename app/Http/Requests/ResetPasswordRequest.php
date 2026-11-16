<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'size:64'], 'owner_reference' => ['required', 'integer'], 'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()]];
    }
}
