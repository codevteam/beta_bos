<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Customer\CheckoutController;
use App\Http\Controllers\Api\V1\Customer\PaymentCallbackController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\Platform\TenantController;
use App\Http\Controllers\Api\V1\PublicStorefrontController;
use App\Http\Controllers\Api\V1\Store\ApiKeyController;
use App\Http\Controllers\Api\V1\Store\CategoryController;
use App\Http\Controllers\Api\V1\Store\DomainController;
use App\Http\Controllers\Api\V1\Store\MediaAssetController;
use App\Http\Controllers\Api\V1\Store\MemberController;
use App\Http\Controllers\Api\V1\Store\OrderController;
use App\Http\Controllers\Api\V1\Store\ProductController;
use App\Http\Controllers\Api\V1\Store\ProductMediaController;
use App\Http\Controllers\Api\V1\Store\ProductVariantController;
use App\Http\Controllers\Api\V1\Store\SettingsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — /api/v1/
|--------------------------------------------------------------------------
|
| Tenant identity is resolved from the request host via `tenant.resolve`.
| Platform routes are accessed only on the platform-admin host where no
| tenant context is set. Store routes require both tenant resolution and
| an active membership.
|
| Three separate auth paths:
| 1. Platform admin → auth:sanctum + platform.admin middleware
| 2. Store admin → auth:sanctum + tenant.resolve + tenant.member
| 3. Customer → auth:sanctum + tenant.resolve (for future cart/checkout)
*/

Route::prefix('v1')->group(function (): void {

    // ── Public (no auth, no tenant) ──────────────────────────────────────
    Route::get('/health', fn (): array => [
        'status' => 'ok',
        'service' => config('app.name'),
    ]);

    // ── Auth endpoints (token-based, used by all apps) ───────────────────
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:otp');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

    // ── Public storefront (no auth, tenant resolved from host) ────────────
    Route::get('/public/products', [PublicStorefrontController::class, 'products'])->middleware('tenant.resolve');
    Route::get('/public/products/{product:slug}', [PublicStorefrontController::class, 'product'])->middleware('tenant.resolve');
    Route::get('/public/categories', [PublicStorefrontController::class, 'categories'])->middleware('tenant.resolve');

    // ── Authenticated user identity (no tenant resolution) ────────────────
    Route::get('/me', MeController::class)->middleware('auth:sanctum');

    // ── Platform admin (no tenant context, platform admin only) ──────────
    Route::prefix('platform')->middleware(['auth:sanctum', 'platform.admin'])->group(function (): void {
        Route::get('/tenants', [TenantController::class, 'index']);
        Route::post('/tenants', [TenantController::class, 'store']);
    });

    // ── Store admin (tenant resolved + active membership) ────────────────
    Route::prefix('store')->middleware([
        'auth:sanctum',
        'tenant.resolve',
        'tenant.member',
    ])->group(function (): void {

        // API Keys — owner only
        Route::get('/api-keys', [ApiKeyController::class, 'index'])
            ->middleware('tenant.role:owner');
        Route::post('/api-keys', [ApiKeyController::class, 'store'])
            ->middleware('tenant.role:owner');
        Route::delete('/api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])
            ->middleware('tenant.role:owner');

        // Settings — any active member can read; owner/manager can write.
        Route::get('/settings', [SettingsController::class, 'index']);
        Route::patch('/settings/{key}', [SettingsController::class, 'update'])
            ->middleware('tenant.role:owner,manager');

        // Domains — any active member can read; only owner can register/update.
        Route::get('/domains', [DomainController::class, 'index']);
        Route::post('/domains', [DomainController::class, 'store'])
            ->middleware('tenant.role:owner');
        Route::patch('/domains/{domain}', [DomainController::class, 'update'])
            ->middleware('tenant.role:owner');

        // Members — any active member can read; only owner can invite/update.
        Route::get('/members', [MemberController::class, 'index']);
        Route::post('/members', [MemberController::class, 'store'])
            ->middleware('tenant.role:owner');
        Route::patch('/members/{membership}', [MemberController::class, 'update'])
            ->middleware('tenant.role:owner');

        // Catalog — read: any member; content write: owner/manager/content_editor.
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])
            ->middleware('tenant.role:owner,manager,editor');

        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::patch('/products/{product}', [ProductController::class, 'update'])
            ->middleware('tenant.role:owner,manager,editor');

        Route::post('/products/{product}/variants', [ProductVariantController::class, 'store'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::patch('/products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::delete('/products/{product}/variants/{variant}', [ProductVariantController::class, 'destroy'])
            ->middleware('tenant.role:owner,manager,editor');

        Route::get('/products/{product}/media', [ProductMediaController::class, 'index']);
        Route::post('/products/{product}/media', [ProductMediaController::class, 'store'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::delete('/products/{product}/media/{mediaAsset}', [ProductMediaController::class, 'destroy'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::patch('/products/{product}/media/reorder', [ProductMediaController::class, 'reorder'])
            ->middleware('tenant.role:owner,manager,editor');

        Route::post('/media/{mediaAsset}/signed-url', [MediaAssetController::class, 'signedUrl'])
            ->middleware(['auth:sanctum', 'tenant.resolve', 'tenant.member']);

        // Orders — read/cancel: owner, manager, order_operator.
        Route::get('/orders', [OrderController::class, 'index'])
            ->middleware('tenant.role:owner,manager,order_operator');
        Route::get('/orders/{order}', [OrderController::class, 'show'])
            ->middleware('tenant.role:owner,manager,order_operator');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])
            ->middleware('tenant.role:owner,manager,order_operator');
    });

    // ── Media delivery (public/signed) ───────────────────────────────────
    Route::get('/media/{mediaAsset}', [MediaAssetController::class, 'show'])
        ->middleware('tenant.resolve');
    Route::get('/media/{mediaAsset}/download', [MediaAssetController::class, 'download'])
        ->middleware('tenant.resolve');

    // ── Customer checkout (tenant-resolved, guest checkout allowed) ──────
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('tenant.resolve');

    Route::post('/payments/callback', [PaymentCallbackController::class, 'callback'])
        ->middleware('tenant.resolve')
        ->name('api.v1.payments.callback');
});
