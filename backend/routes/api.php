<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Customer\CartController;
use App\Http\Controllers\Api\V1\Customer\CheckoutController;
use App\Http\Controllers\Api\V1\Customer\CustomerOrderController;
use App\Http\Controllers\Api\V1\Customer\PaymentCallbackController;
use App\Http\Controllers\Api\V1\DocsController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\Platform\Auth\PlatformAuthController;
use App\Http\Controllers\Api\V1\Platform\TenantController;
use App\Http\Controllers\Api\V1\PublicStorefrontController;
use App\Http\Controllers\Api\V1\Store\ApiKeyController;
use App\Http\Controllers\Api\V1\Store\Auth\StoreAuthController;
use App\Http\Controllers\Api\V1\Store\CategoryController;
use App\Http\Controllers\Api\V1\Store\DomainController;
use App\Http\Controllers\Api\V1\Store\MediaAssetController;
use App\Http\Controllers\Api\V1\Store\MemberController;
use App\Http\Controllers\Api\V1\Store\OrderController;
use App\Http\Controllers\Api\V1\Store\ProductController;
use App\Http\Controllers\Api\V1\Store\ProductMediaController;
use App\Http\Controllers\Api\V1\Store\ProductVariantController;
use App\Http\Controllers\Api\V1\Store\SettingsController;
use App\Http\Controllers\Api\V1\Store\StorageEndpointController;
use App\Http\Controllers\Api\V1\Storefront\Auth\StorefrontAuthController;
use App\Http\Controllers\Api\V1\StoreInfoController;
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
| 1. Platform admin → auth:sanctum + platform.admin middleware (Bearer token)
| 2. Store admin → session cookie + tenant.resolve + tenant.member (CSRF protected)
| 3. Customer/Storefront → session cookie + tenant.resolve OR api.key (Bearer token)
*/

Route::prefix('v1')->group(function (): void {

    // ── API landing ─────────────────────────────────────────────────────
    Route::get('/', fn () => response()->json([
        'service' => config('app.name', 'Beta BOS'),
        'version' => '1.0.0',
        'links' => [
            'health' => url('/api/v1/health'),
            'docs' => url('/api/v1/docs/openapi'),
        ],
    ]));

    // ── Public (no auth, no tenant) ──────────────────────────────────────
    Route::get('/health', HealthController::class);

    Route::get('/docs/openapi', [DocsController::class, 'openapi']);

    // ── Gateway contract test route ───────────────────────────────────────
    Route::get('/gateway-test', function (): array {
        return ['gateway_authenticated' => true];
    })->middleware(['authenticate.gateway', 'require.gateway.host.match']);

    // ── Platform Admin Auth (Bearer token) ───────────────────────────────
    Route::prefix('platform/auth')->group(function (): void {
        Route::post('/login', [PlatformAuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/logout', [PlatformAuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    // ── Store Admin Auth (Session cookie, CSRF, API key) ──────────────────
    Route::prefix('store/auth')->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'api.key'])->group(function (): void {
        Route::post('/login', [StoreAuthController::class, 'login'])->middleware(['web', 'throttle:store-auth']);
        Route::post('/logout', [StoreAuthController::class, 'logout'])->middleware(['web']);
        Route::post('/rotate', [StoreAuthController::class, 'rotate'])->middleware(['web']);
    });

    Route::post('/store/auth/recover', [StoreAuthController::class, 'recover'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'web', 'throttle:recovery']);

    // ── Store Admin Registration (no API key required) ────────────────────
    Route::post('/store/register', [StoreAuthController::class, 'register'])->middleware(['web', 'throttle:registration']);

    // ── Storefront/Customer Auth (Session cookie, CSRF — no API key) ─────
    Route::prefix('storefront/auth')->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve'])->group(function (): void {
        Route::post('/register', [StorefrontAuthController::class, 'register'])->middleware(['web', 'throttle:registration']);
        Route::post('/login', [StorefrontAuthController::class, 'login'])->middleware(['web', 'throttle:store-auth']);
        Route::post('/logout', [StorefrontAuthController::class, 'logout'])->middleware(['web']);
    });

    // ── Password Reset (shared) ──────────────────────────────────────────
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['web', 'throttle:recovery']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware(['web', 'throttle:recovery']);

    // ── OTP Auth (shared, token-based) ───────────────────────────────────
    Route::post('/auth/otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:otp');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp');

    // ── Public storefront (tenant resolved from gateway credential + host binding) ─
    Route::get('/public/products', [PublicStorefrontController::class, 'products'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match']);

    Route::get('/public/products/{slug}', [PublicStorefrontController::class, 'product'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match']);

    Route::get('/public/categories', [PublicStorefrontController::class, 'categories'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match']);

    // ── Store info (bootstrap: api key only, no tenant resolve) ────────────────────
    Route::get('/store/info', StoreInfoController::class)
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'bootstrap.api.key']);

    // ── Authenticated user identity (no tenant resolution) ────────────────
    Route::get('/me', MeController::class)
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'auth:sanctum']);

    // ── Platform admin (no tenant context, platform admin only) ──────────
    Route::prefix('platform')->middleware(['auth:sanctum', 'platform.admin'])->group(function (): void {
        Route::get('/tenants', [TenantController::class, 'index']);
        Route::post('/tenants', [TenantController::class, 'store']);
    });

    // ── Store admin (tenant resolved + api key + session + membership) ───────────────────────
    Route::prefix('store')->middleware([
        'authenticate.gateway',
        'require.gateway.host.match',
        'tenant.resolve',
        'api.key',
        'auth:sanctum',
        'tenant.member',
        'store.admin',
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

        Route::get('/storage-endpoints', [StorageEndpointController::class, 'index'])
            ->middleware('tenant.role:owner');
        Route::post('/storage-endpoints', [StorageEndpointController::class, 'store'])
            ->middleware('tenant.role:owner');
        Route::delete('/storage-endpoints/{endpoint}', [StorageEndpointController::class, 'destroy'])
            ->middleware('tenant.role:owner');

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
        Route::get('/categories/suggested', [CategoryController::class, 'suggested']);
        Route::post('/categories', [CategoryController::class, 'store'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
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
        Route::post('/products/{product}/media/upload-intent', [ProductMediaController::class, 'uploadIntent'])
            ->middleware('tenant.role:owner,manager,editor');
        Route::post('/products/{product}/media/finalize', [ProductMediaController::class, 'finalize'])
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
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve']);

    Route::get('/media/{mediaAsset}/download', [MediaAssetController::class, 'download'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'api.key']);

    // ── Customer checkout (tenant resolved + customer auth — no API key) ──
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'auth:sanctum', 'customer', 'throttle:checkout']);

    Route::post('/payments/callback', [PaymentCallbackController::class, 'callback'])
        ->middleware(['signed', 'tenant.resolve', 'api.key'])
        ->name('api.v1.payments.callback');

    // ── Customer cart (tenant resolved + customer auth — no API key) ──────
    Route::prefix('cart')->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'auth:sanctum', 'customer'])->group(function (): void {
        Route::get('/', [CartController::class, 'index']);
        Route::post('/items', [CartController::class, 'addItem']);
        Route::patch('/items/{itemId}', [CartController::class, 'updateItem']);
        Route::delete('/items/{itemId}', [CartController::class, 'removeItem']);
        Route::delete('/', [CartController::class, 'clear']);
    });

    // ── Customer orders (tenant resolved + customer auth — no API key) ───
    Route::prefix('orders')->middleware(['authenticate.gateway', 'require.gateway.host.match', 'tenant.resolve', 'auth:sanctum', 'customer'])->group(function (): void {
        Route::get('/', [CustomerOrderController::class, 'index']);
        Route::get('/{order}', [CustomerOrderController::class, 'show']);
    });
});
