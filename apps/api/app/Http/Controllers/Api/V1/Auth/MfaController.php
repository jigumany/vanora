<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Identity\Actions\RevokeUserSessions;
use App\Domains\Identity\RequiresMfa;
use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final class MfaController extends Controller
{
    public function status(Request $request, RequiresMfa $requires): JsonResponse
    {
        $this->requireBrowserSession($request);
        $user = $request->user();
        $verified = $request->session()->get('mfa.user_id') === $user->getKey()
            && $request->session()->get('mfa.version') === (int) $user->two_factor_version
            && (int) $request->session()->get('mfa.verified_at', 0) >= now()->subHours((int) config('mfa.session_max_hours'))->timestamp;

        return response()->json([
            'required' => $requires->check($user),
            'platform_admin' => $user->platformRoles()->exists(),
            'enrolled' => $user->two_factor_confirmed_at !== null,
            'verified_for_session' => $verified,
            'email_verified' => $user->hasVerifiedEmail(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function setup(Request $request, Google2FA $totp): JsonResponse
    {
        $this->requireBrowserSession($request);
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 409, 'MFA is already enabled.');

        $secret = $totp->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => null])->save();
        app(RecordAuditEvent::class)->handle(null, $user->getKey(), 'account.mfa.enrollment_started', User::class, $user->public_id, null, ['started' => true], $request->attributes->get('request_id'));
        $uri = $totp->getQRCodeUrl((string) config('app.name'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($uri);

        return response()->json([
            'secret' => $secret,
            'qr_code' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'message' => 'Add this account to an authenticator app, then verify a current code to finish setup.',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function confirm(Request $request, Google2FA $totp): JsonResponse
    {
        $this->requireBrowserSession($request);
        $data = $request->validate(['current_password' => ['required', 'string'], 'code' => ['required', 'digits:6']]);
        $userId = $request->user()->getKey();
        $codes = DB::transaction(function () use ($request, $totp, $data, $userId): array {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $this->assertPassword($user, $data['current_password']);
            if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
                throw ValidationException::withMessages(['code' => 'Start a new MFA enrollment before confirming.']);
            }
            $timestamp = $totp->verifyKeyNewer($user->two_factor_secret, $data['code'], (int) ($user->two_factor_last_timestamp ?? 0), (int) config('mfa.totp_window', 1));
            if ($timestamp === false) {
                throw ValidationException::withMessages(['code' => 'The authenticator code is invalid or has already been used.']);
            }

            $codes = $this->newRecoveryCodes();
            $user->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_timestamp' => $timestamp,
                'two_factor_recovery_codes' => $codes,
                'two_factor_version' => (int) $user->two_factor_version + 1,
            ])->save();

            app(RecordAuditEvent::class)->handle(null, $user->getKey(), 'account.mfa.enabled', User::class, $user->public_id, null, ['enabled' => true], $request->attributes->get('request_id'));

            return $codes;
        });

        $this->markSessionVerified($request);

        return response()->json(['recovery_codes' => $codes, 'message' => 'MFA is enabled. Store these recovery codes somewhere safe; they are shown only once.'])->header('Cache-Control', 'no-store, private');
    }

    public function challenge(Request $request, Google2FA $totp): JsonResponse
    {
        $this->requireBrowserSession($request);
        $data = $request->validate(['code' => ['required', 'string', 'min:6', 'max:40']]);
        $code = preg_replace('/\s+/', '', strtoupper($data['code'])) ?? '';
        $userId = $request->user()->getKey();
        DB::transaction(function () use ($totp, $code, $userId): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            if ($user->two_factor_confirmed_at === null || $user->two_factor_secret === null) {
                throw ValidationException::withMessages(['code' => 'Complete MFA enrollment before continuing.']);
            }

            $recoveryCodes = $user->two_factor_recovery_codes ?? [];
            $matchedRecovery = null;
            foreach ($recoveryCodes as $index => $recoveryCode) {
                if (is_string($recoveryCode) && hash_equals($recoveryCode, $code)) {
                    $matchedRecovery = $index;
                    break;
                }
            }

            $timestamp = false;
            if ($matchedRecovery === null && preg_match('/^\d{6}$/', $code) === 1) {
                $timestamp = $totp->verifyKeyNewer($user->two_factor_secret, $code, (int) ($user->two_factor_last_timestamp ?? 0), (int) config('mfa.totp_window', 1));
            }
            if ($matchedRecovery === null && $timestamp === false) {
                $alreadyUsed = preg_match('/^\d{6}$/', $code) === 1
                    && $totp->verifyKey($user->two_factor_secret, $code, (int) config('mfa.totp_window', 1)) !== false;
                $message = $alreadyUsed
                    ? 'This authenticator code has already been used. Wait for the next code and try again.'
                    : 'This code is invalid. Check your authenticator account and device date and time.';
                throw ValidationException::withMessages(['code' => $message]);
            }

            if ($matchedRecovery !== null) {
                unset($recoveryCodes[$matchedRecovery]);
                $user->two_factor_recovery_codes = array_values($recoveryCodes);
            } else {
                $user->two_factor_last_timestamp = $timestamp;
            }
            $user->save();
        }, 3);

        $this->markSessionVerified($request);

        return response()->json(['message' => 'MFA verified.'])->header('Cache-Control', 'no-store, private');
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $this->requireBrowserSession($request);
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $user = $request->user();
        $this->assertPassword($user, $data['current_password']);
        abort_unless($this->sessionIsVerified($request, $user), 403, 'Verify MFA in this session first.');
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => $codes,
            'two_factor_version' => (int) $user->two_factor_version + 1,
        ])->save();
        $this->markSessionVerified($request);
        app(RecordAuditEvent::class)->handle(null, $user->getKey(), 'account.mfa.recovery_codes_regenerated', User::class, $user->public_id, null, ['count' => count($codes)], $request->attributes->get('request_id'));

        return response()->json(['recovery_codes' => $codes])->header('Cache-Control', 'no-store, private');
    }

    public function disable(Request $request, RequiresMfa $requires, RevokeUserSessions $revokeSessions): JsonResponse
    {
        $this->requireBrowserSession($request);
        $data = $request->validate(['current_password' => ['required', 'string'], 'code' => ['required', 'string', 'min:6', 'max:32']]);
        $user = $request->user();
        $this->assertPassword($user, $data['current_password']);
        abort_unless($this->sessionIsVerified($request, $user), 403, 'Verify MFA in this session first.');
        abort_if($requires->check($user), 403, 'MFA cannot be disabled while this account has privileged access. Remove privileged roles first.');

        $verified = app(Google2FA::class)->verifyKeyNewer($user->two_factor_secret, $data['code'], (int) ($user->two_factor_last_timestamp ?? 0), (int) config('mfa.totp_window', 1));
        abort_if($verified === false, 422, 'A fresh authenticator code is required.');
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_timestamp' => null,
            'two_factor_version' => (int) $user->two_factor_version + 1,
        ])->save();
        app(RecordAuditEvent::class)->handle(null, $user->getKey(), 'account.mfa.disabled', User::class, $user->public_id, ['enabled' => true], ['enabled' => false], $request->attributes->get('request_id'));
        $revokeSessions->handle($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'MFA disabled. Sign in again.']);
    }

    private function markSessionVerified(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'mfa.user_id' => $request->user()->getKey(),
            'mfa.version' => (int) $request->user()->fresh()->two_factor_version,
            'mfa.verified_at' => now()->timestamp,
        ]);
    }

    private function requireBrowserSession(Request $request): void
    {
        abort_unless($request->hasSession(), 403, 'Multi-factor authentication requires a first-party browser session.');
    }

    private function sessionIsVerified(Request $request, User $user): bool
    {
        return $request->session()->get('mfa.user_id') === $user->getKey()
            && $request->session()->get('mfa.version') === (int) $user->two_factor_version
            && (int) $request->session()->get('mfa.verified_at', 0) >= now()->subHours((int) config('mfa.session_max_hours'))->timestamp;
    }

    private function assertPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
        }
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        return array_map(fn (int $_): string => strtoupper(bin2hex(random_bytes(16))), range(1, (int) config('mfa.recovery_code_count')));
    }
}
