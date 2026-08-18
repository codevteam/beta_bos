<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MediaFinalizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'object_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,80}$/'],
            'sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'size' => ['required', 'integer', 'min:1'],
            'mime_type' => ['required', 'string', 'in:image/jpeg,image/png,image/webp'],
            'version' => ['required', 'integer', 'min:1'],
            'signature' => ['required', 'string'],
        ];
    }
}
