<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'size' => ['required', 'integer', 'min:1', 'max:5242880'],
            'mime_type' => ['required', 'string', 'in:image/jpeg,image/png,image/webp'],
            'visibility' => ['nullable', 'string', 'in:public,private'],
        ];
    }
}
