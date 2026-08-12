<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApiKeyStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'in:public_read,catalog_read,catalog_write,orders_read,orders_write,media_read,media_write'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
