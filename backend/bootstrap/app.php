<?php

use App\Console\Commands\TestCommand;
use App\Http\Middleware\GenerateRequestId;
use App\Http\Middleware\RequirePlatformAdmin;
use App\Http\Middleware\RequireTenantMembership;
use App\Http\Middleware\ResolveTenantFromHost;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        // Override Collision's `artisan test` so the PHPUnit subprocess honours
        // the project php.ini (D-010) and loads sodium/gd/exif/intl. Registered
        // explicitly so it takes precedence over the package-discovered command.
        TestCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'tenant.resolve' => ResolveTenantFromHost::class,
            'platform.admin' => RequirePlatformAdmin::class,
            // `tenant.member` (any active member) or `tenant.role:owner,manager`.
            'tenant.member' => RequireTenantMembership::class,
            'tenant.role' => RequireTenantMembership::class,
        ]);

        $middleware->appendToGroup('api', GenerateRequestId::class);

        // D-025: owner panel uses Sanctum session cookies. Add stateful and session
        // middleware to the `api` group so the SPA can authenticate via cookies.
        $middleware->appendToGroup('api', EnsureFrontendRequestsAreStateful::class);
        $middleware->appendToGroup('api', EncryptCookies::class);
        $middleware->appendToGroup('api', StartSession::class);

        // D-013: tenant resolution and membership enforcement MUST run before
        // route-model binding (`SubstituteBindings`), otherwise bound tenant-
        // owned models are resolved with an empty TenantContext and the
        // `BelongsToTenant` global scope collapses to `WHERE 1 = 0`, surfacing
        // as 404 instead of the intended 403/422. The default `api` group
        // already prepends SubstituteBindings, so we force these two middlewares
        // to a higher priority than SubstituteBindings in the kernel.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantFromHost::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireTenantMembership::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, $request) {
            if ($request->expectsJson()) {
                $requestId = $request->headers->get('X-Request-Id');

                if ($e instanceof ValidationException) {
                    return $e->response?->header('X-Request-Id', $requestId)
                        ?? response()->json([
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

            $requestId = $request->headers->get('X-Request-Id');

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
