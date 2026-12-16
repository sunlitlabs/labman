<?php

namespace Tests\Feature;

use App\Coolify\Connection;
use App\Coolify\CoolifyException;
use App\Coolify\Deployer;
use App\Coolify\Discovery;
use App\Models\ApiToken;
use App\Models\CoolifyLink;
use App\Models\Server;
use App\Models\Service;
use App\Models\TrackedApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Coolify: deploying tracked apps from their GitHub branch, and listing what Coolify runs. */
class DeploymentsTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = '1111111111111111111111111111111111111111';

    private const NEW = '2222222222222222222222222222222222222222';

    /** What the fake GitHub says is newest, and how the fake Coolify deployment stands. */
    private string $head = self::OLD;

    private string $status = 'in_progress';

    private int $deploys = 0;

    private ?int $githubFails = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin());
        Connection::save('https://coolify.example.com', 'coolify-secret', 'github-secret', true);

        Http::fake(function (Request $r) {
            $url = $r->url();
            if (str_contains($url, 'api.github.com')) {
                if ($this->githubFails) {
                    return Http::response('', $this->githubFails, ['Retry-After' => '120']);
                }
                if (str_contains($url, '/compare/')) {
                    return Http::response(['ahead_by' => 1, 'commits' => [['sha' => $this->head, 'commit' => ['message' => "A change\n\nbody"]]]]);
                }

                return Http::response(['sha' => $this->head, 'commit' => ['message' => 'A change']], 200, ['ETag' => '"abc"']);
            }
            if (str_contains($url, '/deploy?')) {
                $this->deploys++;

                return Http::response(['deployments' => [['deployment_uuid' => 'dep'.$this->deploys]]]);
            }
            if (str_contains($url, '/deployments/applications/')) {
                return Http::response(['count' => 1, 'deployments' => [['deployment_uuid' => 'dep0', 'status' => 'finished', 'commit' => self::OLD]]]);
            }
            if (str_contains($url, '/deployments/')) {
                return Http::response(['status' => $this->status, 'commit' => $this->head]);
            }
            if (str_ends_with($url, '/applications')) {
                return Http::response([[
                    'uuid' => 'app1', 'name' => 'Wiki', 'git_repository' => 'git@github.com:example-org/wiki.git', 'git_branch' => 'main', 'status' => 'running:healthy',
                    'fqdn' => 'https://wiki.example.com,http://x.192.0.2.10.sslip.io', 'ports_exposes' => '80', 'ports_mappings' => '8085:80',
                    'destination' => ['server' => ['name' => 'alpha', 'ip' => '192.0.2.10']],
                ]]);
            }
            if (str_ends_with($url, '/version')) {
                return Http::response('4.0.0');
            }

            return Http::response([]);
        });
    }

    private function track(): TrackedApp
    {
        return Deployer::track('app1', 'Wiki', 'git@github.com:example-org/wiki.git', 'main');
    }

    public function test_both_ways_of_writing_a_repository_are_understood(): void
    {
        foreach (['git@github.com:org/repo.git', 'org/repo', 'https://github.com/org/repo.git', 'ssh://git@github.com/org/repo'] as $in) {
            $this->assertSame('org/repo', Deployer::repository($in), $in);
        }
        $this->assertNull(Deployer::repository('https://gitlab.example.com/org/repo'));
    }

    public function test_tracking_records_what_coolify_deployed_and_deploys_nothing(): void
    {
        $this->head = self::NEW;
        $app = $this->track();

        $this->assertSame([self::OLD, self::NEW, 'manual', 1], [$app->deployed_commit, $app->latest_commit, $app->mode, $app->waiting]);
        Deployer::check($app);
        $this->assertSame(0, $this->deploys, 'manual apps never deploy by themselves');
    }

    public function test_auto_mode_behind_must_be_confirmed_and_each_commit_goes_out_once(): void
    {
        $this->head = self::NEW;
        $app = $this->track();

        try {
            Deployer::change($app, 'auto', null);
            $this->fail('must ask first');
        } catch (CoolifyException) {
        }
        Deployer::change($app, 'auto', null, true);

        Deployer::check($app);
        Deployer::check($app);
        Deployer::check($app);
        $this->assertSame(1, $this->deploys, 'nothing is queued while one runs');

        $this->head = '3333333333333333333333333333333333333333';
        $app->update(['etag' => null]);
        Deployer::check($app);
        $this->assertSame(1, $this->deploys);
    }

    public function test_a_failed_commit_is_not_retried_until_a_new_commit_or_by_hand(): void
    {
        $app = $this->track();
        Deployer::change($app, 'auto', null);
        $this->head = self::NEW;
        $app->update(['etag' => null]);
        Deployer::check($app);
        $this->assertSame(1, $this->deploys);

        $this->status = 'failed';
        Deployer::check($app);
        Deployer::check($app);
        $this->assertSame(1, $this->deploys, 'no retry loop');
        $this->assertSame('failed', $app->refresh()->state());

        $this->post(route('deployments.deploy', $app), ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->deploys, 'a person may retry');

        $this->status = 'finished';
        Deployer::check($app);
        $this->assertSame([self::NEW, 'up to date'], [$app->refresh()->deployed_commit, $app->state()]);
    }

    public function test_a_rate_limit_backs_off_and_says_why(): void
    {
        $app = $this->track();
        $this->githubFails = 429;
        Deployer::check($app);

        $app->refresh();
        $this->assertStringContainsString('rate limit', $app->error);
        $this->assertGreaterThan(100, now()->diffInSeconds($app->next_check_at));
    }

    public function test_tokens_are_never_shown_exported_or_returned_over_mcp(): void
    {
        $app = $this->track();
        [, $token] = ApiToken::issue($this->admin(['email' => 'mcp@example.com']), 't', 'admin');

        $pages = [route('coolify.connection'), route('deployments.index'), route('deployments.show', $app), route('deployments.create'), route('coolify.resources'), route('settings.export')];
        foreach ($pages as $page) {
            $body = $this->get($page)->getContent();
            $this->assertStringNotContainsString('coolify-secret', $body, $page);
            $this->assertStringNotContainsString('github-secret', $body, $page);
        }
        foreach (['coolify_status', 'deploy_apps_list', 'export_yaml'] as $tool) {
            $body = $this->postJson('/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) []]], ['Authorization' => 'Bearer '.$token])->assertOk()->getContent();
            $this->assertStringNotContainsString('coolify-secret', $body, $tool);
            $this->assertStringNotContainsString('github-secret', $body, $tool);
        }
        $this->assertDatabaseMissing('settings', ['value' => 'coolify-secret']);
    }

    public function test_resources_can_be_added_once_and_linked_without_touching_services(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);

        $item = Discovery::resources()[0];
        $this->assertSame([['wiki.example.com'], [8085], $server->id, 'unlinked'], [$item['domains'], $item['ports'], $item['server_id'], $item['state']]);

        $this->post(route('coolify.resource', 'app1'), ['action' => 'add', 'name' => 'Wiki', 'server_id' => $server->id, 'port' => 8085, 'scheme' => 'https', 'domain' => 'wiki.example.com'])->assertSessionHasNoErrors();
        $this->post(route('coolify.resource', 'app1'), ['action' => 'add', 'name' => 'Wiki 2', 'scheme' => 'http'])->assertSessionHasErrors('deploy');
        $this->assertSame(1, Service::count());
        $this->assertSame('linked', Discovery::resources()[0]['state']);

        CoolifyLink::query()->delete();
        $this->assertSame('Wiki', Discovery::resources()[0]['suggestion']?->name);
    }

    public function test_the_status_feed_follows_a_running_deployment_to_the_end(): void
    {
        $this->head = self::NEW;
        $app = $this->track();
        Deployer::deploy($app, 'tester');

        $this->get("/deployments/{$app->id}")->assertOk()->assertSee('data-deploy-panel', false)->assertSee('js/deploy.js', false);
        $this->getJson('/deployments/status')->assertOk()->assertJsonPath('apps.0.state', 'deploying')->assertJsonPath('apps.0.running.status', 'in_progress');

        // Coolify finishes; the next look (not the same two seconds) sees it without waiting for the watcher.
        $this->status = 'finished';
        $this->travel(5)->seconds();
        $this->getJson('/deployments/status')->assertOk()->assertJsonPath('apps.0.state', 'up to date')->assertJsonPath('apps.0.running', null);
        $this->assertSame(self::NEW, $app->fresh()->deployed_commit);
    }

    public function test_the_status_feed_is_for_administrators(): void
    {
        $this->actingAs($this->user())->getJson('/deployments/status')->assertForbidden();
    }

    public function test_tracking_offers_the_matching_service_and_links_what_was_chosen(): void
    {
        $wiki = Service::create(['name' => 'Wiki', 'address' => '192.0.2.10', 'domain' => 'wiki.example.com', 'scheme' => 'http', 'path' => '/']);

        $this->get('/deployments/track')->assertOk()->assertSee('<option value="'.$wiki->id.'" selected', false);
        $this->post('/deployments', ['apps' => ['app1'], 'name' => ['app1' => 'Wiki'], 'repository' => ['app1' => 'example-org/wiki'], 'branch' => ['app1' => 'main'], 'service' => ['app1' => $wiki->id]])
            ->assertRedirect(route('deployments.index'));

        $this->assertSame(['Wiki'], TrackedApp::sole()->services()->pluck('name')->all());
    }

    public function test_tracking_over_mcp_links_the_matching_service_and_listing_says_so(): void
    {
        Service::create(['name' => 'Wiki', 'address' => '192.0.2.10', 'domain' => 'wiki.example.com', 'scheme' => 'http', 'path' => '/']);
        [, $token] = ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');

        $tracked = $this->mcp($token, 'deploy_app_track', ['uuid' => 'app1']);

        $this->assertSame(['Wiki'], $tracked['structuredContent']['app']['services']);
        $this->assertSame('Wiki', $this->mcp($token, 'list_services')['structuredContent']['services'][0]['deployments'][0]['app']);
    }

    public function test_the_whole_setup_works_over_mcp_without_returning_tokens(): void
    {
        Connection::forget();
        [, $token] = ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');

        $set = $this->mcp($token, 'coolify_set_connection', ['url' => 'https://coolify.example.com', 'token' => 'coolify-secret', 'github_token' => 'github-secret']);
        $this->assertFalse($set['isError'], json_encode($set));
        $this->assertStringNotContainsString('secret', json_encode($set));
        $this->assertSame(['coolify-secret', 'github-secret'], [Connection::token(), Connection::githubToken()]);

        $this->assertFalse($this->mcp($token, 'coolify_set_connection', ['interval' => 30])['isError'], 'saved values are kept');
        $this->assertSame([30, 'coolify-secret'], [Connection::interval(), Connection::token()]);
        $this->assertTrue($this->mcp($token, 'coolify_set_connection', ['url' => 'https://other.example.com'])['isError'], 'a saved token never goes to a new address');

        $this->assertFalse($this->mcp($token, 'deploy_app_track', ['uuid' => 'app1'])['isError']);
        $this->assertFalse($this->mcp($token, 'deploy_app_check', ['app' => 'Wiki'])['isError']);
        $this->assertSame(0, $this->deploys);

        $this->assertFalse($this->mcp($token, 'coolify_remove_connection')['isError']);
        $this->assertFalse(Connection::exists());
    }

    public function test_api_tokens_need_confirmation_and_cannot_revoke_their_own_connection(): void
    {
        [$mine, $token] = ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');

        $this->assertTrue($this->mcp($token, 'api_token_create', ['name' => 'phone', 'scope' => 'read', 'confirm' => false])['isError']);
        $made = $this->mcp($token, 'api_token_create', ['name' => 'phone', 'scope' => 'read', 'confirm' => true]);
        $this->assertSame('read', ApiToken::findByPlain($made['structuredContent']['token'])?->scope);
        $this->assertTrue($this->mcp($made['structuredContent']['token'], 'api_tokens_list')['isError'], 'read tokens cannot manage tokens');

        $this->assertTrue($this->mcp($token, 'api_token_revoke', ['id' => $mine->id])['isError']);
        $this->assertFalse($this->mcp($token, 'api_token_revoke', ['id' => $made['structuredContent']['id']])['isError']);
        $this->assertSame(1, ApiToken::count());

        foreach (['api_tokens_list', 'connected_apps_list', 'notices_list', 'list_zones'] as $tool) {
            $this->assertFalse($this->mcp($token, $tool)['isError'], $tool);
        }
    }

    public function test_apps_with_updates_are_listed_and_can_be_updated_one_by_one_or_all_at_once(): void
    {
        $this->head = self::NEW;
        $first = $this->track();
        $second = TrackedApp::create(['uuid' => 'app2', 'name' => 'Blog', 'repository' => 'example-org/blog', 'branch' => 'main', 'deployed_commit' => self::OLD, 'latest_commit' => self::NEW]);
        $current = TrackedApp::create(['uuid' => 'app3', 'name' => 'Docs', 'repository' => 'example-org/docs', 'branch' => 'main', 'deployed_commit' => self::NEW, 'latest_commit' => self::NEW]);

        $this->assertEqualsCanonicalizing([$first->id, $second->id], TrackedApp::query()->behind()->pluck('id')->all());

        $page = $this->get(route('deployments.index'))->assertOk();
        $page->assertSee('Updates available')->assertSee('Update all');
        $page->assertSee('name="only" value="'.$first->id.'"', false);
        $page->assertDontSee('name="only" value="'.$current->id.'"', false);

        $this->post(route('deployments.update-many'), ['only' => $first->id])->assertSessionHas('errors');
        $this->assertSame(0, $this->deploys, 'confirmation is needed');

        $this->post(route('deployments.update-many'), ['confirm' => '1', 'only' => $first->id])->assertSessionHas('status');
        $this->assertSame(1, $this->deploys);
        $this->assertSame('deploying', $first->refresh()->state());

        $this->post(route('deployments.update-many'), ['confirm' => '1'])->assertSessionHasErrors('deploy');
        $this->assertSame(1, $this->deploys, 'nothing ticked, nothing sent');

        // "All" skips the app that is already deploying (it reports why) and the app that is up to date.
        $this->post(route('deployments.update-many'), ['confirm' => '1', 'all' => '1'])->assertSessionHasErrors('deploy');
        $this->assertSame(2, $this->deploys, 'the other app with an update was sent');
        $this->assertSame('deploying', $second->refresh()->state());
        $this->assertSame('up to date', $current->refresh()->state());
    }

    public function test_the_menu_counts_apps_with_updates(): void
    {
        $this->head = self::NEW;
        $this->track();

        $apps = collect(\App\Support\Nav::sections($this->admin(['email' => 'nav@example.com'])))->firstWhere('key', 'deploy')['items'][0];
        $this->assertSame(1, $apps['badge']);
    }

    public function test_updates_can_be_listed_and_requested_over_mcp_with_approval(): void
    {
        $this->head = self::NEW;
        $this->track();
        TrackedApp::create(['uuid' => 'app2', 'name' => 'Blog', 'repository' => 'example-org/blog', 'branch' => 'main', 'deployed_commit' => self::OLD, 'latest_commit' => self::NEW]);
        [, $token] = ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');

        $this->assertCount(2, $this->mcp($token, 'deploy_apps_with_updates')['structuredContent']['apps']);

        $this->assertTrue($this->mcp($token, 'deploy_apps_deploy', ['all' => true])['isError'], 'needs approval');
        $this->assertSame(0, $this->deploys);

        $one = $this->mcp($token, 'deploy_apps_deploy', ['apps' => ['Blog'], 'confirm' => true]);
        $this->assertSame(['Blog'], array_column($one['structuredContent']['started'], 'app'));
        $this->assertSame(1, $this->deploys);

        $all = $this->mcp($token, 'deploy_apps_deploy', ['all' => true, 'confirm' => true])['structuredContent'];
        $this->assertSame(['Wiki'], array_column($all['started'], 'app'));
        $this->assertSame(['Blog'], array_column($all['failed'], 'app'), 'one already deploying does not stop the rest');
    }

    private function mcp(string $token, string $tool, array $args = []): array
    {
        $this->app['auth']->forgetGuards();
        $json = $this->postJson('/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]], ['Authorization' => 'Bearer '.$token])->json();

        // A token the address refuses outright gets no JSON-RPC answer at all.
        return $json['result'] ?? ['isError' => true, 'error' => $json['error']['message'] ?? $json['error'] ?? $json['message']];
    }
}
