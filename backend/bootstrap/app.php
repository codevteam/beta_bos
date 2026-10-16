<?php

use App\Console\Commands\MonitoringCheckCommand;
use App\Console\Commands\TestCommand;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\AuthenticateGateway;
use App\Http\Middleware\BootstrapApiKey;
use App\Http\Middleware\CorsMiddleware;
// HandleCors is auto-registered by the framework as global middleware
// (position 4) and serves as defense-in-depth after CorsMiddleware.
use App\Http\Middleware\GenerateRequestId;
use App\Http\Middleware\LogHttpRequests;
use App\Http\Middleware\RequireCustomer;
use App\Http\Middleware\RequireGatewayHostMatch;
use App\Http\Middleware\RequirePlatformAdmin;
use App\Http\Middleware\RequireStoreAdmin;
use App\Http\Middleware\RequireTenantMembership;
use App\Http\Middleware\ResolveTenantFromHost;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        TestCommand::class,
        MonitoringCheckCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        // CorsMiddleware is the primary CORS handler, registered in
        // the global stack BEFORE HandleCors so it intercepts OPTIONS
        // preflight and strips bad headers for disallowed origins.
        // HandleCors remains active as defense-in-depth for actual requests.
        // Both read from config('cors.allowed_origins').
        $middleware->prepend(CorsMiddleware::class);

        $middleware->alias([
            'tenant.resolve' => ResolveTenantFromHost::class,
            'bootstrap.api.key' => BootstrapApiKey::class,
            'platform.admin' => RequirePlatformAdmin::class,
            'tenant.member' => RequireTenantMembership::class,
            'tenant.role' => RequireTenantMembership::class,
            'store.admin' => RequireStoreAdmin::class,
            'customer' => RequireCustomer::class,
            'api.key' => AuthenticateApiKey::class,
            'auth' => Authenticate::class,
            'authenticate.gateway' => AuthenticateGateway::class,
            'require.gateway.host.match' => RequireGatewayHostMatch::class,
        ]);

        $middleware->appendToGroup('api', TrustProxies::class);
        $middleware->appendToGroup('api', GenerateRequestId::class);
        $middleware->appendToGroup('api', EnsureFrontendRequestsAreStateful::class);
        $middleware->appendToGroup('api', EncryptCookies::class);
        $middleware->appendToGroup('api', StartSession::class);
        $middleware->appendToGroup('api', SecurityHeadersMiddleware::class);
        $middleware->appendToGroup('api', LogHttpRequests::class);

        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantFromHost::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireTenantMembership::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, $request) {
            // Always ensure a request ID is present — even when the client
            // didn't send one, GenerateRequestId may not have run (exception
            // thrown mid-middleware). Fall back to a UUID so every error
            // response carries a non-null request_id in body + header.
            $requestId = $request->headers->get('X-Request-Id')
                ?? (string) Str::uuid();

            // Propagate to the request so LogHttpRequests and any downstream
            // logger sees the same non-null request ID.
            $request->headers->set('X-Request-Id', $requestId);

            // The signed middleware rejects expired or modified payment
            // callback URLs with a generic 403; render it with the API error
            // contract so clients get code, params and request_id.
            if ($e instanceof HttpException && $e->getStatusCode() === 403 && $request->routeIs('api.v1.payments.callback')) {
                return response()->json([
                    'code' => 'SIGNATURE_INVALID',
                    'message' => 'Invalid or expired callback URL signature.',
                    'request_id' => $requestId,
                    'params' => ['signature' => 'invalid_or_expired'],
                ], 403)->header('X-Request-Id', $requestId);
            }

            if ($request->expectsJson()) {
                if ($e instanceof ValidationException) {
                    return $e->response?->header('X-Request-Id', $requestId)
                        ?? response()->json([
                            'code' => 'VALIDATION_ERROR',
                            'message' => $e->getMessage(),
                            'request_id' => $requestId,
                            'errors' => $e->errors(),
                        ], 422)->header('X-Request-Id', $requestId);
                }

                if ($e instanceof AuthenticationException) {
                    return response()->json([
                        'message' => 'Unauthenticated.',
                        'request_id' => $requestId,
                    ], 401)->header('X-Request-Id', $requestId);
                }

                if ($e instanceof TokenMismatchException) {
                    return response()->json([
                        'message' => $e->getMessage(),
                        'request_id' => $requestId,
                    ], 419)->header('X-Request-Id', $requestId);
                }

                $status = 500;

                if ($e instanceof HttpExceptionInterface) {
                    $status = $e->getStatusCode();
                } elseif (method_exists($e, 'getStatusCode')) {
                    $status = $e->getStatusCode();
                }

                $message = $status >= 500 ? 'Server Error' : $e->getMessage();

                return response()->json([
                    'message' => $message,
                    'request_id' => $requestId,
                ], $status)->header('X-Request-Id', $requestId);
            }

            if ($e instanceof TokenMismatchException) {
                return response()->view('errors.generic', [
                    'message' => 'نشست شما منقضی شده است',
                ], 419)->header('X-Request-Id', $requestId);
            }

            if ($e instanceof AuthenticationException) {
                return response()->view('errors.generic', [
                    'message' => 'Unauthenticated.',
                ], 401)->header('X-Request-Id', $requestId);
            }

            if ($e instanceof HttpExceptionInterface) {
                return response()->view('errors.generic', [
                    'message' => match ($e->getStatusCode()) {
                        404 => 'صفحه مورد نظر یافت نشد',
                        405 => 'روش درخواست مجاز نیست',
                        419 => 'نشست شما منقضی شده است',
                        429 => 'تعداد درخواست‌ها بیش از حد مجاز است',
                        default => 'خطایی رخ داده است',
                    },
                ], $e->getStatusCode())->header('X-Request-Id', $requestId);
            }

            return response()->view('errors.generic', [
                'message' => 'Server Error',
            ], 500)->header('X-Request-Id', $requestId);
        });
    })->create();
