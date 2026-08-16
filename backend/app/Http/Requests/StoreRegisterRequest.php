<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $passwordRules = ['required', 'string', 'min:'.config('password.min_length'), 'confirmed'];

        if (config('password.require_uppercase')) {
            $passwordRules[] = 'regex:/[A-Z]/';
        }
        if (config('password.require_lowercase')) {
            $passwordRules[] = 'regex:/[a-z]/';
        }
        if (config('password.require_numbers')) {
            $passwordRules[] = 'regex:/[0-9]/';
        }
        if (config('password.require_special_characters')) {
            $passwordRules[] = 'regex:/[^A-Za-z0-9]/';
        }

        return [
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:tenants,slug'],
            'store_name' => ['required', 'string', 'max:255'],
            'manager_first_name' => ['required', 'string', 'max:255'],
            'manager_last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => $passwordRules,
        ];
    }
}
