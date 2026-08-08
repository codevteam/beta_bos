<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

Route::get('/', function () {
    return redirect('/panel');
});

Route::get('/sanctum/csrf-cookie', function (): Response {
    return response()->noContent();
});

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
