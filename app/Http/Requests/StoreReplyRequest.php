<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('owner') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['content' => ['required', 'string', 'max:10000'], 'is_internal' => ['prohibited'], 'author_id' => ['prohibited'], 'author_type' => ['prohibited'], 'files' => ['nullable', 'array', 'max:5'], 'files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:10240']];
    }
}
