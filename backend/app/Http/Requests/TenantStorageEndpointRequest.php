<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantStorageEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'endpoint_url' => ['required', 'url', 'max:512', function (string $attribute, mixed $value, Closure $fail): void {
                $parts = parse_url((string) $value);
                $isLocalHttp = config('app.env') === 'local'
                    && config('media.allow_insecure_local_endpoint')
                    && ($parts['scheme'] ?? null) === 'http'
                    && in_array($parts['host'] ?? null, ['127.0.0.1', 'localhost'], true);

                if ($parts === false || isset($parts['user'], $parts['pass'], $parts['query'], $parts['fragment'])
                    || ! isset($parts['host'])
                    || (($parts['scheme'] ?? null) !== 'https' && ! $isLocalHttp)
                    || (filter_var($parts['host'], FILTER_VALIDATE_IP) !== false
                        && filter_var($parts['host'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                        && ! $isLocalHttp)) {
                    $fail('The storage endpoint is not allowed.');
                }
            }],
            'provider' => ['sometimes', 'string', Rule::in(['php-bridge'])],
            'secret' => ['required', 'string', 'min:32', 'max:512'],
        ];
    }
}
