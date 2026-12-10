<?php

namespace Tests\Feature;

use App\Models\ScriptRun;
use App\Models\Server;
use App\Scripts\Runner;
use App\Scripts\ScriptException;
use App\Scripts\ScriptRepo;
use App\Scripts\SshKey;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeTransport;
use Tests\Support\TempRepo;
use Tests\TestCase;

/** The scripts repository, running scripts on machines, and the audit trail of runs. */
class ScriptsTest extends TestCase
{
    use RefreshDatabase;

    private TempRepo $repo;

    private FakeTransport $ssh;

    protected function setUp(): void
    {
        parent::setUp();

        config(['labman.scripts.inline' => true, 'labman.git.allow_local' => true]);
        $this->ssh = FakeTransport::install();
        $this->repo = TempRepo::create($this->files());
        ScriptRepo::save($this->repo->remote, 'main', null, null);
        ScriptRepo::pull();
        $this->actingAs($this->admin());
    }

    protected function tearDown(): void
    {
        $this->repo->cleanup();
        (new \Symfony\Component\Process\Process(['rm', '-rf', '--', storage_path('app/scripts-repo')]))->run();
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function files(string $greeting = 'hello'): array
    {
        return [
            'scripts/greet/script.yml' => "name: Greet\ndescription: Says hello.\ncategory: Basics\nshell: sh\nchanges: false\nparams:\n  WHO:\n    label: Who\n    type: string\n    default: world\n",
            'scripts/greet/run.sh' => 'echo "'.$greeting.' $WHO"'."\n",
            'scripts/patch/script.yml' => "name: Patch\ndescription: Changes things.\ncategory: System\nshell: sh\nchanges: true\nsudo: true\ndry_run: true\n",
            'scripts/patch/run.sh' => "if [ \"\$LABMAN_DRY_RUN\" = 1 ]; then echo would; else echo did; fi\n",
            'scripts/broken/script.yml' => "name: Broken\nshell: nope\n",
            'scripts/broken/run.sh' => "true\n",
        ];
    }

    private function servers(): \Illuminate\Support\Collection
    {
        return collect([
            Server::create(['name' => 'alpha', 'address' => '192.0.2.10', 'group' => 'web']),
            Server::create(['name' => 'beta', 'address' => '192.0.2.11', 'group' => 'web']),
        ]);
    }

    public function test_the_repository_is_pulled_and_catalogued_with_unusable_scripts_listed(): void
    {
        $catalog = ScriptRepo::catalog();

        $this->assertSame(['greet', 'patch'], array_keys($catalog['scripts']));
        $this->assertSame($this->repo->remoteHead(), $catalog['commit']);
        $this->assertArrayHasKey('broken', $catalog['problems']);

        $this->get(route('scripts.index'))->assertOk()->assertSee('Greet')->assertSee('Not usable');
    }

    public function test_a_run_sends_the_script_with_its_values_to_each_machine_and_is_audited(): void
    {
        $servers = $this->servers();
        $script = ScriptRepo::find('greet');

        $run = Runner::forScript($script, ['WHO' => "o'brien"], $servers, false, 'Test Admin', 'ui', ScriptRepo::head(), 'weekly');
        Runner::dispatch($run);
        $run->refresh();

        $this->assertSame('success', $run->status);
        $this->assertSame(['alpha', 'beta'], array_column($this->ssh->calls, 'server'));
        $stdin = $this->ssh->calls[0]['stdin'];
        $this->assertStringContainsString('echo "hello $WHO"', $stdin);
        $this->assertStringContainsString("WHO='o'\\''brien'", $stdin, 'values are single-quoted safely');
        $this->assertSame('Test Admin', $run->actor);
        $this->assertSame('ui', $run->source);
        $this->assertSame($script->sha(), $run->script_sha);
        $this->assertSame($this->repo->remoteHead(), $run->script_commit);
        $this->assertSame(2, $run->hosts()->where('status', 'success')->count());
        $this->assertStringContainsString('ok', $run->hosts()->first()->output);

        $this->get(route('runs.show', $run))->assertOk()->assertSee('Test Admin')->assertSee('alpha');
        $this->get(route('runs.index'))->assertOk()->assertSee('Greet');
    }

    public function test_a_failing_machine_fails_the_run_but_the_others_still_run(): void
    {
        $servers = $this->servers();
        $this->ssh->answers['alpha'] = [3, "boom\n"];

        $run = Runner::forScript(ScriptRepo::find('greet'), ['WHO' => 'x'], $servers, false, 'Test Admin', 'ui');
        Runner::dispatch($run);

        $this->assertSame('error', $run->fresh()->status);
        $this->assertCount(2, $this->ssh->calls);
        $this->assertSame(3, $run->hosts()->where('host_name', 'alpha')->first()->exit_code);
        $this->assertSame('success', $run->hosts()->where('host_name', 'beta')->first()->status);
    }

    public function test_dry_run_is_only_offered_to_scripts_that_have_one(): void
    {
        $servers = $this->servers();

        $this->expectException(ScriptException::class);
        Runner::forScript(ScriptRepo::find('greet'), ['WHO' => 'x'], $servers, true, 'Test Admin', 'ui');
    }

    public function test_a_dry_run_sets_the_flag_for_the_script(): void
    {
        $run = Runner::forScript(ScriptRepo::find('patch'), [], $this->servers()->take(1), true, 'Test Admin', 'mcp');
        Runner::dispatch($run);

        $this->assertTrue($run->fresh()->dry_run);
        $this->assertStringContainsString('LABMAN_DRY_RUN', $this->ssh->calls[0]['stdin']);
        $this->assertMatchesRegularExpression('/sudo -n/', $this->ssh->calls[0]['command']);
    }

    public function test_a_run_is_refused_when_the_repository_moved_since_it_was_reviewed(): void
    {
        $servers = $this->servers();
        $seen = ScriptRepo::head();
        $this->repo->commitFromElsewhere($this->files('goodbye'), 'Change greet');
        ScriptRepo::pull();

        try {
            Runner::forScript(ScriptRepo::find('greet'), ['WHO' => 'x'], $servers, false, 'Test Admin', 'ui', $seen);
            $this->fail('the run should be refused');
        } catch (ScriptException $e) {
            $this->assertStringContainsString('changed since you looked', $e->getMessage());
        }
        $this->assertSame(0, ScriptRun::count());
    }

    public function test_the_ui_flow_needs_a_confirmation_then_runs(): void
    {
        $server = $this->servers()->first();
        $body = ['servers' => [(string) $server->id], 'param' => ['WHO' => 'there']];

        $this->post(route('scripts.run.confirm', 'greet'), $body)->assertOk()->assertSee('alpha')->assertSee('there');
        $this->assertSame(0, ScriptRun::count(), 'confirming only reviews');

        $this->post(route('scripts.run.start', 'greet'), $body + ['commit' => ScriptRepo::head()])->assertSessionHasErrors('confirm');
        $this->assertSame(0, ScriptRun::count());

        $this->post(route('scripts.run.start', 'greet'), $body + ['confirm' => '1', 'commit' => ScriptRepo::head()])->assertRedirect();
        $this->assertSame(1, ScriptRun::count());
        $this->assertSame('success', ScriptRun::first()->status);
    }

    public function test_only_admins_can_reach_scripts_runs_and_machine_users(): void
    {
        auth()->logout();
        $this->actingAs($this->user());

        foreach ([route('scripts.index'), route('runs.index'), route('machine-users.index')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('scripts.run.start', 'greet'), ['confirm' => '1'])->assertForbidden();
    }

    public function test_the_ssh_key_is_generated_once_and_the_private_half_is_never_shown(): void
    {
        $this->assertFalse(SshKey::exists());
        $this->post(route('scripts.key'))->assertRedirect();

        $this->assertTrue(SshKey::exists());
        $page = $this->get(route('scripts.index'))->assertOk()->assertSee('ssh-ed25519')->getContent();
        $this->assertStringNotContainsString('PRIVATE KEY', $page);
    }

    public function test_the_ssh_check_loads_the_page_first_then_checks_each_server_on_its_own(): void
    {
        [$alpha, $beta] = $this->servers()->all();
        SshKey::generate();
        $this->ssh->answers['alpha'] = [0, "LABMAN_SSH_OK ops
LABMAN_SUDO_YES
"];
        $this->ssh->answers['beta'] = [255, "ops@192.0.2.11: Permission denied (publickey).
"];

        // Loading the page connects to nothing; it lists the servers with a URL to check each one.
        $this->get(route('scripts.index'))->assertOk()->assertSee('Check SSH access')->assertSee(route('scripts.check.one', $alpha), false)->assertSee(route('scripts.check.one', $beta), false);
        $this->assertSame([], $this->ssh->calls);

        $this->postJson(route('scripts.check.one', $alpha))->assertOk()->assertJson(['ok' => true, 'sudo' => true, 'user' => 'ops']);
        $this->postJson(route('scripts.check.one', $beta))->assertOk()->assertJson(['ok' => false])->assertJsonPath('message', fn ($m) => str_contains($m, 'refused LabMan'));
        $this->assertSame(['alpha', 'beta'], array_column($this->ssh->calls, 'server'));
        $this->assertSame(0, ScriptRun::count(), 'a check is not a run');
    }

    public function test_only_admins_can_check_a_server(): void
    {
        $alpha = $this->servers()->first();
        auth()->logout();
        $this->actingAs($this->user())->postJson(route('scripts.check.one', $alpha))->assertForbidden();
        $this->assertSame([], $this->ssh->calls);
    }

    public function test_scripts_log_in_as_the_run_user_never_the_copy_ssh_user(): void
    {
        Settings::set(["ssh_user" => "copyuser", "run_user" => "defaultrun"]);
        $a = Server::create(["name" => "alpha", "address" => "192.0.2.10", "ssh_user" => "copyuser"]);
        $b = Server::create(["name" => "beta", "address" => "192.0.2.11", "ssh_user" => "copyuser", "run_user" => "deploy"]);

        $this->assertSame("defaultrun", SshKey::runUser($a));
        $this->assertSame("deploy", SshKey::runUser($b));

        Settings::set(["run_user" => ""]);
        $this->assertSame("", SshKey::runUser($a), "no fallback to the Copy SSH user");

        $this->put("/settings", ["section" => "general", "title" => "x", "check_interval" => 10, "timeout" => 3, "ssh_user" => "copyuser", "run_user" => "ops", "ssh_target" => "address"])->assertSessionHasNoErrors();
        $this->assertSame("ops", Settings::get("run_user"));
        $this->put("/settings", ["section" => "general", "title" => "x", "check_interval" => 10, "timeout" => 3, "run_user" => "-oFoo", "ssh_target" => "address"])->assertSessionHasErrors("run_user");
    }

    public function test_script_tools_run_and_report_over_mcp(): void
    {
        $this->servers();
        $tools = collect(\App\Mcp\LabManServer::registry())->keyBy('name');
        $ctx = \App\Mcp\McpContext::for($this->admin());

        $list = ($tools['scripts_list']->handler)([], $ctx);
        $this->assertSame(['greet', 'patch'], array_column($list['scripts'], 'key'));

        $this->expectException(\App\Mcp\ToolException::class);
        ($tools['scripts_run']->handler)(['script' => 'greet', 'servers' => ['alpha'], 'confirm' => false], $ctx);
    }
}
