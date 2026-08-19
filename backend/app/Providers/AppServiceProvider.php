<?php

namespace App\Providers;

use App\Contracts\HashChainService as HashChainServiceInterface;
use App\Contracts\IntegritySigner;
use App\Contracts\MediaStorageDriver;
use App\Contracts\NotificationServiceInterface;
use App\Contracts\PaymentServiceInterface;
use App\Contracts\SmsProvider;
use App\Contracts\TenantRepository;
use App\Infrastructure\Notifications\NullSmsProvider;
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
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip().'|'.$request->input('email')));
        RateLimiter::for('otp', fn (Request $request) => Limit::perMinute(5)->by($request->ip().'|'.$request->input('mobile')));
        RateLimiter::for('store-auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('recovery', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        Queue::failing(function (JobFailed $event): void {
            Log::channel('api')->critical('queue.job_failed', [
                'connection' => $event->connectionName,
                'job' => $event->job->resolveName(),
                'exception' => $event->exception::class,
            ]);
        });
    }
}
