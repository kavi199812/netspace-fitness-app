<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OpenAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, OpenAccess $openAccess): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
            'pin' => ['nullable', 'digits:4'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->forceFill([
            'last_login_at' => now(),
            'pin_hash' => isset($data['pin']) ? Hash::make($data['pin']) : null,
        ])->save();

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

    /** Fast 4-digit PIN login (uses remembered email silently if present, or unique PIN match). */
    public function loginWithPin(Request $request, OpenAccess $openAccess): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email'],
            'pin' => ['required', 'digits:4'],
        ]);

        $email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null;
        $throttleKey = 'pin-login:'.($email ? $email.'|' : '').$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = (int) ceil($seconds / 60);

            return response()->json([
                'message' => "Too many wrong PIN attempts. Try again in {$minutes} minute".($minutes === 1 ? '' : 's').' or sign in with your password.',
            ], 429);
        }

        $user = null;

        if ($email) {
            $candidate = User::query()->where('email', $email)->first();
            if ($candidate && $candidate->pin_hash && Hash::check($data['pin'], $candidate->pin_hash)) {
                $user = $candidate;
            }
        } else {
            $matches = User::query()
                ->whereNotNull('pin_hash')
                ->get()
                ->filter(fn (User $u) => Hash::check($data['pin'], $u->pin_hash))
                ->values();

            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'pin' => 'Please sign in with Email & Password once on this device to link your PIN.',
                ]);
            }

            $user = $matches->first();
        }

        if (! $user) {
            RateLimiter::hit($throttleKey, 900); // 15-minute decay

            throw ValidationException::withMessages([
                'pin' => 'Incorrect 4-digit PIN.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'pin' => 'This account has been suspended. Please contact the shop.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $openAccess->grantIfOpen($user);

        return response()->json(['user' => $user->fresh()->toSpa()]);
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
