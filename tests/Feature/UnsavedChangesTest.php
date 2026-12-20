<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Npm\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Tests\Support\FakeNpm;
use Tests\TestCase;

/** Every form that can lose typed or chosen input asks before it is left (README "Unsaved changes"). */
class UnsavedChangesTest extends TestCase
{
    use RefreshDatabase;

    /** Forms with visible fields that lose nothing: filters, sign-in, a tick that only confirms, a selection for a bulk action. */
    private const UNGUARDED = [
        'auth/login.blade.php' => ["route('login.store')"],
        'deployments/index.blade.php' => ["route('deployments.update-many')"],
        'deployments/show.blade.php' => ["route('deployments.deploy'", "route('deployments.destroy'"],
        'machine-users/machine.blade.php' => ["route('machine-users.apply'"],
        'npm/wizard.blade.php' => ["route('npm.wizard')"],
        'scripts/access.blade.php' => ["route('scripts.key')"],
        'scripts/confirm.blade.php' => ["route('scripts.run.start'"],
        'scripts/history.blade.php' => ["route('runs.index')"],
        'scripts/run-show.blade.php' => ["route('machine-users.apply'"],
        'services/form.blade.php' => ["route('services.destroy'"],
        'settings/data.blade.php' => ["route('settings.export')"],
    ];

    public function test_the_guard_is_on_the_page_once_and_the_csp_lets_it_run(): void
    {
        $response = $this->actingAs($this->admin())->get('/account')->assertOk();
        $html = $response->getContent();

        preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);
        $this->assertNotEmpty($nonce);
        $this->assertMatchesRegularExpression('/<script data-navigate-once\s+nonce="'.$nonce[1].'"\s*>\s*\(function \(\) \{\s*if \(window\.FoundationUnsaved\)/', $html);
        $this->assertSame($nonce[1], Vite::cspNonce());
        $this->assertSame(1, substr_count($html, 'id="foundation-unsaved-dialog"'));
        $this->assertStringContainsString('x-data x-unsaved', $html);
    }

    public function test_the_dialog_stylesheet_is_served_from_labman(): void
    {
        $html = $this->actingAs($this->admin())->get('/account')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~href="(/foundation/unsaved\.css\?v=\w+)"~', $html, $href));
        $this->get($href[1])->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
    }

    public function test_forms_are_guarded(): void
    {
        $admin = $this->admin();
        $server = Server::create(['name' => 'nas', 'address' => '192.0.2.10']);

        foreach (['/settings', '/settings/access', '/settings/data', '/servers/create', '/servers/'.$server->id.'/edit', '/services/create', '/vault/create', '/links/create', '/users/create', '/zones/create'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('x-unsaved', false);
        }
    }

    public function test_cancel_discards_without_asking(): void
    {
        $this->actingAs($this->admin())->get('/servers/create')->assertSee('data-unsaved-discard', false);
    }

    public function test_no_form_with_fields_is_left_unguarded(): void
    {
        $missing = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $view = str_replace('\\', '/', $file->getRelativePathname());
            $source = $file->getContents();

            // The server users ticks sit outside their form, so a wrapper is guarded instead (checked below).
            preg_match_all('~<form\b(.*?)</form>~s', $source, $forms);

            foreach ($forms[0] as $form) {
                $visible = preg_match('~<(select|textarea)\b|<input(?![^>]*type="hidden")|@include\(\'partials\.(listedit|credential-select|alternates|iconpick)\'|npm\._items~', $form);
                $tag = strtok($form, "\n");

                if (! $visible || str_contains($tag, 'x-unsaved') || collect(self::UNGUARDED[$view] ?? [])->contains(fn ($m) => str_contains($tag, $m))) {
                    continue;
                }
                $missing[] = $view.': '.trim($tag);
            }
        }

        $this->assertSame([], $missing);
        $this->assertStringContainsString('<div x-data x-unsaved="assignments">', File::get(resource_path('views/machine-users/index.blade.php')));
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
            ->assertSee('action="'.route('npm.auto').'" x-data x-unsaved', false);
    }

    public function test_the_icon_search_box_is_not_counted_as_input(): void
    {
        $this->actingAs($this->admin())->get(route('services.create'))->assertOk()
            ->assertSee('data-search data-unsaved-ignore>', false);
    }
}
