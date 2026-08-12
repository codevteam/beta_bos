<?php

use App\Enums\MembershipRole;
use App\Http\Controllers\StorefrontController;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

Route::get('/sanctum/csrf-cookie', function (): Response {
    return response()->noContent();
});

// ── Store Admin Registration (creates store + owner) ──────────────────────
Route::post('/store/register', function (Request $request): JsonResponse {
    $passwordRules = ['required', 'string', 'min:'.config('password.min_length'), 'confirmed'];

    if (config('password.require_uppercase')) {
        $passwordRules[] = 'regex:/[A-Z]/';
    }
    if (config('password.require_lowercase')) {
        $passwordRules[] = 'regex:/[a-z]/';
    }
    if (config('password.require_numbers')) {
        $passwordRules[] = 'regex:/[0-9]/';
    }
    if (config('password.require_special_characters')) {
        $passwordRules[] = 'regex:/[^A-Za-z0-9]/';
    }

    $data = $request->validate([
        'store_name' => ['required', 'string', 'max:255'],
        'manager_first_name' => ['required', 'string', 'max:255'],
        'manager_last_name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => $passwordRules,
    ]);

    $managerName = trim($data['manager_first_name'].' '.$data['manager_last_name']);

    $user = User::create([
        'name' => $managerName,
        'first_name' => $data['manager_first_name'],
        'last_name' => $data['manager_last_name'],
        'email' => mb_strtolower($data['email']),
        'password' => Hash::make($data['password']),
    ]);

    $tenant = Tenant::create([
        'slug' => 'store-'.$user->id,
        'name' => $data['store_name'],
        'status' => 'active',
    ]);

    Domain::create([
        'tenant_id' => $tenant->id,
        'host' => 'store-'.$user->id.'.'.config('tenancy.base_domain', 'beta-bos.test'),
        'type' => 'subdomain',
        'is_primary' => true,
        'status' => 'active',
        'verified_at' => now(),
        'verification_token' => null,
    ]);

    Store::create([
        'tenant_id' => $tenant->id,
        'name' => $data['store_name'],
        'legal_name' => $data['store_name'],
        'status' => 'active',
    ]);

    TenantMembership::create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'role' => MembershipRole::TenantOwner->value,
        'status' => 'active',
    ]);

    Auth::login($user);
    $request->session()->regenerate();

    return response()->json([
        'user' => $user->only(['id', 'name', 'email', 'mobile']),
    ]);
})->middleware('web');

// ── Store Admin Auth (Session cookie, CSRF) ───────────────────────────────
Route::prefix('store/auth')->middleware('web')->group(function (): void {
    Route::post('/login', function (Request $request): JsonResponse {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ])) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        // Verify user has active tenant membership (tenant resolved from host)
        $user = Auth::user();
        if ($user === null || $user->is_platform_admin) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    })->middleware('tenant.resolve');

    Route::post('/logout', function (Request $request): JsonResponse {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    });
});

// ── Platform Admin Auth (Session cookie, CSRF) ────────────────────────────
Route::prefix('platform/auth')->middleware('web')->group(function (): void {
    Route::post('/login', function (Request $request): JsonResponse {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ])) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $user = Auth::user();
        if ($user === null || ! $user->is_platform_admin) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    });

    Route::post('/logout', function (Request $request): JsonResponse {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    });
});

// ── Storefront/Customer Auth (Session cookie, CSRF) ────────────────────────
Route::prefix('storefront/auth')->middleware('web')->group(function (): void {
    Route::post('/login', function (Request $request): JsonResponse {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ])) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        $user = Auth::user();
        if ($user === null || $user->is_platform_admin) {
            Auth::logout();
            abort(403);
        }

        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    })->middleware('tenant.resolve');

    Route::post('/logout', function (Request $request): JsonResponse {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    })->middleware('tenant.resolve');
});

// ── Password Reset (shared) ──────────────────────────────────────────────
Route::post('/forgot-password', function (Request $request): JsonResponse {
    $request->validate(['email' => ['required', 'email']]);

    $token = Str::random(60);

    DB::table('password_reset_tokens')->updateOrInsert(
        ['email' => mb_strtolower($request->email)],
        ['token' => $token, 'created_at' => now()]
    );

    return response()->json(['message' => 'Password reset link sent if the email exists.'], 202);
})->middleware('web');

Route::post('/reset-password', function (Request $request): JsonResponse {
    $passwordRules = ['required', 'string', 'min:'.config('password.min_length'), 'confirmed'];

    if (config('password.require_uppercase')) {
        $passwordRules[] = 'regex:/[A-Z]/';
    }
    if (config('password.require_lowercase')) {
        $passwordRules[] = 'regex:/[a-z]/';
    }
    if (config('password.require_numbers')) {
        $passwordRules[] = 'regex:/[0-9]/';
    }
    if (config('password.require_special_characters')) {
        $passwordRules[] = 'regex:/[^A-Za-z0-9]/';
    }

    $data = $request->validate([
        'email' => ['required', 'email'],
        'token' => ['required', 'string'],
        'password' => $passwordRules,
    ]);

    $record = DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->first();

    if (! $record || ! hash_equals((string) $record->token, $data['token'])) {
        throw ValidationException::withMessages(['email' => ['Invalid or expired reset token.']]);
    }

    $user = User::where('email', mb_strtolower($data['email']))->firstOrFail();
    $user->update(['password' => Hash::make($data['password'])]);

    DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->delete();

    return response()->json(status: 204);
})->middleware('web');

// ── Public SEO endpoints ──────────────────────────────────────────────────
Route::get('/sitemap.xml', [StorefrontController::class, 'sitemap'])->middleware('tenant.resolve');
Route::get('/robots.txt', [StorefrontController::class, 'robots']);

// ── Minimal panel shell for backward compat (serves Vue app in production) ──
Route::get('/panel/{any?}', function () {
    return view('panel');
})->where('any', '.*')->name('panel');
