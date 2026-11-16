<?php

namespace App\Http\Requests;

use App\Services\OwnerAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('owner') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['unit_id' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail): void {
            if (! app(OwnerAccess::class)->units($this->user())->whereKey($value)->exists()) {
                $fail('Select a unit linked to your ownership record.');
            }
        }], 'category_id' => ['required', Rule::exists('categories', 'id')->whereNull('deleted_at')], 'ticket_service_id' => ['nullable', Rule::exists('ticket_services', 'id')->whereNull('deleted_at')], 'subject' => ['required', 'string', 'max:255'], 'description' => ['required', 'string', 'max:10000'], 'client_id' => ['prohibited'], 'client_type' => ['prohibited'], 'priority_status_id' => ['prohibited'], 'ticket_status_id' => ['prohibited'], 'assigned_to' => ['prohibited'], 'property_id' => ['prohibited'], 'files' => ['nullable', 'array', 'max:5'], 'files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:10240']];
    }
}
