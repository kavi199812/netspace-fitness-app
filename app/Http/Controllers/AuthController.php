<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OpenAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, OpenAccess $openAccess): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
        ]);

        $user = User::create($data);
        $user->forceFill(['last_login_at' => now()])->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $openAccess->grantIfOpen($user->fresh());

        return response()->json(['user' => $user->fresh()->toSpa()], 201);
    }

    public function login(Request $request, OpenAccess $openAccess): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, remember: true)) {
            throw ValidationException::withMessages([
                'email' => 'Email or password is incorrect.',
            ]);
        }

        // A suspended customer is signed straight back out, with a clear reason.
        if (! $request->user()->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account has been suspended. Please contact the shop.',
            ]);
        }

        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();
        $openAccess->grantIfOpen($request->user());

        return response()->json(['user' => $request->user()->fresh()->toSpa()]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    /** Also lets in people who were already signed in (and waiting) when free access was switched on. */
    public function me(Request $request, OpenAccess $openAccess): JsonResponse
    {
        $openAccess->grantIfOpen($request->user());

        return response()->json(['user' => $request->user()->fresh()->toSpa()]);
    }
}
