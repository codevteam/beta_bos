<?php

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

Route::get('/', function () {
    return redirect('/panel');
});

Route::get('/sanctum/csrf-cookie', function (): Response {
    return response()->noContent();
});

Route::post('/register', function (Request $request): JsonResponse {
    $data = $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'string', 'min:8', 'confirmed'],
    ]);

    $user = User::create([
        'name' => $data['name'],
        'email' => mb_strtolower($data['email']),
        'password' => $data['password'],
    ]);

    Auth::login($user);

    return response()->json([
        'user' => $user->only(['id', 'name', 'email', 'mobile']),
    ]);
})->middleware('web');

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
    $data = $request->validate([
        'email' => ['required', 'email'],
        'token' => ['required', 'string'],
        'password' => ['required', 'string', 'min:8', 'confirmed'],
    ]);

    $record = DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->first();

    if (! $record || ! hash_equals((string) $record->token, $data['token'])) {
        throw ValidationException::withMessages(['email' => ['Invalid or expired reset token.']]);
    }

    $user = User::where('email', mb_strtolower($data['email']))->firstOrFail();
    $user->update(['password' => $data['password']]);

    DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->delete();

    return response()->json(status: 204);
})->middleware('web');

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

    $request->session()->regenerate();

    return response()->json([
        'user' => Auth::user()?->only(['id', 'name', 'email', 'mobile']),
    ]);
})->middleware('web');

Route::post('/logout', function (Request $request): JsonResponse {
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return response()->json(status: 204);
})->middleware('web');

Route::get('/panel/{any?}', function () {
    return view('panel');
})->where('any', '.*')->name('panel');
