<?php

namespace Tests\Feature;

use App\Coolify\Deployer;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\TrackedApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Times are stored in UTC and shown in the viewer's zone, deployments also as "how long ago". */
class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    private const COMMIT = '1111111111111111111111111111111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-19 15:00:00', 'UTC'));
    }

    private function deployedApp(): TrackedApp
    {
        $app = TrackedApp::create(['uuid' => 'app1', 'name' => 'Example app', 'repository' => 'example/app', 'branch' => 'main', 'deployed_commit' => self::COMMIT, 'latest_commit' => self::COMMIT]);
        $app->deployments()->create(['commit' => self::COMMIT, 'trigger' => 'test', 'status' => 'finished', 'started_at' => now()->subMinutes(17), 'finished_at' => now()->subMinutes(15)]);

        return $app;
    }

    public function test_a_saved_zone_is_used_for_deployment_times_with_how_long_ago(): void
    {
        $app = $this->deployedApp();
        $admin = $this->admin();
        $admin->forceFill(['timezone' => 'Asia/Tokyo'])->save();

        foreach (['/deployments', '/deployments/'.$app->id] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSee('15 minutes ago')
                ->assertSee('datetime="2026-12-19T14:45:00Z"', false)
                ->assertSee('Saturday, December 19, 2026 at 11:45 PM (UTC+09:00)')
                ->assertSee('Dec 19, 2026, 11:45 PM');
        }
    }

    public function test_without_a_saved_zone_the_browsers_is_used(): void
    {
        $app = $this->deployedApp();

        $this->actingAs($this->admin())->withUnencryptedCookie('foundation_tz', 'Europe/Paris')
            ->get('/deployments/'.$app->id)->assertSee('Dec 19, 2026, 3:45 PM');
    }

    public function test_the_deployed_time_is_that_of_the_deployed_commit(): void
    {
        $app = $this->deployedApp();
        $app->deployments()->create(['commit' => str_repeat('2', 40), 'trigger' => 'test', 'status' => 'failed', 'started_at' => now(), 'finished_at' => now()]);

        $this->assertSame('2026-12-19 14:45:00', $app->deployedAt()->toDateTimeString());

        $app->update(['deployed_commit' => null]);
        $this->assertNull($app->deployedAt());
    }

    public function test_coolify_times_with_an_offset_are_stored_in_utc(): void
    {
        $utc = (new \ReflectionMethod(Deployer::class, 'utc'))->invoke(null, '2026-12-19T16:45:00+02:00');

        $d = Deployment::create(['tracked_app_id' => $this->deployedApp()->id, 'commit' => self::COMMIT, 'trigger' => 'test', 'status' => 'finished', 'started_at' => $utc]);

        $this->assertSame('2026-12-19 14:45:00', $d->getRawOriginal('started_at') ?? $d->fresh()->getRawOriginal('started_at'));
    }

    public function test_the_zone_is_chosen_on_your_settings_page(): void
    {
        $this->admin(); // without one, everything goes to first-run setup
        $user = $this->user();

        $this->actingAs($user)->get('/account')->assertOk()->assertSee('Use my browser', false)->assertSee(route('account'));

        $this->from('/account')->put('/timezone', ['timezone' => 'America/Chicago'])->assertRedirect('/account');
        $this->assertSame('America/Chicago', $user->fresh()->timezone());
        $this->get('/account')->assertSee('Time zone saved.');

        $this->put('/timezone', ['timezone' => ''])->assertRedirect();
        $this->assertNull($user->fresh()->timezone());
        $this->put('/timezone', ['timezone' => 'Mars/Base'])->assertSessionHasErrors('timezone');
    }

    public function test_guests_have_no_settings_page(): void
    {
        $this->admin();

        $this->get('/account')->assertRedirect('/login');
    }

    public function test_the_health_tooltip_is_in_the_viewers_zone(): void
    {
        $server = Server::create(['name' => 'Box', 'address' => '192.0.2.10']);
        $server->forceFill(['monitor' => true, 'state' => 'up', 'checked_at' => now()])->save();
        $admin = $this->admin();
        $admin->forceFill(['timezone' => 'Asia/Tokyo'])->save();

        $title = 'Checked Sunday, December 20, 2026 at 12:00 AM (UTC+09:00)';
        $this->actingAs($admin)->get('/servers')->assertSee($title);
        $this->getJson('/status')->assertJsonPath('servers.0.checked_title', $title)->assertJsonPath('servers.0.checked_at', '2026-12-19T15:00:00+00:00');
    }

    public function test_the_time_scripts_are_allowed_by_the_security_policy(): void
    {
        $response = $this->actingAs($this->admin())->get('/account');

        preg_match("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m);
        $html = (string) $response->getContent();
        $this->assertMatchesRegularExpression('/<script data-navigate-once\s+nonce="'.$m[1].'"/', $html);
        $this->assertStringContainsString('FoundationTime.start();', $html);
    }

    public function test_the_zone_search_box_script_is_allowed_and_searching_is_not_unsaved_input(): void
    {
        $response = $this->actingAs($this->admin())->get('/account');

        preg_match("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m);
        $html = (string) $response->getContent();
        $this->assertMatchesRegularExpression('/<script\s+nonce="'.$m[1].'"\s*>\s*\(function \(\) \{\s*var search /', $html);
        $this->assertMatchesRegularExpression('/<input[^>]+data-timezone-search data-unsaved-ignore/', $html);
    }
}
