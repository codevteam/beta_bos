<?php

namespace Tests;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;

/**
 * CORS verification in a fresh PHP process.
 *
 * Config overrides inside a single PHPUnit process cannot fully simulate
 * production because env() is frozen at bootstrap.  These tests spawn a
 * separate PHP process with APP_ENV=production and real env vars.
 */
class FreshProcessCorsTest extends TestCase
{
    private static string $phpBin = 'C:/php/php-8.4.24/php.exe';

    private static string $phpIni = '../.php/php.ini';

    /**
     * Run a PHP script in a fresh process with the given env vars.
     */
    private static function freshProcess(array $envVars, string $phpCode): string
    {
        $vendorPath = realpath(__DIR__.'/../../vendor/autoload.php');
        $bootstrapPath = realpath(__DIR__.'/../../bootstrap/app.php');

        $script = "<?php\n"
            ."require '{$vendorPath}';\n"
            ."\$app = require_once '{$bootstrapPath}';\n"
            .$phpCode;

        $tmpFile = tempnam(sys_get_temp_dir(), 'cct_').'.php';
        file_put_contents($tmpFile, $script);

        try {
            $env = array_merge($_ENV, $envVars);

            $process = new Process([
                self::$phpBin,
                '-c', self::$phpIni,
                $tmpFile,
            ], null, $env);

            $process->setTimeout(20);
            $process->run();

            return trim($process->getOutput());
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Make a request through the Laravel kernel in a fresh process and
     * return all response headers as a newline-delimited string.
     */
    private static function requestHeaders(
        array $envVars,
        string $method,
        string $uri,
        array $httpHeaders = [],
    ): string {
        $headersJson = json_encode($httpHeaders);

        // Use unique markers that won't match anything else in the template.
        $template = <<<'PHP'
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$server = [
    'HTTP_HOST' => 'api.beta-bos.test',
    'SERVER_NAME' => 'api.beta-bos.test',
];
foreach (json_decode(__HEADERS__, true) as $k => $v) {
    $server['HTTP_'.$k] = $v;
}
$request = \Illuminate\Http\Request::create(__URI__, __METHOD__, [], [], [], $server);
$response = $kernel->handle($request);
foreach ($response->headers->all() as $name => $values) {
    echo strtolower($name).': '.implode(', ', $values).PHP_EOL;
}
PHP;

        $code = str_replace('__METHOD__', var_export($method, true), $template);
        $code = str_replace('__URI__', var_export($uri, true), $code);
        $code = str_replace('__HEADERS__', var_export($headersJson, true), $code);

        return self::freshProcess($envVars, $code);
    }

    // ── 1. Production + one configured origin → only that origin allowed ──

    #[Test]
    public function production_single_origin_allows_configured_origin(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'GET',
            '/api/v1/health',
            ['Origin' => 'https://app.example.com'],
        );

        $this->assertStringContainsString('access-control-allow-origin: https://app.example.com', $output);
        $this->assertStringContainsString('access-control-allow-credentials: true', $output);
    }

    #[Test]
    public function production_single_origin_rejects_unknown_origin(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'GET',
            '/api/v1/health',
            ['Origin' => 'https://evil.com'],
        );

        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    // ── 2. Production + empty env → no CORS origin allowed ────────────────

    #[Test]
    public function production_empty_env_allows_no_origin(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => ''],
            'GET',
            '/api/v1/health',
            ['Origin' => 'https://any-origin.com'],
        );

        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    // ── 3. localhost and unknown origins are rejected ─────────────────────

    #[Test]
    public function production_localhost_rejected_when_not_configured(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'GET',
            '/api/v1/health',
            ['Origin' => 'http://localhost:5173'],
        );

        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    #[Test]
    public function production_127_0_0_1_rejected_when_not_configured(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'GET',
            '/api/v1/health',
            ['Origin' => 'http://127.0.0.1:8000'],
        );

        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    // ── 4. OPTIONS preflight behavior ────────────────────────────────────

    #[Test]
    public function production_preflight_allowed_origin_returns_cors_headers(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'OPTIONS',
            '/api/v1/health',
            [
                'Origin' => 'https://app.example.com',
                'Access-Control-Request-Method' => 'GET',
            ],
        );

        $this->assertStringContainsString('access-control-allow-origin: https://app.example.com', $output);
        $this->assertStringContainsString('access-control-allow-methods:', $output);
        $this->assertStringContainsString('access-control-max-age:', $output);
    }

    #[Test]
    public function production_preflight_disallowed_origin_no_cors_headers(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'OPTIONS',
            '/api/v1/health',
            [
                'Origin' => 'https://evil.com',
                'Access-Control-Request-Method' => 'GET',
            ],
        );

        $this->assertStringContainsString('vary:', $output);
        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    #[Test]
    public function production_preflight_no_origin_passes_through(): void
    {
        $output = self::requestHeaders(
            ['CORS_ALLOWED_ORIGINS' => 'https://app.example.com'],
            'OPTIONS',
            '/api/v1/health',
            [],  // No Origin header
        );

        $this->assertStringNotContainsString('access-control-allow-origin', $output);
    }

    // ── 5. Multiple origins in production ─────────────────────────────────

    #[Test]
    public function production_multiple_origins_allows_listed_rejects_unlisted(): void
    {
        $env = ['CORS_ALLOWED_ORIGINS' => 'https://a.example.com,https://b.example.com'];

        $output1 = self::requestHeaders($env, 'GET', '/api/v1/health', ['Origin' => 'https://a.example.com']);
        $this->assertStringContainsString('access-control-allow-origin: https://a.example.com', $output1);

        $output2 = self::requestHeaders($env, 'GET', '/api/v1/health', ['Origin' => 'https://b.example.com']);
        $this->assertStringContainsString('access-control-allow-origin: https://b.example.com', $output2);

        $output3 = self::requestHeaders($env, 'GET', '/api/v1/health', ['Origin' => 'https://c.example.com']);
        $this->assertStringNotContainsString('access-control-allow-origin', $output3);
    }
}
