<?php

namespace Tests\Feature;

use App\Mcp\McpContext;
use App\Models\ApiToken;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Claude custom connectors: OAuth sign-in to both MCP addresses, next to LabMan's own API tokens. */
class McpOAuthTest extends TestCase
{
    use RefreshDatabase;

    private function rpc(string $method, array $params = [], string $path = '/mcp')
    {
        $this->keepGuards = true;

        return $this->postJson($path, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    public function test_discovery_documents_point_at_the_app_url(): void
    {
        $resource = $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk();
        $this->assertSame('https://labman.example.com/mcp', $resource->json('resource'));

        $server = $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $this->assertSame('https://labman.example.com', $server->json('issuer'));
        $this->assertContains('S256', $server->json('code_challenge_methods_supported'));
    }

    public function test_an_unauthenticated_call_is_refused_and_points_at_the_discovery_document(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    }

    public function test_a_connector_approved_by_an_admin_can_read_and_change_things(): void
    {
        Passport::actingAs($this->admin(), ['mcp:use']);

        $this->rpc('ping', [], '/mcp/system')->assertOk();

        $names = array_column($this->rpc('tools/list', [], '/mcp/system')->assertOk()->json('result.tools'), 'name');
        $this->assertContains('create_service', $names);

        $this->rpc('tools/call', ['name' => 'create_service', 'arguments' => ['name' => 'Wiki', 'address' => '192.0.2.10', 'port' => 8080]], '/mcp/system')
            ->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame(1, Service::where('name', 'Wiki')->count());
    }

    public function test_a_connector_approved_by_a_non_admin_is_read_only(): void
    {
        Passport::actingAs($this->user(), ['mcp:use']);

        $names = array_column($this->rpc('tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertContains('list_services', $names);
        $this->assertNotContains('create_service', $names);
        $this->rpc('ping', [], '/mcp/system')->assertForbidden();
    }

    public function test_a_connector_without_the_mcp_scope_is_refused(): void
    {
        Passport::actingAs($this->admin(), ['something-else']);

        $this->rpc('ping')->assertForbidden();
    }

    public function test_the_caller_is_named_in_logs_by_token_or_connected_app(): void
    {
        $admin = $this->admin(['name' => 'Pat']);
        [$token] = ApiToken::issue($admin, 'laptop', 'admin');

        $this->assertSame('MCP (laptop)', McpContext::for($admin->withAccessToken($token))->label());
        $this->assertSame('MCP (connected app: Pat)', McpContext::for(User::find($admin->id))->label());
    }
}
