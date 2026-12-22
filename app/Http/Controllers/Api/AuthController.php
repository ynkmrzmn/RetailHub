<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AuditLogger $audit): JsonResponse
    {
        $email = Str::lower((string) $request->input('email'));
        $user = User::with('branch')->where('email', $email)->first();

        // Always run a hash check, even for unknown emails, so response timing
        // does not reveal which email addresses have accounts.
        $passwordOk = Hash::check(
            $request->input('password'),
            $user?->password ?? Hash::make(Str::random(32))
        );

        if (! $user || ! $passwordOk) {
            $audit->log('auth.failed', $user, [], ['email' => $email]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->is_active) {
            $audit->log('auth.blocked', $user, [], [], $user);

            throw ValidationException::withMessages([
                'email' => 'This account has been deactivated. Please contact your manager.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 480));
        $token = $user->createToken('retailhub-spa', ['*'], $expiresAt);

        $audit->log('auth.login', $user, [], [], $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('branch'));
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        $audit->log('auth.logout', $request->user());

        return response()->json(['message' => 'Signed out.']);
    }
}
