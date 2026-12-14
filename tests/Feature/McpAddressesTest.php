<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Server;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sunlit\Foundation\Mcp\McpSettings;
use Tests\TestCase;

/** The two MCP addresses, their switches, and the pages that manage them. */
class McpAddressesTest extends TestCase
{
    use RefreshDatabase;

    private function call_(string $path, string $token, string $method = 'tools/list', array $params = [])
    {
        return $this->postJson($path, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Authorization' => 'Bearer '.$token]);
    }

    private function names(string $path, string $token): array
    {
        return array_column($this->call_($path, $token)->assertOk()->json('result.tools'), 'name');
    }

    private function token(User $user, string $scope = 'read'): string
    {
        return ApiToken::issue($user, 'test', $scope)[1];
    }

    public function test_the_system_address_is_for_admin_tokens_only(): void
    {
        $admin = $this->admin();

        $this->call_('/mcp/system', $this->token($admin))->assertForbidden();
        $this->call_('/mcp/system', $this->token($this->user()))->assertForbidden();

        $names = $this->names('/mcp/system', $this->token($admin, 'admin'));
        foreach (['list_users', 'create_server', 'get_system_status', 'invite_person'] as $tool) {
            $this->assertContains($tool, $names);
        }
        // LabMan's own account tools replace the package's two.
        $this->assertNotContains('list_people', $names);
        $this->assertNotContains('approve_person', $names);
        $this->assertSame($names, array_values(array_unique($names)));
    }

    public function test_the_personal_address_only_reads_what_the_person_can_see(): void
    {
        $user = $this->user();
        Server::create(['name' => 'nas', 'address' => '192.0.2.10', 'ssh_user' => 'deploy', 'run_user' => 'runner']);
        $token = $this->token($user);

        $this->assertContains('list_servers', $this->names('/mcp', $token));
        $this->assertNotContains('list_users', $this->names('/mcp', $token));

        $result = $this->call_('/mcp', $token, 'tools/call', ['name' => 'list_servers', 'arguments' => (object) []])->json('result.structuredContent.servers.0');
        $this->assertSame('nas', $result['name']);
        $this->assertArrayNotHasKey('run_user', $result);

        Settings::set(['visibility.servers' => 'admins']);

        $this->assertNotContains('list_servers', $this->names('/mcp', $token));
        $this->assertNotNull($this->call_('/mcp', $token, 'tools/call', ['name' => 'list_servers', 'arguments' => (object) []])->json('error'));
    }

    public function test_each_address_has_its_own_switch(): void
    {
        $token = $this->token($this->admin(), 'admin');

        McpSettings::set(McpSettings::SYSTEM, false);
        $this->call_('/mcp/system', $token)->assertNotFound();
        $this->call_('/mcp', $token)->assertOk();

        McpSettings::set(McpSettings::SYSTEM, true);
        McpSettings::set(McpSettings::PERSONAL, false);
        $this->call_('/mcp/system', $token)->assertOk();
        $this->call_('/mcp', $token)->assertNotFound();
    }

    public function test_an_admin_sets_the_three_switches(): void
    {
        $this->actingAs($this->admin());
        $this->get('/settings/mcp')->assertOk()->assertSee(url('/mcp/system'))->assertSee('Sign-in (OAuth)');

        $this->put('/settings/mcp', ['system' => '1'])->assertRedirect(route('settings.mcp'));

        $this->assertFalse(McpSettings::on(McpSettings::PERSONAL));
        $this->assertTrue(McpSettings::on(McpSettings::SYSTEM));
        $this->assertFalse(McpSettings::on(McpSettings::OAUTH));
        $this->postJson('/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['https://claude.ai/cb']])->assertNotFound();

        $this->actingAs($this->user())->put('/settings/mcp', [])->assertForbidden();
    }

    public function test_anyone_makes_and_revokes_their_own_read_only_token(): void
    {
        $this->admin();
        $user = $this->user();
        $this->actingAs($user)->get('/ai')->assertOk()->assertSee(url('/mcp'))->assertDontSee(url('/mcp/system'));

        // Asking for more changes nothing: this page only makes personal tokens.
        $page = $this->post('/ai/tokens', ['name' => 'Phone', 'scope' => 'admin'])->assertOk();
        preg_match('/lm_[A-Za-z0-9]{40}/', $page->getContent(), $m);
        $row = ApiToken::findByPlain($m[0]);
        $this->assertSame('read', $row->scope);

        $other = ApiToken::issue($this->admin(), 'theirs', 'admin')[0];
        $this->actingAs($user)->delete('/ai/tokens/'.$other->id)->assertNotFound();
        $this->actingAs($user)->delete('/ai/tokens/'.$row->id)->assertRedirect(route('ai.index'));
        $this->assertNull($row->fresh());

        McpSettings::set(McpSettings::PERSONAL, false);
        $this->actingAs($user)->post('/ai/tokens', ['name' => 'x'])->assertNotFound();
    }

    public function test_the_consent_redirect_is_allowed_by_the_content_security_policy(): void
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertSuccessful()->json('client_id');
        $url = '/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'scope' => 'mcp:use', 'state' => 's', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256',
        ]);

        $page = $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Authorize Claude?');

        $this->assertStringContainsString("form-action 'self' https://claude.ai", $page->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('claude.ai', $this->get('/admin')->headers->get('Content-Security-Policy'));
    }
}
