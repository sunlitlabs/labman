<?php

namespace Tests\Feature;

use App\Models\ManagedHost;
use App\Models\Service;
use App\Npm\Connection;
use App\Npm\NpmAuto;
use App\Npm\NpmClient;
use App\Npm\NpmException;
use App\Npm\NpmSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeNpm;
use Tests\TestCase;

/** Deleting in NPM: only a proxy host LabMan created, only once nothing asks for it, only as a ticked, previewed item. */
class NpmDeleteTest extends TestCase
{
    use RefreshDatabase;

    private FakeNpm $npm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->admin(['email' => 'root@example.com']));
        $this->npm = FakeNpm::install();
        NpmAuto::setEnabled(false);
        \App\Support\Settings::set(['local_domains' => 'home.example.com']);
        Connection::save(FakeNpm::URL, 'npm@example.com', 'npm-secret', true);
    }

    private function sync(): NpmSync
    {
        return new NpmSync(NpmClient::fromStored());
    }

    /** @return array<string, string> the create/update items, as the review would tick them */
    private function ticked(array $plan): array
    {
        $out = [];
        foreach ($plan as $item) {
            if (in_array($item['action'], ['create', 'update'], true)) {
                $out[$item['key']] = $item['fingerprint'];
            }
        }

        return $out;
    }

    private function wiki(): Service
    {
        $service = Service::create(['name' => 'Wiki', 'address' => '192.0.2.50', 'domain' => 'wiki.home.example.com', 'scheme' => 'http', 'path' => '/']);
        $this->sync()->applyPush($this->ticked($this->sync()->pushPlan()));

        return $service->fresh();
    }

    public function test_a_host_labman_created_is_remembered_and_in_use_is_not_offered(): void
    {
        $service = $this->wiki();

        $this->assertSame(1, ManagedHost::count());
        $this->assertSame($service->npm_host_id, ManagedHost::first()->host_id);
        $this->assertSame([], collect($this->sync()->pushPlan())->where('action', 'delete')->all());
    }

    public function test_when_the_service_is_gone_its_host_is_offered_and_deleted_only_when_ticked(): void
    {
        $service = $this->wiki();
        $hostId = $service->npm_host_id;
        $service->delete();

        $plan = $this->sync()->pushPlan();
        $item = collect($plan)->firstWhere('action', 'delete');
        $this->assertNotNull($item);
        $this->assertSame($hostId, $item['data']['host_id']);
        $this->assertStringContainsString('cannot be undone', $item['warnings'][0]);
        $this->assertSame([], $this->ticked($plan), 'a delete is never ticked for you');
        $this->assertArrayHasKey($hostId, $this->npm->hosts, 'the preview deleted nothing');

        $result = $this->sync()->applyPush([$item['key'] => $item['fingerprint']]);

        $this->assertSame(1, $result['applied']);
        $this->assertArrayNotHasKey($hostId, $this->npm->hosts);
        $this->assertSame(0, ManagedHost::count());
    }

    public function test_a_service_that_lost_its_domain_orphans_the_host_it_created(): void
    {
        $service = $this->wiki();
        $service->update(['domain' => null]);

        $this->assertNotNull(collect($this->sync()->pushPlan())->firstWhere('action', 'delete'));
    }

    public function test_a_host_labman_did_not_create_is_never_offered(): void
    {
        $this->npm->addHost(['domain_names' => ['theirs.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);

        $this->assertSame([], collect($this->sync()->pushPlan())->where('action', 'delete')->all());
    }

    public function test_a_host_renamed_in_npm_is_no_longer_labmans_to_delete(): void
    {
        $service = $this->wiki();
        $this->npm->hosts[$service->npm_host_id]['domain_names'] = ['somethingelse.home.example.com'];
        $service->delete();

        $this->assertSame([], collect($this->sync()->pushPlan())->where('action', 'delete')->all());
    }

    public function test_automatic_updates_never_delete(): void
    {
        $service = $this->wiki();
        $service->delete();

        $this->assertSame([], collect($this->sync()->pushPlan(null, true))->where('action', 'delete')->all());
        NpmAuto::setEnabled(true);
        $service2 = Service::create(['name' => 'Blog', 'address' => '192.0.2.51', 'domain' => 'blog.home.example.com', 'scheme' => 'http', 'path' => '/']);
        NpmAuto::run([$service2->id], []);

        $this->assertNotContains('DELETE', $this->npm->methods());
    }

    public function test_a_stale_or_forged_selection_deletes_nothing(): void
    {
        $service = $this->wiki();
        $hostId = $service->npm_host_id;
        $service->delete();
        $item = collect($this->sync()->pushPlan())->firstWhere('action', 'delete');

        foreach ([[$item['key'] => str_repeat('0', 40)], ['host-orphan:9999' => $item['fingerprint']]] as $selection) {
            try {
                $this->sync()->applyPush($selection);
                $this->fail('expected a refusal');
            } catch (NpmException $e) {
                $this->assertStringContainsString('changed since the preview', $e->getMessage());
            }
        }
        $this->assertArrayHasKey($hostId, $this->npm->hosts);
        $this->assertNotContains('DELETE', $this->npm->methods());
    }

    public function test_the_preview_page_shows_a_delete_unticked(): void
    {
        $service = $this->wiki();
        $service->delete();

        $html = $this->get(route('npm.push'))->assertOk()->assertSee('Unused proxy host')->assertSee('delete from NPM')->getContent();

        $this->assertDoesNotMatchRegularExpression('/value="host-orphan:\d+" checked/', $html);
        $this->assertMatchesRegularExpression('/name="apply\[\]" value="host-orphan:\d+"/', $html);
    }
    public function test_deleting_a_service_can_take_its_host_out_of_npm(): void
    {
        $service = $this->wiki();
        $hostId = $service->npm_host_id;

        $this->get(route('services.edit', $service))->assertOk()->assertSee('name="delete_hosts"', false)->assertSee('wiki.home.example.com');
        $this->delete(route('services.destroy', $service), ['delete_hosts' => '1'])->assertRedirect(route('services.index'))->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey($hostId, $this->npm->hosts);
        $this->assertSame(0, ManagedHost::count());
    }

    public function test_deleting_a_service_leaves_npm_alone_unless_ticked(): void
    {
        $service = $this->wiki();
        $hostId = $service->npm_host_id;

        $this->delete(route('services.destroy', $service))->assertSessionHas('status');

        $this->assertArrayHasKey($hostId, $this->npm->hosts);
        $this->assertNotContains('DELETE', $this->npm->methods());
    }

    public function test_deleting_over_mcp_can_remove_the_host_and_otherwise_says_it_is_left(): void
    {
        [, $token] = \App\Models\ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');
        $hostId = $this->wiki()->npm_host_id;

        $done = $this->mcp($token, 'delete_service', ['name' => 'Wiki', 'delete_proxy_hosts' => true]);

        $this->assertSame(['wiki.home.example.com'], $done['structuredContent']['proxy_hosts_deleted'], json_encode($done));
        $this->assertArrayNotHasKey($hostId, $this->npm->hosts);

        $kept = $this->wiki()->npm_host_id;
        $left = $this->mcp($token, 'delete_service', ['name' => 'Wiki']);
        $this->assertSame(['wiki.home.example.com'], $left['structuredContent']['proxy_hosts_left_in_npm']);
        $this->assertArrayHasKey($kept, $this->npm->hosts);
    }

    public function test_the_same_name_in_another_zone_does_not_keep_an_old_host(): void
    {
        $service = $this->wiki();
        $other = \App\Models\Zone::create(['name' => 'External', 'level' => 10]);
        $service->delete();
        Service::create(['name' => 'Wiki outside', 'address' => '192.0.2.60', 'domain' => 'wiki.home.example.com', 'scheme' => 'http', 'path' => '/', 'zone_id' => $other->id]);

        $this->assertNotNull(collect($this->sync()->pushPlan())->firstWhere('action', 'delete'));
    }

    public function test_the_guided_match_up_points_to_unused_hosts_instead_of_re_adding_them(): void
    {
        $this->wiki()->delete();

        $html = $this->get(route('npm.wizard'))->assertOk()->assertSee('no longer used')->assertSee(route('npm.push'), false)->getContent();

        $this->assertStringNotContainsString('Add it to LabMan', $html);
    }

    // ------------------------------------------------------------------ one name off a host

    /** A host someone else made, with a LabMan service linked to it that adds its own name. @return array{0: Service, 1: int} */
    private function sharedHost(): array
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        $service = Service::create(['name' => 'Wiki', 'address' => '192.0.2.50', 'domain' => 'wiki.home.example.com', 'scheme' => 'http', 'path' => '/', 'npm_host_id' => $hostId]);
        $this->sync()->applyPush($this->ticked($this->sync()->pushPlan()));

        return [$service->fresh(), $hostId];
    }

    public function test_a_name_labman_added_to_a_host_is_remembered_and_offered_when_unused(): void
    {
        [$service, $hostId] = $this->sharedHost();

        $this->assertSame(1, \App\Models\ManagedName::where('domain', 'wiki.home.example.com')->count());
        $this->assertContains('wiki.home.example.com', $this->npm->hosts[$hostId]['domain_names']);
        $offered = fn () => collect($this->sync()->pushPlan())->where('action', 'delete')->filter(fn ($i) => $i['data']['domain'] === 'wiki.home.example.com')->first();
        $this->assertNull($offered(), 'in use: not offered');

        $service->update(['domain' => null]);
        $item = $offered();

        $this->assertNotNull($item);
        $this->assertSame('name', $item['data']['kind']);
        $this->assertSame(['theirs.home.example.com'], $item['data']['payload']['domain_names']);
        $this->assertContains('wiki.home.example.com', $this->npm->hosts[$hostId]['domain_names'], 'the preview removed nothing');
        $this->assertStringContainsString('on record', $item['warnings'][0]);

        $result = $this->sync()->applyPush([$item['key'] => $item['fingerprint']]);

        $this->assertSame(1, $result['applied']);
        $this->assertSame(['theirs.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']), 'the host stays, only the name goes');
        $this->assertSame(0, \App\Models\ManagedName::where('domain', 'wiki.home.example.com')->count());
    }

    public function test_the_names_already_on_the_hosts_labman_keeps_track_of_are_put_on_record_once(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['one.home.example.com', 'two.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        $loose = $this->npm->addHost(['domain_names' => ['loose.home.example.com', 'other.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        Service::create(['name' => 'One', 'address' => '192.0.2.50', 'domain' => 'one.home.example.com', 'scheme' => 'http', 'path' => '/', 'npm_host_id' => $hostId]);

        $plan = collect($this->sync()->pushPlan());

        $this->assertEqualsCanonicalizing(['one.home.example.com', 'two.home.example.com'], \App\Models\ManagedName::where('host_id', $hostId)->pluck('domain')->all());
        $this->assertSame(0, \App\Models\ManagedName::where('host_id', $loose)->count(), 'a host LabMan does not keep track of is left out');
        $this->assertSame(['two.home.example.com'], $plan->where('action', 'delete')->pluck('data.domain')->all(), 'the name no service uses is offered, the one in use is not');

        $this->npm->hosts[$hostId]['domain_names'][] = 'later.home.example.com';
        $this->sync()->pushPlan();
        $this->assertSame(0, \App\Models\ManagedName::where('domain', 'later.home.example.com')->count(), 'adopting is a one-time step');
    }

    public function test_a_name_can_be_added_to_a_host_and_is_then_on_record(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        $other = $this->npm->addHost(['domain_names' => ['taken.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        $ask = [
            ['op' => 'add', 'host_id' => $hostId, 'domain' => 'Dispatch.home.example.com'],
            ['op' => 'add', 'host_id' => $hostId, 'domain' => 'taken.home.example.com'],
            ['op' => 'add', 'host_id' => $hostId, 'domain' => 'not a name'],
            ['op' => 'add', 'host_id' => $hostId, 'domain' => 'theirs.home.example.com'],
        ];

        $plan = collect($this->sync()->pushPlan(null, false, $ask))->filter(fn ($i) => str_starts_with($i['key'], 'addname:'))->values();

        $this->assertSame(['update', 'skip', 'skip', 'skip'], $plan->pluck('action')->all());
        $this->assertStringContainsString('already serves', $plan[1]['warnings'][0]);
        $this->assertStringContainsString('not a valid', $plan[2]['warnings'][0]);
        $this->assertStringContainsString('already one of', $plan[3]['warnings'][0]);
        $this->assertSame(['theirs.home.example.com'], $this->npm->hosts[$hostId]['domain_names'], 'the preview added nothing');

        $result = $this->sync()->applyPush([$plan[0]['key'] => $plan[0]['fingerprint']], $ask);

        $this->assertSame(1, $result['applied']);
        $this->assertSame(['theirs.home.example.com', 'dispatch.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']));
        $this->assertSame(1, \App\Models\ManagedName::where('host_id', $hostId)->where('domain', 'dispatch.home.example.com')->count());
        $this->assertSame(['taken.home.example.com'], array_values($this->npm->hosts[$other]['domain_names']));
    }

    public function test_the_names_page_lists_hosts_and_hands_the_change_to_the_push_preview(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com', 'dispatch.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);

        $this->get(route('npm.names'))->assertOk()->assertSee('theirs.home.example.com')->assertSee('dispatch.home.example.com')->assertSee('Add a name');
        $this->post(route('npm.names.review'))->assertSessionHasErrors('names');

        $go = $this->post(route('npm.names.review'), ['remove' => [$hostId.'|dispatch.home.example.com'], 'add' => [$hostId => 'New.home.example.com, third.home.example.com']]);
        $go->assertRedirect();
        parse_str((string) parse_url($go->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(["remove|{$hostId}|dispatch.home.example.com", "add|{$hostId}|New.home.example.com", "add|{$hostId}|third.home.example.com"], $query['names']);

        $page = $this->get(route('npm.push', ['names' => ["remove|{$hostId}|dispatch.home.example.com"]]))->assertOk()->assertSee('Remove dispatch.home.example.com from proxy host')->assertSee('name="names[]"', false)->getContent();
        preg_match('/name="fp\[(name:[^\]]+)\]" value="([0-9a-f]{40})"/', $page, $m);

        $this->post(route('npm.push.apply'), ['apply' => [$m[1]], 'fp' => [$m[1] => $m[2]], 'names' => ["remove|{$hostId}|dispatch.home.example.com"]])->assertRedirect();

        $this->assertSame(['theirs.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']));
    }

    public function test_a_name_nobody_recorded_is_only_removed_when_asked_for_by_host_and_name(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com', 'dispatch.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);

        $this->assertNull(collect($this->sync()->pushPlan())->firstWhere('action', 'delete'), 'never offered unprompted');

        $ask = [['host_id' => $hostId, 'domain' => 'Dispatch.home.example.com']];
        $item = collect($this->sync()->pushPlan(null, false, $ask))->firstWhere('action', 'delete');
        $this->assertNotNull($item);
        $this->assertStringContainsString('no record', $item['warnings'][0]);

        $this->expectException(NpmException::class); // without the same request the item is not in the plan, so it is refused
        $this->sync()->applyPush([$item['key'] => $item['fingerprint']]);
    }

    public function test_asking_for_a_name_removal_applies_it_and_keeps_the_rest_of_the_host(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com', 'dispatch.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        $ask = [['host_id' => $hostId, 'domain' => 'dispatch.home.example.com']];
        $item = collect($this->sync()->pushPlan(null, false, $ask))->firstWhere('action', 'delete');

        $result = $this->sync()->applyPush([$item['key'] => $item['fingerprint']], $ask);

        $this->assertSame(1, $result['applied']);
        $this->assertSame(['theirs.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']));
        $this->assertSame('theirs.home.example.com', $this->npm->hosts[$hostId]['domain_names'][0]);
        $this->assertSame('192.0.2.9', $this->npm->hosts[$hostId]['forward_host']);
    }

    public function test_a_name_in_use_or_the_only_name_of_a_host_is_refused(): void
    {
        [$service, $hostId] = $this->sharedHost();
        $solo = $this->npm->addHost(['domain_names' => ['solo.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);

        $plan = collect($this->sync()->pushPlan(null, false, [
            ['host_id' => $hostId, 'domain' => 'wiki.home.example.com'],
            ['host_id' => $solo, 'domain' => 'solo.home.example.com'],
            ['host_id' => $solo, 'domain' => 'absent.home.example.com'],
        ]))->filter(fn ($i) => str_starts_with($i['key'], 'name:') && $i['action'] === 'skip')->values();

        $this->assertCount(3, $plan, 'all three requests are refused (the adopted name of the shared host is only offered)');
        $this->assertStringContainsString('still uses', $plan[0]['warnings'][0]);
        $this->assertStringContainsString('only name', $plan[1]['warnings'][0]);
        $this->assertStringContainsString('not one of', $plan[2]['warnings'][0]);
        $this->assertContains('wiki.home.example.com', $this->npm->hosts[$hostId]['domain_names']);
    }

    public function test_the_mcp_push_tools_take_remove_names(): void
    {
        $hostId = $this->npm->addHost(['domain_names' => ['theirs.home.example.com', 'dispatch.home.example.com'], 'forward_host' => '192.0.2.9', 'forward_port' => 80, 'certificate_id' => 0]);
        [, $token] = \App\Models\ApiToken::issue($this->admin(['email' => 'agent@example.com']), 'agent', 'admin');
        $ask = ['remove_names' => [['host_id' => $hostId, 'domain' => 'dispatch.home.example.com']]];

        $preview = $this->mcp($token, 'npm_push_preview', $ask);
        $item = collect($preview['structuredContent']['items'])->firstWhere('action', 'delete');
        $this->assertNotNull($item, json_encode($preview));
        $this->assertStringContainsString('dispatch.home.example.com', $item['summary']);
        $this->assertContains('dispatch.home.example.com', $this->npm->hosts[$hostId]['domain_names']);

        $done = $this->mcp($token, 'npm_push_apply', $ask + ['items' => [['key' => $item['key'], 'fingerprint' => $item['fingerprint']]]]);

        $this->assertSame(1, $done['structuredContent']['applied'], json_encode($done));
        $this->assertSame(['theirs.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']));

        $add = ['add_names' => [['host_id' => $hostId, 'domain' => 'dispatch.home.example.com']]];
        $item = collect($this->mcp($token, 'npm_push_preview', $add)['structuredContent']['items'])->firstWhere('key', "addname:{$hostId}:dispatch.home.example.com");
        $this->assertSame('update', $item['action']);

        $done = $this->mcp($token, 'npm_push_apply', $add + ['items' => [['key' => $item['key'], 'fingerprint' => $item['fingerprint']]]]);

        $this->assertSame(1, $done['structuredContent']['applied'], json_encode($done));
        $this->assertSame(['theirs.home.example.com', 'dispatch.home.example.com'], array_values($this->npm->hosts[$hostId]['domain_names']));
    }

    private function mcp(string $token, string $tool, array $args): array
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/mcp/system', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]], ['Authorization' => 'Bearer '.$token])->json('result') ?? ['isError' => true];
    }
}
