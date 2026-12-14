<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Tests\TestCase;

/** Invitations and sign-up modes, as LabMan shows and uses them. */
class InvitationsTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(string $email = 'new@example.com')
    {
        return $this->post('/register', ['name' => 'New', 'email' => $email, 'password' => 'password-123', 'password_confirmation' => 'password-123']);
    }

    public function test_an_invited_person_gets_in_while_sign_up_is_closed(): void
    {
        $admin = $this->admin();
        Settings::set(['registration_mode' => 'closed']);
        $this->get('/register')->assertNotFound();

        $this->actingAs($admin)->get('/settings/invitations')->assertOk()->assertSee('Make invitation');
        $this->actingAs($admin)->post('/settings/invitations', ['name' => 'Sam'])->assertRedirect();
        $invitation = Invitation::query()->sole();
        $this->actingAs($admin)->get('/settings/invitations')->assertOk()->assertSee($invitation->url())->assertSee('Withdraw');

        auth()->logout();
        $this->get($invitation->url())->assertRedirect();
        $this->get('/register')->assertOk()->assertSee('invited you');
        $this->signUp()->assertRedirect();

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame('active', $user->status);
        $this->assertFalse($user->isAdmin());
        $this->assertSame('accepted', $invitation->fresh()->status());
    }

    public function test_invite_only_refuses_everyone_without_an_invitation(): void
    {
        $this->admin();
        Settings::set(['registration_mode' => 'invite']);

        $this->signUp()->assertNotFound();
        $this->assertSame(1, User::count());
    }

    public function test_a_sign_up_waiting_for_approval_is_not_signed_in(): void
    {
        $this->admin();
        Settings::set(['registration_mode' => 'approval']);

        $this->signUp()->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame('pending', User::query()->where('email', 'new@example.com')->sole()->status);
    }

    public function test_members_invite_only_when_the_admin_allows_it(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $this->actingAs($user)->get('/invitations')->assertNotFound();
        $this->actingAs($user)->get('/settings/invitations')->assertForbidden();

        $this->actingAs($admin)->put('/settings', ['section' => 'access', 'registration_mode' => 'invite', 'inviters' => 'members', 'invite_limit' => 1,
            'visibility' => ['services' => 'users', 'servers' => 'users', 'settings' => 'admins', 'users' => 'admins']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($user)->get('/invitations')->assertOk()->assertSee('Invite someone')->assertSee('1 left');
        $this->actingAs($user)->get('/links')->assertSee(route('foundation.invitations'));
        $this->actingAs($user)->post('/invitations', ['name' => 'Kim'])->assertRedirect();
        $this->actingAs($user)->get('/invitations')->assertOk()->assertSee('Kim')->assertSee('used all of your invitations');
    }
}
