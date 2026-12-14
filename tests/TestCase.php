<?php

namespace Tests;

use App\Models\User;
use App\Support\Settings;
use App\Support\Setup;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Code under test raises a time limit for long jobs (set_time_limit); it must not outlive the test and kill a slow suite.
        @set_time_limit(0);

        // OAuth signing keys for the MCP endpoint (one pair per test process, kept out of the repo).
        static $keys = null;
        $keys ??= (function () {
            // phpseclib (a Passport dependency) also works where openssl has no config file, e.g. Windows.
            $key = \phpseclib4\Crypt\RSA::createKey(2048);

            return [(string) $key, (string) $key->getPublicKey()];
        })();
        config(['passport.private_key' => $keys[0], 'passport.public_key' => $keys[1]]);

        // Per-process caches must not leak between tests.
        Setup::reset();
        Settings::flush();
    }

    // One app instance serves every request of a test, but a real request starts fresh: do not let the
    // MCP guard's remembered caller (or the default guard it selects) carry over from one call to the next.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->app->resolved('auth')) {
            // (Only the MCP endpoint forgets the guards: other tests sign in with actingAs.)
            if (! $this->keepGuards && in_array(rtrim((string) parse_url((string) $uri, PHP_URL_PATH), '/'), ['/mcp', '/mcp/system'], true)) {
                $signedIn = $this->app['auth']->guard('web')->user();
                $this->app['auth']->forgetGuards();
                $signedIn && $this->app['auth']->guard('web')->setUser($signedIn);
            }
            $this->app['auth']->shouldUse('web');
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    // Set by tests that sign in to the MCP endpoint with Passport::actingAs, which the reset in call() would undo.
    protected bool $keepGuards = false;

    protected function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create($attributes);
    }

    protected function user(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }
}
