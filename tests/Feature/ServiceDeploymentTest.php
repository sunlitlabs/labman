<?php

namespace Tests\Feature;

use App\Models\CoolifyLink;
use App\Models\Service;
use App\Models\TrackedApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A service and the Coolify app that deploys it: linked from either side, and shown wherever the service is. */
class ServiceDeploymentTest extends TestCase
{
    use RefreshDatabase;

    private Service $wiki;

    private TrackedApp $app_;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wiki = Service::create(['name' => 'Wiki', 'address' => '192.0.2.10', 'domain' => 'wiki.example.com', 'scheme' => 'http', 'path' => '/']);
        $this->app_ = TrackedApp::create(['uuid' => 'app-1', 'name' => 'wiki-app', 'repository' => 'example-org/wiki', 'branch' => 'main',
            'deployed_commit' => str_repeat('a', 40), 'latest_commit' => str_repeat('b', 40), 'waiting' => 2]);
    }

    public function test_either_page_links_and_unlinks_a_service_and_its_app(): void
    {
        $this->actingAs($this->admin());

        $this->put("/services/{$this->wiki->id}/deployment", ['app_id' => $this->app_->id])->assertRedirect(route('services.edit', $this->wiki));
        $this->assertSame(['wiki-app'], $this->wiki->trackedApps()->pluck('name')->all());
        $this->assertSame(['Wiki'], $this->app_->services()->pluck('name')->all());

        $this->put("/deployments/{$this->app_->id}/service", ['service_id' => null])->assertRedirect(route('deployments.show', $this->app_));
        $this->assertSame(0, CoolifyLink::count());

        $this->put("/deployments/{$this->app_->id}/service", ['service_id' => $this->wiki->id]);
        $this->assertSame(1, $this->wiki->trackedApps()->count());
    }

    public function test_choosing_an_app_leaves_links_to_other_coolify_resources_alone(): void
    {
        CoolifyLink::create(['uuid' => 'database-1', 'kind' => 'database', 'service_id' => $this->wiki->id]);
        $this->actingAs($this->admin());

        $this->put("/services/{$this->wiki->id}/deployment", ['app_id' => $this->app_->id]);
        $this->put("/services/{$this->wiki->id}/deployment", ['app_id' => '']);

        $this->assertSame(['database-1'], CoolifyLink::pluck('uuid')->all());
    }

    public function test_the_deployment_shows_with_the_service_to_administrators_only(): void
    {
        CoolifyLink::create(['uuid' => 'app-1', 'kind' => 'application', 'service_id' => $this->wiki->id]);
        $page = route('deployments.show', $this->app_);

        foreach (['/services', '/', "/services/{$this->wiki->id}/edit"] as $uri) {
            $this->actingAs($this->admin())->get($uri)->assertOk()->assertSee('2 to deploy')->assertSee($page, false);
        }
        $this->actingAs($this->admin())->get('/deployments')->assertOk()->assertSee(route('services.edit', $this->wiki), false);

        $viewer = $this->user();
        foreach (['/services', '/'] as $uri) {
            $this->actingAs($viewer)->get($uri)->assertOk()->assertDontSee('2 to deploy')->assertDontSee($page, false);
        }
        $this->actingAs($viewer)->put("/services/{$this->wiki->id}/deployment", ['app_id' => ''])->assertForbidden();
        $this->actingAs($viewer)->put("/deployments/{$this->app_->id}/service", ['service_id' => ''])->assertForbidden();
    }
}
