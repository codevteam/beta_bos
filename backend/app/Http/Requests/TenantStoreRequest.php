<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TenantStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'alpha_dash', 'max:50', 'unique:tenants'],
            'name' => ['required', 'string', 'max:200'],
            'owner_email' => ['required', 'email', 'exists:users,email'],
            'store_name' => ['required', 'string', 'max:200'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'locale' => ['nullable', 'string', 'max:10'],
        ];
    }
}
