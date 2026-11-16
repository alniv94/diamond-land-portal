<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('owner') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['contact_number' => ['required', 'string', 'max:50', 'regex:/^[0-9+(). \\-]{7,50}$/'], 'address' => ['required', 'string', 'max:2000']];
    }
}
