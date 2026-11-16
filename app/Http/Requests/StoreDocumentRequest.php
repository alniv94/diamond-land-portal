<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('owner') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['files' => ['required', 'array', 'max:5'], 'files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240']];
    }
}
