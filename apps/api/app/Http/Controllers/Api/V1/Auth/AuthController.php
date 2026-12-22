<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(fn (): User => User::query()->create([
            ...$request->safe()->only(['first_name', 'last_name', 'email']),
            'name' => trim($request->string('first_name').' '.$request->string('last_name')),
            'password' => $request->validated('password'),
        ]));

        event(new Registered($user));

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = ['email' => mb_strtolower(trim($request->string('email'))), 'password' => $request->string('password')];
        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || UserStatus::tryFrom((string) $user->getRawOriginal('status')) !== UserStatus::Active || ! Auth::guard('web')->attempt($credentials, (bool) $request->boolean('remember'))) {
            return response()->json(['message' => 'The provided credentials are invalid.'], 422);
        }

        $request->session()->forget(['mfa.user_id', 'mfa.version']);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return (new UserResource($user->refresh()))->response();
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    }

    public function me(Request $request): UserResource
    {
        abort_unless(UserStatus::tryFrom((string) $request->user()?->getRawOriginal('status')) === UserStatus::Active, 403);

        return new UserResource($request->user());
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        Password::sendResetLink(['email' => mb_strtolower(trim($input['email']))]);

        return response()->json(['message' => 'If an account matches that address, password reset instructions have been sent.']);
    }

    public function resetPassword(Request $request, RevokeUserSessions $revokeSessions): JsonResponse
    {
        $input = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'confirmed', 'min:12'],
        ]);
        $input['email'] = mb_strtolower(trim($input['email']));
        $status = Password::reset($input, function (User $user, string $password) use ($revokeSessions): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            $revokeSessions->handle($user);
        });

        return response()->json(['message' => $status === Password::PASSWORD_RESET ? 'Password reset.' : 'The password reset link is invalid or expired.'], $status === Password::PASSWORD_RESET ? 200 : 422);
    }

    public function changePassword(Request $request, RevokeUserSessions $revokeSessions): JsonResponse
    {
        $input = $request->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'confirmed', 'min:12']]);
        $request->user()->forceFill(['password' => Hash::make($input['password']), 'remember_token' => Str::random(60)])->save();
        Auth::guard('web')->logoutOtherDevices($input['password']);
        $revokeSessions->handle($request->user());
        $request->session()->regenerate();

        return response()->json(['message' => 'Password updated.']);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(status: 204);
        }
        $request->user()->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification instructions sent.'], 202);
    }

    public function verifyEmail(Request $request, int $id, string $hash): Response
    {
        $user = User::query()->findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        if (! $user->hasVerifiedEmail()) {
            abort_unless($user->markEmailAsVerified(), 500);
            event(new Verified($user));
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Email verified.']);
        }

        return redirect()->away(rtrim((string) config('app.frontend_url'), '/').'/app?email_verified=1');
    }
}
