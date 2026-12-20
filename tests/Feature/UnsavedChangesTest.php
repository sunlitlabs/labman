<?php

namespace Tests\Feature;

use App\Npm\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeNpm;
use Tests\TestCase;

class UnsavedChangesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_guard_script_is_allowed_by_the_content_security_policy(): void
    {
        $response = $this->actingAs($this->admin())->get(route('servers.create'))->assertOk();

        preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m, 'The CSP allows no nonce.');
        $response->assertSee('<script data-navigate-once nonce="'.$m[1].'">', false)
            ->assertSee('id="foundation-unsaved-dialog"', false);
    }

    public function test_forms_that_can_lose_input_are_guarded(): void
    {
        $this->actingAs($this->admin());

        foreach (['servers.create', 'services.create', 'links.create', 'zones.create', 'users.create', 'vault.create', 'settings.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('<form x-unsaved', false);
        }
    }

    public function test_the_time_zone_form_on_the_account_page_is_guarded(): void
    {
        $this->actingAs($this->admin())->get(route('account'))->assertOk()
            ->assertSee('action="'.route('foundation.timezone.update').'" x-data x-unsaved', false)
            ->assertSee('id="foundation-unsaved-dialog"', false);
    }

    public function test_the_keep_npm_up_to_date_form_is_guarded(): void
    {
        FakeNpm::install();
        Connection::save(FakeNpm::URL, 'npm@example.com', 'npm-secret', true);

        $this->actingAs($this->admin())->get(route('npm.index'))->assertOk()
            ->assertSee('<form x-unsaved class="formcard" method="POST" action="'.route('npm.auto').'"', false);
    }

    public function test_the_icon_search_box_is_not_counted_as_input(): void
    {
        $this->actingAs($this->admin())->get(route('services.create'))->assertOk()
            ->assertSee('data-search data-unsaved-ignore>', false);
    }

    public function test_cancel_discards_without_asking(): void
    {
        $this->actingAs($this->admin())->get(route('servers.create'))->assertSee('data-unsaved-discard', false);
    }
}
