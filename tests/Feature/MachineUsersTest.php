<?php

namespace Tests\Feature;

use App\Machine\MachineUserInput;
use App\Machine\UserSync;
use App\Models\MachineUser;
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

    public function test_the_remote_script_never_removes_accounts(): void
    {
        $body = file_get_contents(resource_path('remote/users.sh'));

        $this->assertDoesNotMatchRegularExpression('/\b(userdel|deluser)\b/', $body);
        $this->assertStringContainsString('visudo', $body);
        $this->assertSame(0, ScriptRun::count());
    }
}
