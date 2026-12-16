<?php

namespace Tests\Feature;

use App\Mcp\LabManServer;
use App\Models\ApiToken;
use App\Models\Link;
use App\Models\ProxyLog;
use App\Models\Server;
use App\Models\Service;
use App\Models\Zone;
use App\Npm\NpmAuto;
use App\Support\Zones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Everything an admin can do in the web UI has an MCP tool (apart from the deliberate exceptions listed below). */
class McpCoverageTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken;

    private string $readToken;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = $this->admin(['email' => 'root@example.com']);
        [, $this->adminToken] = ApiToken::issue($admin, 'test admin', 'admin');
        [, $this->readToken] = ApiToken::issue($admin, 'test read', 'read');
    }

    private function tool(string $tool, array $args = [], ?string $token = null): array
    {
        $result = $this->postJson($token !== null && $token === $this->readToken ? '/mcp' : '/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]], ['Authorization' => 'Bearer '.($token ?? $this->adminToken)])->json();

        // The package answers a tool the caller may not use (read tokens and admin tools) as a protocol error.
        if (isset($result['error'])) {
            return [true, $result['error']['message']];
        }

        $result = $result['result'];

        return [$result['isError'], $result['structuredContent'] ?? $result['content'][0]['text']];
    }

    private function ok(string $tool, array $args = []): array
    {
        [$error, $out] = $this->tool($tool, $args);
        $this->assertFalse($error, is_string($out) ? $out : json_encode($out));

        return $out;
    }

    /**
     * What each area of the web UI is reachable as over MCP. A page with no entry here needs a tool or a reason
     * (see DELIBERATELY_NOT_OVER_MCP).
     */
    private const COVERAGE = [
        'servers' => ['list_servers', 'create_server', 'update_server', 'delete_server'],
        'services' => ['list_services', 'create_service', 'update_service', 'delete_service', 'diagnose_service'],
        'links' => ['list_links', 'create_link', 'update_link', 'delete_link'],
        'nodes' => ['node_list', 'node_save', 'node_push', 'node_remove'],
        'settings and access' => ['get_settings', 'update_settings'],
        'users' => ['list_users', 'create_user', 'update_user', 'approve_user'],
        'status and health' => ['get_status', 'run_health_check'],
        'import and export' => ['export_yaml', 'import_yaml'],
        'zones' => ['list_zones', 'create_zone', 'update_zone', 'delete_zone', 'assign_server_zone', 'set_service_zone', 'zone_for_address', 'zone_changes'],
        'mirrors' => ['list_mirrors', 'mirror_preview', 'forget_mirror'],
        'npm connection' => ['npm_get_connection', 'npm_set_connection', 'npm_test_connection', 'npm_remove_connection'],
        'npm sync' => ['npm_import_preview', 'npm_import_apply', 'npm_push_preview', 'npm_push_apply', 'npm_preview_all', 'npm_apply_all', 'npm_get_auto_update', 'npm_set_auto_update'],
        'npm certificates' => ['npm_list_certificates', 'npm_match_certificate'],
        'dns' => ['dns_plan', 'dns_set_owner', 'zone_ladder'],
        'adguard' => ['adguard_get_connection', 'adguard_set_connection', 'adguard_test_connection', 'adguard_remove_connection', 'adguard_preview', 'adguard_apply'],
        'scripts' => ['scripts_get_repository', 'scripts_set_repository', 'scripts_remove_repository', 'scripts_pull', 'scripts_list', 'scripts_run', 'scripts_run_status', 'scripts_stop_run', 'scripts_history', 'ssh_key_get', 'ssh_key_generate', 'ssh_check'],
        'coolify' => ['coolify_set_connection', 'coolify_remove_connection', 'coolify_status', 'coolify_resources', 'coolify_link', 'coolify_create_service'],
        'deployments' => ['deploy_app_check', 'deploy_apps_list', 'deploy_history', 'deploy_app_track', 'deploy_app_untrack', 'deploy_app_update', 'deploy_app_deploy', 'deploy_apps_with_updates', 'deploy_apps_deploy'],
        'API tokens and connected apps' => ['api_tokens_list', 'api_token_create', 'api_token_revoke', 'connected_apps_list', 'connected_app_revoke'],
        'notices and icons' => ['notices_list', 'notice_dismiss', 'search_icons'],
        'vault' => ['credential_list', 'credential_save', 'credential_delete'],
        'machine users' => ['machine_users_list', 'machine_user_create', 'machine_user_update', 'machine_user_delete', 'machine_users_preview', 'machine_users_apply', 'machine_users_scan', 'machine_user_adopt', 'machine_user_forget', 'machine_users_remove_access'],
    ];

    /** Left out on purpose: each needs a browser or has no web action either. */
    private const DELIBERATELY_NOT_OVER_MCP = ['first-run setup and signing in (there is no token yet)', 'the zone setup wizard (a guided screen; zones have their own tools)', 'deleting users (the UI only disables them)'];

    public function test_every_covered_area_has_its_tools_and_they_are_admin_scoped_unless_read_only_data(): void
    {
        $registry = collect(LabManServer::registry())->keyBy('name');

        foreach (self::COVERAGE as $area => $tools) {
            foreach ($tools as $name) {
                $this->assertTrue($registry->has($name), "{$area}: missing tool {$name}");
            }
        }

        $readScope = $registry->filter(fn ($t) => $t->scope === 'read')->keys()->sort()->values()->all();
        $this->assertSame(['get_settings', 'get_status', 'list_links', 'list_servers', 'list_services'], $readScope, 'read tokens see only the catalogue, never connections or writes');

        $this->assertNotEmpty(self::DELIBERATELY_NOT_OVER_MCP);
    }

    public function test_every_registered_tool_belongs_to_a_covered_area(): void
    {
        $covered = array_merge(...array_values(self::COVERAGE));
        $extra = array_diff(collect(LabManServer::registry())->pluck('name')->all(), $covered);

        $this->assertSame([], array_values($extra), 'a new tool should be listed in COVERAGE so the matrix stays honest');
    }

    public function test_links_over_mcp(): void
    {
        $created = $this->ok('create_link', ['name' => 'Controller', 'url' => 'https://controller.example.com', 'group' => 'Network', 'on_dashboard' => false]);
        $this->assertFalse($created['link']['on_dashboard']);

        [$error] = $this->tool('create_link', ['name' => 'Bad', 'url' => 'javascript:alert(1)']);
        $this->assertTrue($error);
        [$error] = $this->tool('create_link', ['name' => 'Controller', 'url' => 'https://other.example.com']);
        $this->assertTrue($error, 'names are unique');

        $updated = $this->ok('update_link', ['name' => 'Controller', 'new_name' => 'Network controller', 'on_dashboard' => true]);
        $this->assertSame('Network controller', $updated['link']['name']);
        $this->assertSame('Network', $updated['link']['group'], 'omitted fields keep their value');
        $this->assertTrue($updated['link']['on_dashboard']);

        $this->assertCount(1, $this->ok('list_links')['links']);
        [$error, $out] = $this->tool('list_links', [], $this->readToken);
        $this->assertFalse($error, json_encode($out));

        $this->ok('delete_link', ['name' => 'Network controller']);
        $this->assertSame(0, Link::count());
        [$error] = $this->tool('delete_link', ['name' => 'Network controller']);
        $this->assertTrue($error);

        [$error] = $this->tool('create_link', ['name' => 'X', 'url' => 'https://x.example.com'], $this->readToken);
        $this->assertTrue($error, 'a read token cannot change links');
    }

    public function test_the_dashboard_switch_and_update_script_are_in_the_server_and_service_tools(): void
    {
        $server = $this->ok('create_server', ['name' => 'Nas', 'address' => '192.0.2.20', 'on_dashboard' => false]);
        $this->assertFalse($server['server']['on_dashboard']);
        $service = $this->ok('create_service', ['name' => 'Wiki', 'address' => '192.0.2.50', 'on_dashboard' => false, 'update_script' => 'app-update', 'update_params' => ['APP_PATH' => '/var/www/app']]);
        $this->assertFalse($service['service']['on_dashboard']);
        $this->assertSame(['app-update', ['APP_PATH' => '/var/www/app']], [$service['service']['update_script'], $service['service']['update_params']]);

        $again = $this->ok('update_service', ['name' => 'Wiki', 'on_dashboard' => true]);
        $this->assertTrue($again['service']['on_dashboard']);
        $this->assertSame('app-update', $again['service']['update_script'], 'omitted fields keep their value');
        $this->assertTrue(Service::where('name', 'Wiki')->first()->on_dashboard);
        $this->assertFalse(Server::where('name', 'Nas')->first()->on_dashboard);
    }

    public function test_npm_automatic_updates_can_be_read_and_switched(): void
    {
        NpmAuto::setEnabled(false);

        $this->assertFalse($this->ok('npm_get_auto_update')['enabled']);
        $on = $this->ok('npm_set_auto_update', ['enabled' => true]);
        $this->assertTrue($on['enabled']);
        $this->assertFalse($on['active'], 'the switch only acts once a proxy is connected');
        $this->assertFalse($on['connected']);

        \App\Npm\Connection::save('http://npm.test:81', 'npm@example.com', 'npm-secret', true);
        $this->assertTrue($this->ok('npm_get_auto_update')['active']);
        $this->assertFalse($this->ok('npm_set_auto_update', ['enabled' => false])['enabled']);
        $this->assertFalse(NpmAuto::enabled());
    }

    public function test_the_zone_change_log_can_be_read(): void
    {
        $zone = Zones::default();
        ProxyLog::record($zone, 'preview', [['title' => 'Wiki', 'outcome' => 'applied', 'message' => 'Proxy host created in NPM.']], 'MCP (test admin)');
        $other = Zone::create(['name' => 'Other', 'level' => 10]);

        $out = $this->ok('zone_changes', ['zone' => $zone->name]);
        $this->assertSame(1, count($out['changes']));
        $this->assertSame('MCP (test admin)', $out['changes'][0]['who']);
        $this->assertSame([], $this->ok('zone_changes', ['zone' => $other->name])['changes']);
    }

    public function test_script_tools_explain_themselves_when_nothing_is_set_up(): void
    {
        $this->assertNull($this->ok('scripts_get_repository')['repository']);
        $this->assertSame([], $this->ok('scripts_list')['scripts']);

        [$error, $out] = $this->tool('scripts_pull');
        $this->assertTrue($error);
        $this->assertNotSame('', trim((string) $out), 'the refusal explains itself');
        [$error] = $this->tool('scripts_run', ['script' => 'hello', 'confirm' => false]);
        $this->assertTrue($error, 'a run needs the confirmation');

        $byName = collect(LabManServer::registry())->keyBy('name');
        $this->assertTrue($byName['scripts_list']->readOnly);
        $this->assertTrue($byName['scripts_history']->readOnly);
        $this->assertFalse($byName['scripts_run']->readOnly);
        $this->assertTrue($byName['scripts_run']->destructive);
        $this->assertTrue($byName['machine_users_apply']->destructive);
    }
}
