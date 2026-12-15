<?php

namespace App\Http\Controllers;

use App\Domain\ServiceInput;
use App\Http\Requests\ServiceRequest;
use App\Models\Server;
use App\Models\Service;
use App\Models\TrackedApp;
use App\Coolify\Discovery;
use App\Support\Access;
use App\Npm\ServiceHosts;
use App\Monitoring\Diagnoser;
use App\Monitoring\StatusView;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index()
    {
        $services = Service::query()->with(Access::isAdmin(auth()->user()) ? ['server', 'trackedApps'] : ['server'])->orderBy('group')->orderBy('name')->get();

        return view('services.index', [
            'services' => $services,
            'grouped' => $services->groupBy(fn (Service $s) => $s->group ?: ''),
            'summary' => StatusView::summary($services),
        ]);
    }

    public function create()
    {
        return view('services.form', [
            'service' => new Service(['scheme' => 'http', 'path' => '/', 'expect' => '200-499', 'verify_tls' => true, 'public_check' => true, 'monitor' => true, 'check_tcp' => true]),
            'servers' => Server::orderBy('name')->get(['id', 'name', 'address', 'zone_id']),
            'scripts' => $this->updateScripts(),
        ]);
    }

    /** The scripts that could update a service: the ones that change things. @return array<string, string> key => name */
    private function updateScripts(): array
    {
        \App\Scripts\ScriptRepo::refresh();
        return collect(\App\Scripts\ScriptRepo::catalog()['scripts'])->filter(fn ($s) => $s->changes)->map(fn ($s) => $s->name)->all();
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        Service::create($request->payload());

        return redirect()->route('services.index')->with('status', 'Service added. Its health appears after the next check round.');
    }

    /** Start this service's update script: opens the run form aimed at its server with its values filled in, to be reviewed and confirmed like any run. */
    public function runUpdate(Service $service): RedirectResponse
    {
        if (! $service->hasUpdate()) {
            return redirect()->route('services.edit', $service)->withErrors(['update_script' => 'Choose which script updates this service first.']);
        }
        \App\Scripts\ScriptRepo::refresh();
        if (\App\Scripts\ScriptRepo::find($service->update_script) === null) {
            return redirect()->route('services.edit', $service)->withErrors(['update_script' => "The script '{$service->update_script}' is not in the scripts repository (pulled yet?). Choose another or check the Scripts page."]);
        }

        $query = ['key' => $service->update_script, 'note' => 'Update '.$service->name, 'param' => (array) $service->update_params];
        if ($service->server) {
            $query['servers'] = [$service->server->id];
        }

        return redirect()->route('scripts.run', $query)->with('status', $service->server ? null : 'This service is not linked to a server, so choose where the update runs.');
    }

    public function edit(Service $service)
    {
        return view('services.form', [
            'service' => $service,
            'hosts' => ServiceHosts::of($service),
            'apps' => TrackedApp::query()->with('services')->orderBy('name')->get(),
            'servers' => Server::orderBy('name')->get(['id', 'name', 'address', 'zone_id']),
            'scripts' => $this->updateScripts(),
        ]);
    }

    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $service->update($request->payload());

        return redirect()->route('services.index')->with('status', 'Service updated.');
    }

    /** Say which tracked Coolify app deploys this service. */
    public function deployment(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['app_id' => ['nullable', 'integer', 'exists:tracked_apps,id']]);
        $chosen = TrackedApp::find($data['app_id'] ?? null);

        // One choice on this page: untie the other tracked apps, leave links to other Coolify resources alone.
        foreach ($service->trackedApps()->get() as $app) {
            if ($app->id !== $chosen?->id) {
                Discovery::assign($app->uuid, null);
            }
        }
        if ($chosen !== null) {
            Discovery::assign($chosen->uuid, $service);
        }

        return redirect()->route('services.edit', $service)->with('status', $chosen ? "{$chosen->name} now deploys {$service->name}." : "{$service->name} is not tied to a deployment.");
    }

    /** Probe the service several ways and show what would make its health check pass. */
    public function diagnose(Service $service)
    {
        @set_time_limit(120);
        $service->load('server');

        return view('services.diagnose', [
            'service' => $service,
            'result' => (new Diagnoser)->run($service, Settings::timeout()),
        ]);
    }

    /** Save the recommended settings (re-validated like any other edit). */
    public function applyDiagnosis(Request $request, Service $service): RedirectResponse
    {
        $allowed = array_flip(['scheme', 'port', 'health_path', 'expect', 'check_tcp']);
        $changes = array_intersect_key((array) $request->input('changes', []), $allowed);

        if ($changes === []) {
            return redirect()->route('services.edit', $service)->with('status', 'Nothing to change.');
        }

        $service->update(ServiceInput::validate($changes, $service));

        return redirect()->route('services.edit', $service)->with('status', 'Health check settings updated. The result appears after the next check round.');
    }

    public function destroy(Request $request, Service $service): RedirectResponse
    {
        $hosts = ServiceHosts::of($service);
        $service->delete();

        if ($hosts === []) {
            return redirect()->route('services.index')->with('status', 'Service deleted.');
        }
        if (! $request->boolean('delete_hosts')) {
            return redirect()->route('services.index')->with('status', 'Service deleted. Its proxy host stays in NPM: you can delete it from Network > Proxies > Preview push.');
        }

        @set_time_limit(120);
        $done = ServiceHosts::remove($hosts);
        $back = redirect()->route('services.index')->with('status', 'Service deleted.'.($done['deleted'] ? ' Deleted from NPM: '.implode(', ', $done['deleted']).'.' : ''));

        return $done['left'] ? $back->withErrors(['npm' => 'Still in NPM: '.implode('; ', $done['left']).'.']) : $back;
    }
}
