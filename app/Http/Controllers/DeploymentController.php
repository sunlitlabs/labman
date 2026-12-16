<?php

namespace App\Http\Controllers;

use App\Coolify\Connection;
use App\Coolify\CoolifyClient;
use App\Coolify\CoolifyException;
use App\Coolify\Deployer;
use App\Coolify\Discovery;
use App\Models\Server;
use App\Models\Service;
use App\Models\TrackedApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: the Coolify connection, the apps LabMan deploys, and what Coolify is running. */
class DeploymentController extends Controller
{
    public function index()
    {
        return view('deployments.index', [
            'connected' => Connection::exists(), 'apps' => TrackedApp::query()->with('services')->orderBy('name')->get(),
        ]);
    }

    /** What every tracked app is doing, for pages that follow along. */
    public function status(): JsonResponse
    {
        $apps = TrackedApp::query()->orderBy('name')->get()->map(function (TrackedApp $app) {
            Deployer::watch($app);
            $running = $app->running();

            return [
                'id' => $app->id, 'state' => $app->state(), ...$app->badge(),
                'running' => $running ? [
                    'status' => $running->status, 'commit' => substr($running->commit, 0, 8), 'url' => $running->url,
                    'seconds' => $running->started_at ? (int) abs(now()->diffInSeconds($running->started_at)) : 0,
                ] : null,
            ];
        });

        return response()->json(['apps' => $apps->values()]);
    }

    public function create()
    {
        $choices = [];
        $error = null;
        $matches = [];
        try {
            $tracked = TrackedApp::query()->pluck('uuid')->all();
            $applications = app(CoolifyClient::class)->list('applications');
            $matches = Discovery::serviceMatches($applications);
            foreach ($applications as $a) {
                $repo = Deployer::repository((string) ($a['git_repository'] ?? ''));
                if ($repo !== null && ! in_array($a['uuid'] ?? '', $tracked, true)) {
                    $choices[] = ['uuid' => (string) $a['uuid'], 'name' => (string) ($a['name'] ?? $repo), 'repository' => $repo, 'branch' => (string) ($a['git_branch'] ?? 'main')];
                }
            }
        } catch (CoolifyException $e) {
            $error = $e->getMessage();
        }

        return view('deployments.create', ['choices' => $choices, 'problem' => $error, 'matches' => $matches,
            'services' => Service::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $picked = array_filter((array) $request->input('apps', []));
        if ($picked === []) {
            return back()->withErrors(['deploy' => 'Tick at least one application.']);
        }
        $names = (array) $request->input('name', []);
        $repos = (array) $request->input('repository', []);
        $branches = (array) $request->input('branch', []);
        $links = (array) $request->input('service', []);
        $done = 0;
        $tied = 0;
        try {
            foreach ($picked as $uuid) {
                Deployer::track((string) $uuid, (string) ($names[$uuid] ?? ''), (string) ($repos[$uuid] ?? ''), (string) ($branches[$uuid] ?? ''));
                $done++;
                if ($service = Service::find((int) ($links[$uuid] ?? 0))) {
                    Discovery::assign((string) $uuid, $service);
                    $tied++;
                }
            }
        } catch (CoolifyException $e) {
            return redirect()->route('deployments.index')->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('deployments.index')->with('status', "Tracking {$done} app(s) in manual mode, {$tied} linked to a service. Nothing was deployed.");
    }

    public function show(TrackedApp $app)
    {
        return view('deployments.show', [
            'app' => $app->load('services.server'), 'history' => $app->deployments()->limit(50)->get(),
            'services' => Service::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Say which service this app deploys. */
    public function service(Request $request, TrackedApp $app): RedirectResponse
    {
        $data = $request->validate(['service_id' => ['nullable', 'integer', 'exists:services,id']]);
        $service = Service::find($data['service_id'] ?? null);
        Discovery::assign($app->uuid, $service);

        return redirect()->route('deployments.show', $app)->with('status', $service ? "{$app->name} now deploys {$service->name}." : "{$app->name} is not linked to a service.");
    }

    public function check(TrackedApp $app): RedirectResponse
    {
        $app->update(['etag' => null]);
        Deployer::check($app);

        return redirect()->route('deployments.show', $app);
    }

    public function update(Request $request, TrackedApp $app): RedirectResponse
    {
        try {
            Deployer::change($app, $request->input('mode'), $request->filled('branch') ? (string) $request->input('branch') : null, $request->boolean('confirm'));
        } catch (CoolifyException $e) {
            return redirect()->route('deployments.show', $app)->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('deployments.show', $app)->with('status', 'Saved.');
    }

    public function deploy(Request $request, TrackedApp $app): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm to deploy.']);
        try {
            Deployer::deploy($app, (string) $request->user()->name);
        } catch (CoolifyException $e) {
            return redirect()->route('deployments.show', $app)->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('deployments.show', $app)->with('status', 'Deployment started.');
    }

    /**
     * Update apps from the list: one (`only`), the ticked ones (`apps`) or every app with something waiting (`all`).
     * Each app is asked separately, so one that cannot be deployed does not stop the others.
     */
    public function deployMany(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm to deploy.']);
        $query = TrackedApp::query()->orderBy('name');
        if ($request->boolean('all')) {
            $query->behind();
        } elseif ($request->filled('only')) {
            $query->whereKey((int) $request->input('only'));
        } else {
            $ids = array_filter(array_map('intval', (array) $request->input('apps', [])));
            if ($ids === []) {
                return back()->withErrors(['deploy' => 'Tick at least one app to update.']);
            }
            $query->whereKey($ids);
        }

        $started = [];
        $problems = [];
        foreach ($query->get() as $app) {
            try {
                Deployer::deploy($app, (string) $request->user()->name);
                $started[] = $app->name;
            } catch (CoolifyException $e) {
                $problems[] = "{$app->name}: {$e->getMessage()}";
            }
        }

        $redirect = redirect()->route('deployments.index');
        if ($problems !== []) {
            $redirect = $redirect->withErrors(['deploy' => implode(' ', $problems)]);
        }

        return $started === [] && $problems === []
            ? $redirect->with('status', 'Nothing is waiting to be updated.')
            : ($started === [] ? $redirect : $redirect->with('status', 'Updating '.implode(', ', $started).'. Progress shows here as it happens.'));
    }

    public function destroy(TrackedApp $app): RedirectResponse
    {
        $app->delete();

        return redirect()->route('deployments.index')->with('status', 'No longer tracked. Coolify was not changed.');
    }

    // ----- what Coolify is running

    public function resources()
    {
        $resources = [];
        $error = null;
        try {
            $resources = Connection::exists() ? Discovery::resources() : [];
        } catch (CoolifyException $e) {
            $error = $e->getMessage();
        }

        return view('deployments.resources', [
            'resources' => $resources, 'problem' => $error, 'connected' => Connection::exists(),
            'servers' => Server::query()->orderBy('name')->get(), 'services' => Service::query()->orderBy('name')->get(),
        ]);
    }

    public function resource(Request $request, string $uuid): RedirectResponse
    {
        try {
            $item = Discovery::find($uuid);
            $action = (string) $request->input('action');
            if ($action === 'ignore' || $action === 'unignore') {
                Discovery::ignore($uuid, $item['kind'], $action === 'ignore');
                $done = $action === 'ignore' ? 'Ignored.' : 'Back in the list.';
            } elseif ($action === 'link') {
                $service = Service::find((int) $request->input('service_id'));
                if ($service === null) {
                    return back()->withErrors(['deploy' => 'Choose the service to link.']);
                }
                Discovery::link($uuid, $item['kind'], $service);
                $done = "Linked to {$service->name}.";
            } else {
                $service = Discovery::createService($uuid, $item['kind'], $request->only(['name', 'server_id', 'port', 'scheme', 'health_path', 'domain']));
                $done = "Added {$service->name} to LabMan.";
            }
        } catch (CoolifyException $e) {
            return back()->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('coolify.resources')->with('status', $done);
    }

    // ----- connection

    public function connection()
    {
        return view('deployments.connection', [
            'url' => Connection::url(), 'tokenId' => Connection::tokenId(), 'githubId' => Connection::githubId(),
            'verifyTls' => Connection::verifyTls(), 'interval' => Connection::interval(),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $request->validate(['url' => ['required', 'string', 'max:300'], 'token' => ['nullable', 'string', 'max:500'], 'github_token' => ['nullable', 'string', 'max:500'], 'interval' => ['nullable', 'integer', 'between:5,3600'], 'token_credential_id' => ['nullable', 'integer'], 'github_credential_id' => ['nullable', 'integer']]);
        try {
            Connection::save((string) $request->input('url'), $request->input('token'), $request->input('github_token'), $request->boolean('verify_tls'), (int) ($request->input('interval') ?: 10), \App\Support\Vault::find($request->input('token_credential_id')), \App\Support\Vault::find($request->input('github_credential_id')));
        } catch (CoolifyException $e) {
            return redirect()->route('coolify.connection')->withErrors(['deploy' => $e->getMessage()])->withInput($request->except(['token', 'github_token']));
        }

        return $this->test();
    }

    public function test(): RedirectResponse
    {
        try {
            $version = app(CoolifyClient::class)->version();
            app(CoolifyClient::class)->list('applications');
        } catch (CoolifyException $e) {
            return redirect()->route('coolify.connection')->withErrors(['deploy' => $e->getMessage()]);
        }

        return redirect()->route('coolify.connection')->with('status', 'Connected to Coolify '.mb_substr($version, 0, 30).'.');
    }

    public function disconnect(): RedirectResponse
    {
        Connection::forget();

        return redirect()->route('coolify.connection')->with('status', 'Disconnected. The tracked apps are kept but no longer checked.');
    }
}
