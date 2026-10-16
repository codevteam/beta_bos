<?php

namespace App\Providers;

use App\Contracts\GatewaySecretRepository;
use App\Contracts\HashChainService as HashChainServiceInterface;
use App\Contracts\IntegritySigner;
use App\Contracts\MediaStorageDriver;
use App\Contracts\NotificationServiceInterface;
use App\Contracts\PaymentServiceInterface;
use App\Contracts\SmsProvider;
use App\Contracts\TenantRepository;
use App\Infrastructure\Notifications\NullSmsProvider;
use App\Infrastructure\Persistence\ArrayGatewaySecretRepository;
use App\Infrastructure\Persistence\EloquentTenantRepository;
use App\Infrastructure\Security\Ed25519IntegritySigner;
use App\Services\DbHashChainService;
use App\Services\FakeNotificationService;
use App\Services\FakePaymentService;
use App\Services\LocalMediaStorageDriver;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(TenantRepository::class, EloquentTenantRepository::class);
        $this->app->singleton(GatewaySecretRepository::class, function (): GatewaySecretRepository {
            // T-527-B: gateway credentials reach Core only through the runtime
            // environment as a JSON map of public_id => raw secret. They are
            // never stored in the database, config cache, files or logs.
            $repository = new ArrayGatewaySecretRepository;

            $raw = (string) env('GATEWAY_SECRETS');

            if ($raw !== '') {
                $decoded = json_decode($raw, true);

                if (is_array($decoded)) {
                    foreach ($decoded as $publicId => $secret) {
                        if (is_string($publicId) && $publicId !== '' && is_string($secret) && $secret !== '') {
                            $repository->store($publicId, $secret);
                        }
                    }
                }
            }

            return $repository;
        });
        $this->app->bind(SmsProvider::class, NullSmsProvider::class);
        $this->app->bind(IntegritySigner::class, Ed25519IntegritySigner::class);
        $this->app->bind(HashChainServiceInterface::class, DbHashChainService::class);
        $this->app->bind(PaymentServiceInterface::class, FakePaymentService::class);
        $this->app->bind(NotificationServiceInterface::class, FakeNotificationService::class);
        $this->app->bind(MediaStorageDriver::class, LocalMediaStorageDriver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiters();
        $this->configureQueueFailureLogging();
    }

    private function configureRateLimiters(): void
    {
        // Platform login: 5/min by IP + normalized email.
        RateLimiter::for('login', function (Request $request): Limit {
            $max = (int) env('RATE_LIMIT_LOGIN', 5);
            if ($max <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($max)->by(
                $request->ip().'|'.mb_strtolower($request->input('email', ''))
            );
        });

        // OTP: 5/min by IP + normalized mobile.
        RateLimiter::for('otp', function (Request $request): Limit {
            return Limit::perMinute(5)->by(
                $request->ip().'|'.preg_replace('/[^0-9+]/', '', $request->input('mobile', ''))
            );
        });

        // Store admin login / storefront login: 10/min by IP + tenant + email.
        // Uses the resolved tenant context (set by tenant.resolve middleware)
        // rather than raw host, so different subdomains for the same tenant
        // share the same rate limit, and different tenants are isolated.
        RateLimiter::for('store-auth', function (Request $request): Limit {
            $max = (int) env('RATE_LIMIT_STORE_AUTH', 10);
            if ($max <= 0) {
                return Limit::none();
            }

            $tenantContext = app(TenantContext::class);
            $tenantId = $tenantContext->hasTenant() ? (string) $tenantContext->id() : $request->getHost();

            return Limit::perMinute($max)->by(
                $request->ip().'|'.$tenantId.'|'.mb_strtolower($request->input('email', ''))
            );
        });

        // Registration: 3/min by IP + normalized email.
        RateLimiter::for('registration', function (Request $request): Limit {
            $max = (int) env('RATE_LIMIT_REGISTRATION', 3);
            if ($max <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($max)->by(
                $request->ip().'|'.mb_strtolower($request->input('email', ''))
            );
        });

        // Recovery / password reset: 3/min by IP + normalized email.
        RateLimiter::for('recovery', function (Request $request): Limit {
            $max = (int) env('RATE_LIMIT_RECOVERY', 3);
            if ($max <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($max)->by(
                $request->ip().'|'.mb_strtolower($request->input('email', ''))
            );
        });

        // Checkout: 30/min by tenant + authenticated customer + IP.
        RateLimiter::for('checkout', function (Request $request): Limit {
            $max = (int) env('RATE_LIMIT_CHECKOUT', 30);
            if ($max <= 0) {
                return Limit::none();
            }

            $tenantId = app(TenantContext::class)->hasTenant()
                ? app(TenantContext::class)->id()
                : 'none';
            $userId = $request->user()?->getKey() ?? 'anon';

            return Limit::perMinute($max)->by(
                $request->ip().'|'.$tenantId.'|'.$userId
            );
        });
    }

    private function configureQueueFailureLogging(): void
    {
        Queue::failing(function (JobFailed $event): void {
            Log::channel('api')->critical('queue.job_failed', [
                'connection' => $event->connectionName,
                'job' => $event->job->resolveName(),
                'exception' => $event->exception::class,
            ]);
        });
    }
}
