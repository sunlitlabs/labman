<?php

namespace Tests\Feature;

use App\Coolify\Connection as Coolify;
use App\Dns\AdguardConnection;
use App\Models\ApiToken;
use App\Models\Credential;
use App\Models\Setting;
use App\Npm\Connection as Npm;
use App\Support\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** The vault: named credentials that connections point at. */
class VaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin());
    }

    public function test_a_credential_is_saved_encrypted_and_never_shown(): void
    {
        $this->postJson(route('vault.store'), ['name' => 'GitHub', 'secret' => 'github-secret'])->assertCreated()->assertJsonMissing(['secret' => 'github-secret']);
        $this->postJson(route('vault.store'), ['name' => 'GitHub', 'secret' => 'other'])->assertStatus(422);

        $credential = Credential::sole();
        $this->assertStringNotContainsString('github-secret', (string) $credential->getRawOriginal('secret'));
        foreach ([route('vault.index'), route('vault.edit', $credential), route('coolify.connection'), route('scripts.index'), route('dns.adguard'), route('settings.export')] as $page) {
            $this->assertStringNotContainsString('github-secret', $this->get($page)->assertOk()->getContent(), $page);
        }

        $this->put(route('vault.update', $credential), ['name' => 'GitHub read', 'secret' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['GitHub read', 'github-secret'], [$credential->refresh()->name, $credential->secret]);
    }

    public function test_one_credential_serves_connections_and_cannot_be_deleted_while_used(): void
    {
        $login = Credential::create(['name' => 'Lab admin', 'username' => 'lab', 'secret' => 'first']);
        Npm::saveWith('http://npm.test:81', $login, true);
        AdguardConnection::saveWith('http://adguard.test:3000', $login, true);

        $login->update(['secret' => 'second']);
        $this->assertSame(['second', 'second'], [Npm::get()['password'], AdguardConnection::get()['password']]);
        $this->assertSame(['Nginx Proxy Manager', 'AdGuard Home'], Vault::uses()[$login->id]);
        $this->delete(route('vault.destroy', $login))->assertSessionHasErrors('vault');

        // Typing different values for one connection leaves the shared credential alone.
        AdguardConnection::save('http://adguard.test:3000', 'other', 'third', true);
        $this->assertSame('second', Npm::get()['password']);
        $this->assertSame(2, Credential::count());

        Npm::forget();
        $this->delete(route('vault.destroy', $login))->assertSessionHasNoErrors();
    }

    public function test_the_connection_form_takes_a_vault_credential(): void
    {
        $token = Credential::create(['name' => 'Coolify', 'secret' => 'coolify-secret']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([])]);

        $this->post(route('coolify.connect'), ['url' => 'https://coolify.example.com', 'token_credential_id' => $token->id])->assertSessionHasNoErrors();

        $this->assertSame('coolify-secret', Coolify::token());
        $this->get(route('coolify.connection'))->assertSee('Coolify')->assertSee('data-new-credential', false);
    }

    public function test_over_mcp_a_new_address_needs_confirm_and_secrets_stay_in(): void
    {
        [, $bearer] = ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([])]);
        $call = function (string $tool, array $args = []) use ($bearer) {
            $this->app['auth']->forgetGuards();

            return $this->postJson('/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]], ['Authorization' => 'Bearer '.$bearer])->json('result');
        };

        $this->assertFalse($call('credential_save', ['name' => 'Coolify', 'secret' => 'coolify-secret'])['isError']);
        $this->assertFalse($call('coolify_set_connection', ['url' => 'https://coolify.example.com', 'token_credential' => 'Coolify'])['isError']);
        $this->assertTrue($call('coolify_set_connection', ['url' => 'https://elsewhere.example.org', 'token_credential' => 'Coolify'])['isError']);
        $this->assertSame('https://coolify.example.com', Coolify::url());

        $list = $call('credential_list');
        $this->assertStringNotContainsString('coolify-secret', json_encode($list));
        $this->assertTrue($call('credential_delete', ['name' => 'Coolify'])['isError']);
    }

    public function test_the_migration_moves_saved_logins_into_the_vault(): void
    {
        foreach (['npm.url' => 'http://npm.test:81', 'coolify.url' => 'https://coolify.example.com'] as $key => $value) {
            Setting::create(['key' => $key, 'value' => $value]);
        }
        foreach (['npm.email' => 'npm@example.com', 'npm.password' => 'npm-secret', 'coolify.token' => 'coolify-secret'] as $key => $value) {
            Setting::create(['key' => $key, 'value' => Crypt::encryptString($value)]);
        }
        $migration = require database_path('migrations/2026_12_14_000002_create_credentials_vault.php');
        $migration->down();
        $migration->up();

        $this->assertSame(['npm@example.com', 'npm-secret'], [Npm::get()['email'], Npm::get()['password']]);
        $this->assertSame('coolify-secret', Coolify::token());
        $this->assertSame(0, Setting::query()->whereIn('key', ['npm.email', 'npm.password', 'coolify.token'])->count());
    }
}
