<?php

namespace App\Tenancy;

class HostNormalizer
{
    public function normalize(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host), '.'));

        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        return preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $host) === 1
            ? $host
            : null;
    }
}
