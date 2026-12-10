<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Service;
use App\Scripts\ScriptRepo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TempRepo;
use Tests\TestCase;

/** Kicking off a service's update script from the service list. */
class ServiceUpdateTest extends TestCase
{
    use RefreshDatabase;

    private TempRepo $repo;

    protected function setUp(): void
    {
        parent::setUp();

        config(['labman.git.allow_local' => true]);
        $this->repo = TempRepo::create([
            'scripts/app-update/script.yml' => "name: Update the app\ndescription: Updates it.\ncategory: Apps\nshell: sh\nchanges: true\nparams:\n  APP_PATH:\n    label: Folder\n    type: string\n    default: /srv/app\n",
            'scripts/app-update/run.sh' => "echo updating \$APP_PATH\n",
            'scripts/look/script.yml' => "name: Look around\ndescription: Looks.\nshell: sh\nchanges: false\n",
            'scripts/look/run.sh' => "ls\n",
        ]);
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

    private function body(array $extra = []): array
    {
        return $extra + ['name' => 'Wiki', 'scheme' => 'http', 'path' => '/', 'expect' => '200-499'];
    }

    public function test_the_service_form_offers_scripts_that_change_things_and_stores_the_choice(): void
    {
        $server = Server::create(['name' => 'docker-1', 'address' => '192.0.2.20']);

        $this->get(route('services.create'))->assertOk()->assertSee('Update with')->assertSee('Update the app')->assertDontSee('Look around');

        $this->post('/services', $this->body(['server_id' => $server->id, 'update_script' => 'app-update', 'update_params_text' => "# comment\nAPP_PATH=/var/www/wiki\nbad name=x"]))->assertSessionHasNoErrors();

        $service = Service::where('name', 'Wiki')->first();
        $this->assertSame('app-update', $service->update_script);
        $this->assertSame(['APP_PATH' => '/var/www/wiki'], $service->update_params);
        $this->assertTrue($service->hasUpdate());

        $this->get(route('services.edit', $service))->assertSee('value="app-update" selected', false)->assertSee('APP_PATH=/var/www/wiki');

        $this->put(route('services.update', $service), $this->body(['server_id' => $server->id, 'update_script' => '']))->assertSessionHasNoErrors();
        $this->assertFalse($service->fresh()->hasUpdate());
        $this->assertNull($service->fresh()->update_params);
    }

    public function test_the_update_link_opens_the_run_form_aimed_at_the_services_server(): void
    {
        $server = Server::create(['name' => 'Docker Host', 'address' => '192.0.2.20']);
        $service = Service::create(['name' => 'Wiki', 'server_id' => $server->id, 'scheme' => 'http', 'path' => '/', 'update_script' => 'app-update', 'update_params' => ['APP_PATH' => '/var/www/wiki']]);

        $this->get('/services')->assertOk()->assertSee(route('services.run-update', $service), false);

        $this->get(route('services.run-update', $service))->assertRedirect();
        $page = $this->followingRedirects()->get(route('services.run-update', $service))->assertOk()->assertSee('Update the app')->getContent();

        $this->assertMatchesRegularExpression('#name="servers\[\]" value="'.$server->id.'"[^>]*checked#', $page);
        $this->assertStringContainsString('/var/www/wiki', $page);
        $this->assertStringContainsString('Update Wiki', $page);
        $this->assertSame(0, \App\Models\ScriptRun::count(), 'nothing is started until the run is confirmed');
    }

    public function test_a_service_without_a_server_opens_the_form_untargeted_and_says_so(): void
    {
        $service = Service::create(['name' => 'Loose', 'address' => '192.0.2.30', 'scheme' => 'http', 'path' => '/', 'update_script' => 'app-update']);

        $this->followingRedirects()->get(route('services.run-update', $service))->assertOk()->assertSee('not linked to a server');
    }

    public function test_a_service_with_no_script_is_sent_back_to_choose_one(): void
    {
        $service = Service::create(['name' => 'Plain', 'address' => '192.0.2.31', 'scheme' => 'http', 'path' => '/']);

        $this->get(route('services.run-update', $service))->assertRedirect(route('services.edit', $service))->assertSessionHasErrors('update_script');
        $this->get('/services')->assertDontSee(route('services.run-update', $service), false);
    }

    public function test_only_admins_can_use_it(): void
    {
        $service = Service::create(['name' => 'Wiki', 'address' => '192.0.2.31', 'scheme' => 'http', 'path' => '/', 'update_script' => 'app-update']);
        auth()->logout();

        $this->get(route('services.run-update', $service))->assertRedirect(route('login'));
        $this->actingAs($this->user())->get(route('services.run-update', $service))->assertForbidden();
    }
}
