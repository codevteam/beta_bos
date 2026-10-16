<?php

declare(strict_types=1);

namespace Tests\Helpers;

use App\Contracts\GatewaySecretRepository;
use App\Infrastructure\Persistence\ArrayGatewaySecretRepository;
use App\Models\Gateway;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/**
 * Standardized gateway authentication helpers for tests.
 *
 * Usage:
 *   1. Call setUpGatewayForTenant() once per tenant in setUp or test method
 *   2. Use gatewayRequest() for all API calls that need gateway auth
 *   3. Use browserRequest() for tests that explicitly test direct browser access (should fail with 401)
 */
trait GatewayTestHelper
{
    protected array $tenantGateways = [];

    protected array $tenantGatewaySecrets = [];

    /**
     * Provision a gateway for a tenant and bind it to the GatewaySecretRepository.
     * Call once per tenant in setUp or test method.
     */
    protected function setUpGatewayForTenant(Tenant $tenant): Gateway
    {
        if (isset($this->tenantGateways[$tenant->id])) {
            return $this->tenantGateways[$tenant->id];
        }

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        $gateway->update([
            'secret_hash' => Gateway::hashSecret($secret),
            'secret_prefix' => substr($secret, 0, 16),
        ]);

        $this->tenantGateways[$tenant->id] = $gateway;
        $this->tenantGatewaySecrets[$tenant->id] = $secret;

        // Bind a shared repository instance with all tenant secrets
        $repo = new ArrayGatewaySecretRepository;
        foreach ($this->tenantGatewaySecrets as $tid => $sec) {
            $gw = $this->tenantGateways[$tid] ?? null;
            if ($gw !== null) {
                $repo->store($gw->public_id, $sec);
            }
        }
        $this->app->instance(GatewaySecretRepository::class, $repo);

        return $gateway;
    }

    /**
     * Make an API request with gateway authentication headers.
     * Automatically includes body hash and unique nonce.
     */
    protected function gatewayRequest(
        string $method,
        string $uri,
        ?Tenant $tenant = null,
        array $data = [],
        ?string $token = null,
        ?string $host = null,
        array $extraHeaders = []
    ): TestResponse {
        $tenant ??= $this->resolveTenantFromHost($host);

        if ($tenant === null) {
            throw new \LogicException('Tenant must be provided or resolvable from host');
        }

        // Ensure gateway is provisioned
        $this->setUpGatewayForTenant($tenant);

        $host ??= $this->tenantHosts[$tenant->id] ?? $tenant->slug.'.'.rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');

        $url = $this->absoluteUrl($uri, $host);
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY) ?? '';

        // Compute body hash - handle file uploads (multipart) and JSON data
        $bodyHash = '';
        if (! in_array(strtoupper($method), ['GET', 'HEAD', 'DELETE'], true)) {
            $hasFile = false;
            if (is_array($data)) {
                foreach ($data as $value) {
                    if ($value instanceof UploadedFile) {
                        $hasFile = true;
                        break;
                    }
                }
            }
            if ($hasFile) {
                // For multipart requests, we can't easily compute the same hash as the middleware
                // because the test client encodes the multipart body differently.
                // Use empty hash as the middleware will also have difficulty with this in tests.
                // In production, the gateway signer would compute hash from raw request body.
                $bodyHash = '';
            } else {
                $encoded = json_encode($data);
                $bodyHash = $encoded !== false ? hash('sha256', $encoded) : '';
            }
        }
        $nonce = bin2hex(random_bytes(32));

        $gateway = $this->tenantGateways[$tenant->id];
        $secret = $this->tenantGatewaySecrets[$tenant->id];

        $timestamp = time();
        $canonical = implode("\n", [
            $gateway->public_id,
            (string) $timestamp,
            $nonce,
            strtoupper($method),
            $path,
            $query,
            $bodyHash,
        ]);
        $signature = base64_encode(hash_hmac('sha256', $canonical, $secret, true));

        $headers = array_merge($extraHeaders, [
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) $timestamp,
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ]);

        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $tenantId = $tenant->id;
        if (isset($this->apiKeys[$tenantId]) && ! isset($extraHeaders['X-Store-Api-Key'])) {
            $headers['X-Store-Api-Key'] = $this->apiKeys[$tenantId];
        }

        // Convert headers to server variables for call()
        $serverVars = [];
        foreach ($headers as $key => $value) {
            $serverVars['HTTP_'.strtoupper(str_replace('-', '_', $key))] = $value;
        }

        // Separate files from regular data for multipart requests
        $files = [];
        $postData = $data;
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if ($value instanceof UploadedFile) {
                    $files[$key] = $value;
                    unset($postData[$key]);
                }
            }
        }

        // Ensure multipart requests expect JSON response for proper ValidationException handling
        if (! empty($files) && ! isset($headers['Accept'])) {
            $headers['Accept'] = 'application/json';
            $serverVars['HTTP_ACCEPT'] = 'application/json';
        }

        if (! empty($files)) {
            // Use call() for multipart requests with files
            $response = $this->call(strtoupper($method), $url, $postData, [], $files, $serverVars);
        } else {
            $response = $this->json(strtoupper($method), $url, $data, $headers);
        }

        auth()->forgetGuards();

        return $response;
    }

    /**
     * Make a direct browser request WITHOUT gateway authentication.
     * Use for tests that verify direct access is rejected (expect 401/404).
     */
    protected function browserRequest(
        string $method,
        string $uri,
        array $data = [],
        ?string $token = null,
        ?string $host = null,
        array $extraHeaders = []
    ): TestResponse {
        $host ??= $this->tenantHost();
        $url = $this->absoluteUrl($uri, $host);

        $headers = $extraHeaders;
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        // Extract tenant ID from host for API key
        $tenantId = null;
        foreach ($this->tenantHosts as $id => $h) {
            if ($h === $host) {
                $tenantId = $id;
                break;
            }
        }

        if ($tenantId !== null && isset($this->apiKeys[$tenantId])) {
            $headers['X-Store-Api-Key'] = $this->apiKeys[$tenantId];
        }

        // NO gateway headers - this simulates direct browser access
        $response = $this->json(strtoupper($method), $url, $data, $headers);
        auth()->forgetGuards();

        return $response;
    }

    private function resolveTenantFromHost(?string $host): ?Tenant
    {
        if ($host === null) {
            return null;
        }
        foreach ($this->tenantHosts as $id => $h) {
            if ($h === $host) {
                return Tenant::find($id);
            }
        }

        return null;
    }

    private function absoluteUrl(string $uri, string $host): string
    {
        if (preg_match('#^https?://#i', $uri)) {
            return $uri;
        }
        $path = str_starts_with($uri, '/') ? $uri : '/'.$uri;

        return 'http://'.$host.$path;
    }
}
