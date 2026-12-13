<?php

namespace Tests\Feature;

use App\Machine\MachineUserInput;
use App\Machine\UserSync;
use App\Models\MachineUser;
use App\Models\MachineUserRemoval;
use App\Models\ScriptRun;
use App\Models\Server;
use App\Scripts\Runner;
use App\Scripts\ScriptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeTransport;
use Tests\TestCase;

/** Machine users: accounts, SSH keys and sudo that LabMan keeps on machines, previewed before they are applied. */
class MachineUsersTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKXJisqHRkTC59sRysR2Ousf+9vAPBMMrdpNGWKz41aV dev@example.test';

    private FakeTransport $ssh;

    protected function setUp(): void
    {
        parent::setUp();

        config(['labman.scripts.inline' => true]);
        $this->ssh = FakeTransport::install();
        $this->actingAs($this->admin());
    }

    private function alice(array $in = []): MachineUser
    {
        return MachineUserInput::save($in + ['username' => 'alice', 'full_name' => 'Alice Example', 'sudo' => true, 'keys' => [self::KEY], 'servers' => ['alpha']]);
    }

    public function test_a_user_is_validated_like_an_account_would_be(): void
    {
        Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);

        foreach ([['username' => 'Bad Name'], ['username' => 'root'], ['username' => 'bob', 'keys' => ['not a key']], ['username' => 'bob', 'shell' => '/bin/evil'], ['username' => 'bob', 'servers' => ['nowhere']]] as $bad) {
            try {
                MachineUserInput::save($bad);
                $this->fail('should be refused: '.json_encode($bad));
            } catch (ValidationException|\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, MachineUser::count());
    }

    public function test_keys_are_stored_with_fingerprints_and_replace_the_old_ones(): void
    {
        Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $user = $this->alice();

        $this->assertCount(1, $user->keys);
        $this->assertStringStartsWith('SHA256:', $user->keys->first()->fingerprint);

        MachineUserInput::save(['keys' => []], $user);
        $this->assertCount(0, $user->fresh()->keys);
    }

    public function test_the_desired_state_follows_targets_all_group_and_server(): void
    {
        $a = Server::create(['name' => 'alpha', 'address' => '192.0.2.10', 'group' => 'web']);
        $b = Server::create(['name' => 'beta', 'address' => '192.0.2.11', 'group' => 'web']);
        $c = Server::create(['name' => 'gamma', 'address' => '192.0.2.12', 'group' => 'db']);
        $this->alice(['servers' => []]);
        MachineUserInput::save(['groups' => ['web']], MachineUser::where('username', 'alice')->first());
        MachineUserInput::save(['username' => 'carol', 'all' => true, 'keys' => [self::KEY]]);

        $this->assertSame(['alice', 'carol'], UserSync::desiredFor($a)->pluck('username')->sort()->values()->all());
        $this->assertSame(['alice', 'carol'], UserSync::desiredFor($b)->pluck('username')->sort()->values()->all());
        $this->assertSame(['carol'], UserSync::desiredFor($c)->pluck('username')->all());
    }

    public function test_preview_changes_nothing_and_apply_needs_a_fresh_matching_preview(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $user = $this->alice();

        // Applying without a preview is refused.
        try {
            Runner::forUsers(collect([$server]), false, 'Test Admin', 'ui');
            $this->fail('apply must need a preview');
        } catch (ScriptException) {
            $this->addToAssertionCount(1);
        }

        $preview = Runner::forUsers(collect([$server]), true, 'Test Admin', 'ui');
        Runner::dispatch($preview);
        $this->assertSame('success', $preview->fresh()->status);
        $this->assertTrue($preview->fresh()->dry_run);
        $this->assertStringContainsString('alice', $this->ssh->calls[0]['stdin']);
        $this->assertStringContainsString(self::KEY, $this->ssh->calls[0]['stdin']);
        $this->assertSame(0, $user->hosts()->count(), 'a preview records nothing as applied');

        // The users changed after the preview: apply is refused.
        MachineUserInput::save(['sudo' => false], $user);
        try {
            Runner::forUsers(collect([$server]), false, 'Test Admin', 'ui', $preview->fresh());
            $this->fail('apply must refuse a stale preview');
        } catch (ScriptException $e) {
            $this->assertStringContainsString('changed since the preview', $e->getMessage());
        }

        // A new preview applies.
        $second = Runner::forUsers(collect([$server]), true, 'Test Admin', 'ui');
        Runner::dispatch($second);
        $apply = Runner::forUsers(collect([$server]), false, 'Test Admin', 'ui', $second->fresh());
        Runner::dispatch($apply);

        $this->assertSame('success', $apply->fresh()->status);
        $this->assertFalse($apply->fresh()->dry_run);
        $this->assertSame(1, $user->hosts()->where('state', 'active')->count());
        $this->assertFalse(MachineUserInput::canDelete($user), 'still on a machine');
    }

    public function test_a_disabled_user_that_was_applied_is_taken_back(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $user = $this->alice();
        $p = Runner::forUsers(collect([$server]), true, 'Test Admin', 'ui');
        Runner::dispatch($p);
        Runner::dispatch(Runner::forUsers(collect([$server]), false, 'Test Admin', 'ui', $p->fresh()));

        MachineUserInput::save(['enabled' => false], $user);
        $spec = UserSync::specFor($server);
        $this->assertSame(['alice'], $spec['retire']);
        $this->assertStringContainsString("R\talice", $spec['lines']);
    }

    public function test_the_machine_user_pages_work(): void
    {
        Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);

        $this->get(route('machine-users.index'))->assertOk();
        $this->post(route('machine-users.store'), ['username' => 'dana', 'keys' => self::KEY, 'servers' => ['alpha'], 'sudo' => '1'])->assertSessionHasNoErrors();
        $user = MachineUser::where('username', 'dana')->firstOrFail();
        $this->assertTrue($user->sudo);

        $this->get(route('machine-users.edit', $user))->assertOk()->assertSee('dana');
        $this->get(route('machine-users.index'))->assertOk()->assertSee('dana');
        $this->delete(route('machine-users.destroy', $user))->assertRedirect();
        $this->assertSame(0, MachineUser::count());
    }

    private function scanOutput(): string
    {
        return "ACCOUNT\talice\t1000\t/bin/bash\tgroup\t2\t1\tno\n"
            ."ACCOUNT\tmallory\t1001\t/bin/bash\tgroup\t3\t0\tno\n"
            ."ACCOUNT\tdeploy\t1002\t/bin/bash\tno\t1\t0\tno\n"
            ."SCAN-DONE\n";
    }

    public function test_scanning_a_machine_lists_its_real_accounts_and_changes_nothing(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $this->alice();
        $this->ssh->answers['alpha'] = [0, $this->scanOutput()];

        $this->post(route('machine-users.scan', $server))->assertRedirect(route('machine-users.machine', $server));

        $this->assertStringContainsString('USERS_MODE=\'scan\'', $this->ssh->calls[0]['stdin']);
        $this->get(route('machine-users.machine', $server))->assertOk()->assertSee('mallory')->assertSee('deploy')->assertSee('not managed');
        $this->assertSame(0, ScriptRun::count());
    }

    public function test_a_failed_scan_says_so(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $this->ssh->answers['alpha'] = [255, 'Connection refused'];

        $this->post(route('machine-users.scan', $server))->assertSessionHasErrors('machine_users');
    }

    public function test_extra_accounts_can_be_queued_previewed_and_applied_but_never_system_or_managed_ones(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $this->alice();
        $this->ssh->answers['alpha'] = [0, $this->scanOutput()];
        $this->post(route('machine-users.scan', $server));

        // alice is managed by LabMan, so she is refused; root was never in the scan.
        $this->post(route('machine-users.removals.store', $server), ['accounts' => ['alice', 'root', 'ghost']])->assertSessionHasErrors('machine_users');
        $this->assertSame(0, MachineUserRemoval::count());

        $this->post(route('machine-users.removals.store', $server), ['accounts' => ['mallory']])->assertSessionHasNoErrors();
        $this->assertSame(['mallory'], UserSync::specFor($server)['remove']);
        $this->assertStringContainsString("X\tmallory", UserSync::specFor($server)['lines']);

        $this->ssh->answers['alpha'] = [0, "would: disable account mallory\nRESULT: 1 change(s) would be made\n"];
        $this->post(route('machine-users.preview'), ['servers' => [$server->id]]);
        $preview = ScriptRun::where('dry_run', true)->latest('id')->firstOrFail();
        $this->assertSame('success', $preview->status);
        $this->get(route('machine-users.machine', $server))->assertOk()->assertSee('Apply to alpha');

        $this->ssh->answers['alpha'] = [0, "+ remove every SSH key from mallory (x)\n+ disable account mallory (nologin shell)\nRESULT: 2 change(s) applied\n"];
        $this->post(route('machine-users.apply', $preview), ['confirm' => '1', 'server' => $server->id])->assertRedirect();

        $this->assertSame('done', MachineUserRemoval::first()->state);
        $this->assertStringNotContainsString("X\tmallory", (string) (UserSync::specFor($server)['lines'] ?? ''));
    }

    public function test_a_failure_with_no_output_still_says_what_probably_happened(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $this->alice();
        $this->ssh->answers['alpha'] = [255, ''];

        $this->post(route('machine-users.preview'), ['servers' => [$server->id]]);
        $run = ScriptRun::latest('id')->firstOrFail();

        $this->assertSame('error', $run->status);
        $this->get(route('runs.show', $run))->assertSee('could not connect over SSH', false);

        // A run that never started is closed with an explanation, not silently.
        $lost = ScriptRun::create(['kind' => 'users', 'script_name' => 'Machine users', 'status' => 'queued', 'dry_run' => true, 'target_label' => 'alpha', 'actor' => 'x']);
        $lost->hosts()->create(['server_id' => $server->id, 'host_name' => 'alpha', 'address' => '192.0.2.10', 'status' => 'queued']);
        $lost->forceFill(['created_at' => now()->subMinutes(10)])->save();
        Runner::sweep();
        $this->assertStringContainsString('never started', (string) $lost->hosts()->first()->output);
    }

    public function test_a_machine_that_is_off_does_not_block_the_others_and_is_marked_not_up_to_date(): void
    {
        $on = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $off = Server::create(['name' => 'beta', 'address' => '192.0.2.11']);
        MachineUserInput::save(['username' => 'carol', 'all' => true, 'keys' => [self::KEY]]);

        $this->ssh->answers['alpha'] = [0, "would: create account carol\n"];
        $this->ssh->answers['beta'] = [255, 'ssh: connect to host 192.0.2.11 port 22: No route to host'];
        $this->post(route('machine-users.preview'), ['everything' => 1]);
        $preview = ScriptRun::where('dry_run', true)->latest('id')->firstOrFail();
        $this->assertSame('error', $preview->status);

        $this->ssh->answers['alpha'] = [0, "+ create account carol (shell /bin/bash)\n"];
        $this->post(route('machine-users.apply', $preview), ['confirm' => '1'])->assertSessionHasNoErrors();

        $applied = ScriptRun::where('dry_run', false)->latest('id')->firstOrFail();
        $this->assertSame(['alpha'], $applied->hosts()->pluck('host_name')->all());
        $this->assertSame('current', UserSync::state($on)['state']);
        $this->assertSame('failed', UserSync::state($off)['state']);
        $this->get(route('machine-users.index'))->assertOk()->assertSee('not up to date');
    }

    public function test_scanning_answers_the_page_script_and_remembers_a_failure(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $this->ssh->answers['alpha'] = [0, $this->scanOutput()];
        $this->postJson(route('machine-users.scan', $server))->assertOk()->assertJson(['accounts' => 3]);

        $this->ssh->answers['alpha'] = [255, 'No route to host'];
        $this->postJson(route('machine-users.scan', $server))->assertStatus(422);
        $this->assertStringContainsString('No route to host', UserSync::lastScan($server)['error']);
        $this->assertCount(3, UserSync::lastScan($server)['accounts'], 'what was seen before is kept');
        $this->get(route('machine-users.index'))->assertOk()->assertSee('No route to host')->assertSee('mallory');
    }

    public function test_an_account_on_a_machine_can_be_taken_into_labman_with_its_own_keys_and_only_there(): void
    {
        $a = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $b = Server::create(['name' => 'beta', 'address' => '192.0.2.11']);
        $this->ssh->answers['alpha'] = [0, "ACCOUNT\tdeploy\t1002\t/bin/bash\tgroup\t1\t0\tno\nKEY\tdeploy\t".self::KEY."\nSCAN-DONE\n"];
        $this->post(route('machine-users.scan', $a));

        $this->post(route('machine-users.adopt', $a), ['username' => 'deploy'])->assertSessionHasNoErrors();

        $user = MachineUser::where('username', 'deploy')->firstOrFail();
        $this->assertTrue($user->sudo);
        $this->assertCount(1, $user->keys);
        $this->assertTrue(UserSync::isAssigned($user, $a));
        $this->assertFalse(UserSync::isAssigned($user, $b));
        $this->post(route('machine-users.adopt', $a), ['username' => 'ghost'])->assertSessionHasErrors('machine_users');
    }

    public function test_the_who_is_where_table_can_leave_one_machine_out_of_every_machine(): void
    {
        $a = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $b = Server::create(['name' => 'beta', 'address' => '192.0.2.11']);
        $user = MachineUserInput::save(['username' => 'carol', 'all' => true, 'keys' => [self::KEY]]);

        $this->post(route('machine-users.assign'), ['users' => [$user->id], 'machines' => [$a->id, $b->id], 'cells' => [$user->id => [$a->id => '1']]])->assertSessionHasNoErrors();

        $user = $user->fresh()->load('targets');
        $this->assertTrue(UserSync::isAssigned($user, $a));
        $this->assertFalse(UserSync::isAssigned($user, $b));
        // Saving the edit form (every machine still ticked) does not quietly undo the exception.
        MachineUserInput::save(['all' => true, 'groups' => [], 'servers' => []], $user);
        $this->assertFalse(UserSync::isAssigned($user->fresh()->load('targets'), $b));

        $this->post(route('machine-users.assign'), ['users' => [$user->id], 'machines' => [$b->id], 'cells' => [$user->id => [$b->id => '1']]]);
        $this->assertTrue(UserSync::isAssigned($user->fresh()->load('targets'), $b));
    }

    public function test_stop_managing_forgets_the_user_and_touches_no_machine(): void
    {
        Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $user = $this->alice();

        $this->post(route('machine-users.forget', $user))->assertRedirect();

        $this->assertSame(0, MachineUser::count());
        $this->assertSame([], $this->ssh->calls);
    }

    public function test_a_queued_removal_can_be_cancelled(): void
    {
        $server = Server::create(['name' => 'alpha', 'address' => '192.0.2.10']);
        $removal = MachineUserRemoval::create(['server_id' => $server->id, 'username' => 'mallory']);

        $this->from(route('machine-users.machine', $server))->delete(route('machine-users.removals.destroy', $removal))->assertRedirect(route('machine-users.machine', $server));
        $this->assertSame(0, MachineUserRemoval::count());
    }

    public function test_the_remote_script_never_removes_accounts(): void
    {
        $body = file_get_contents(resource_path('remote/users.sh'));

        $this->assertDoesNotMatchRegularExpression('/\b(userdel|deluser)\b/', $body);
        $this->assertStringContainsString('visudo', $body);
        $this->assertSame(0, ScriptRun::count());
    }
}
