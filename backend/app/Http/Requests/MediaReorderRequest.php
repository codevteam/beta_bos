<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MediaReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'media_asset_ids' => ['required', 'array', 'min:1'],
            'media_asset_ids.*' => ['integer'],
        ];
    }
}
