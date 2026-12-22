<?php

namespace Tests;

use App\Domains\Identity\RequiresMfa;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private bool $autoVerifiedMfaSession = true;

    protected function setUp(): void
    {
        // PHPUnit forces process values; Laravel also reads the server adapter,
        // which may still contain the original Compose environment.
        foreach (getenv() as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        parent::setUp();

        // The API's browser session is enabled by Sanctum only for configured
        // first-party origins. Feature requests model the local web client.
        $this->withHeader('Origin', 'http://localhost:3000');
    }

    /**
     * Most feature workflows act as an already-enrolled privileged member.
     * MFA lifecycle tests explicitly disable this fixture shortcut and exercise
     * enrollment and challenge requests end to end.
     */
    public function actingAs($user, $guard = null): static
    {
        // Sanctum caches its resolved user independently from the web guard;
        // clear it when a workflow switches actors within one test.
        $this->app['auth']->forgetGuards();
        parent::actingAs($user, $guard);

        if ($this->autoVerifiedMfaSession && $user instanceof User && app(RequiresMfa::class)->check($user)) {
            if ($user->two_factor_confirmed_at === null) {
                $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            }

            $this->withSession([
                'mfa.user_id' => $user->getKey(),
                'mfa.version' => (int) $user->two_factor_version,
                'mfa.verified_at' => now()->timestamp,
            ]);
        }

        return $this;
    }

    public function disableTestMfaSessionSynthesis(): void
    {
        $this->autoVerifiedMfaSession = false;
    }

    /**
     * A test can promote its current actor by creating an organisation or
     * assigning a platform role. Model that actor completing the privileged
     * browser challenge before its next protected request.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $user = $this->app['auth']->guard('web')->user();
        if ($this->autoVerifiedMfaSession && $user instanceof User && app(RequiresMfa::class)->check($user)) {
            if ($user->two_factor_confirmed_at === null) {
                $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            }

            $this->withSession([
                'mfa.user_id' => $user->getKey(),
                'mfa.version' => (int) $user->two_factor_version,
                'mfa.verified_at' => now()->timestamp,
            ]);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
