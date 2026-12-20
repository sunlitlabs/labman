<?php

use App\Http\Controllers\DeploymentController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiAccessController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\AdguardController;
use App\Http\Controllers\DnsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IconController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\MachineUserController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MirrorController;
use App\Http\Controllers\NodeController;
use App\Http\Controllers\NpmController;
use App\Http\Controllers\ScriptRunController;
use App\Http\Controllers\ScriptsController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ZoneController;
use App\Http\Controllers\ZoneWizardController;
use Illuminate\Support\Facades\Route;
use Sunlit\Foundation\Http\Controllers\InvitationsController;

// First-run wizard (the RedirectToSetup middleware gates it).
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'store'])->name('setup.store');

Route::get('/', HomeController::class)->name('home');

// Authentication
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store')->middleware('throttle:10,1');

// Makes the site installable as an app.
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

// Cached service icons (see App\Icons\Icons).
Route::get('/icons/{slug}', [IconController::class, 'show'])->where('slug', '[a-z0-9][a-z0-9._-]{0,79}')->name('icons.show');

// Live health for the pages (visibility enforced inside the controller, per section).
Route::get('/status', StatusController::class)->name('status');

// Read screens: visibility is configurable per screen.
Route::get('/services', [ServiceController::class, 'index'])->name('services.index')->middleware('screen:services');
Route::get('/servers', [ServerController::class, 'index'])->name('servers.index')->middleware('screen:servers');
Route::get('/links', [LinkController::class, 'index'])->name('links.index');
Route::get('/admin', [AdminController::class, 'index'])->name('admin.index')->middleware('admin.area');
Route::get('/settings', [SettingsController::class, 'general'])->name('settings.index')->middleware('screen:settings');
Route::get('/settings/access', [SettingsController::class, 'access'])->name('settings.access')->middleware('screen:settings');
Route::get('/users', [UserController::class, 'index'])->name('users.index')->middleware('screen:users');

// Each person's own AI access (personal tokens). Invitations of one's own are the package's /invitations.
Route::middleware('auth')->group(function () {
    Route::view('/account', 'account')->name('account');
    Route::get('/ai', [AiAccessController::class, 'mine'])->name('ai.index');
    Route::post('/ai/tokens', [AiAccessController::class, 'storeToken'])->middleware('throttle:20,1')->name('ai.tokens.store');
    Route::delete('/ai/tokens/{token}', [AiAccessController::class, 'destroyToken'])->whereNumber('token')->name('ai.tokens.destroy');
});

// Everything that changes data is admin-only, regardless of visibility.
Route::middleware('admin')->group(function () {
    Route::resource('vault', \App\Http\Controllers\VaultController::class)->except(['show'])->parameters(['vault' => 'credential']);

    Route::get('/deployments', [DeploymentController::class, 'index'])->name('deployments.index');
    Route::get('/deployments/status', [DeploymentController::class, 'status'])->name('deployments.status');
    Route::get('/deployments/track', [DeploymentController::class, 'create'])->name('deployments.create');
    Route::post('/deployments', [DeploymentController::class, 'store'])->name('deployments.store');
    Route::post('/deployments/update', [DeploymentController::class, 'deployMany'])->name('deployments.update-many');
    Route::get('/deployments/{app}', [DeploymentController::class, 'show'])->whereNumber('app')->name('deployments.show');
    Route::put('/deployments/{app}', [DeploymentController::class, 'update'])->whereNumber('app')->name('deployments.update');
    Route::delete('/deployments/{app}', [DeploymentController::class, 'destroy'])->whereNumber('app')->name('deployments.destroy');
    Route::post('/deployments/{app}/check', [DeploymentController::class, 'check'])->whereNumber('app')->name('deployments.check');
    Route::put('/deployments/{app}/service', [DeploymentController::class, 'service'])->whereNumber('app')->name('deployments.service');
    Route::post('/deployments/{app}/deploy', [DeploymentController::class, 'deploy'])->whereNumber('app')->name('deployments.deploy');
    Route::get('/coolify/resources', [DeploymentController::class, 'resources'])->name('coolify.resources');
    Route::post('/coolify/resources/{uuid}', [DeploymentController::class, 'resource'])->where('uuid', '[A-Za-z0-9_-]+')->name('coolify.resource');
    Route::get('/coolify/connection', [DeploymentController::class, 'connection'])->name('coolify.connection');
    Route::post('/coolify/connection', [DeploymentController::class, 'connect'])->name('coolify.connect');
    Route::post('/coolify/connection/test', [DeploymentController::class, 'test'])->name('coolify.test');
    Route::delete('/coolify/connection', [DeploymentController::class, 'disconnect'])->name('coolify.disconnect');
    Route::get('/icon-search', [IconController::class, 'search'])->name('icons.search');
    Route::put('/services/{service}/deployment', [ServiceController::class, 'deployment'])->name('services.deployment');
    Route::get('/services/{service}/diagnose', [ServiceController::class, 'diagnose'])->name('services.diagnose');
    Route::get('/services/{service}/update', [ServiceController::class, 'runUpdate'])->name('services.run-update');
    Route::post('/services/{service}/diagnose', [ServiceController::class, 'applyDiagnosis'])->name('services.diagnose.apply');
    Route::resource('services', ServiceController::class)->except(['index', 'show']);
    Route::resource('servers', ServerController::class)->except(['index', 'show']);
    Route::resource('links', LinkController::class)->except(['index', 'show']);
    Route::get('/zones/setup', [ZoneWizardController::class, 'show'])->name('zones.wizard');
    Route::post('/zones/setup/{step}', [ZoneWizardController::class, 'save'])->name('zones.wizard.save');
    Route::post('/zones/refresh', [ZoneController::class, 'refresh'])->name('zones.refresh');
    Route::post('/zones/assign', [ZoneController::class, 'assign'])->name('zones.assign');
    Route::post('/zones/{zone}/refresh', [ZoneController::class, 'refresh'])->name('zones.refresh.one');
    Route::resource('zones', ZoneController::class);
    Route::resource('users', UserController::class)->except(['index', 'show', 'destroy']);
    Route::post('/users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');


    Route::post('/notices/{notice}/dismiss', [NoticeController::class, 'dismiss'])->name('notices.dismiss');

    Route::get('/scripts', [ScriptsController::class, 'index'])->name('scripts.index');
    Route::post('/scripts/connection', [ScriptsController::class, 'connect'])->name('scripts.connect');
    Route::delete('/scripts/connection', [ScriptsController::class, 'disconnect'])->name('scripts.disconnect');
    Route::post('/scripts/pull', [ScriptsController::class, 'pull'])->name('scripts.pull');
    Route::get('/machines/access', [ScriptsController::class, 'access'])->name('machines.access');
    Route::post('/scripts/check/{server}', [ScriptsController::class, 'checkOne'])->whereNumber('server')->name('scripts.check.one');
    Route::post('/scripts/key', [ScriptsController::class, 'generateKey'])->name('scripts.key');
    Route::get('/scripts/{key}/run', [ScriptRunController::class, 'form'])->name('scripts.run');
    Route::post('/scripts/{key}/confirm', [ScriptRunController::class, 'confirm'])->name('scripts.run.confirm');
    Route::post('/scripts/{key}/run', [ScriptRunController::class, 'start'])->name('scripts.run.start');
    Route::get('/runs', [ScriptRunController::class, 'index'])->name('runs.index');
    Route::get('/runs/{run}', [ScriptRunController::class, 'show'])->whereNumber('run')->name('runs.show');
    Route::get('/runs/{run}/status', [ScriptRunController::class, 'status'])->whereNumber('run')->name('runs.status');
    Route::post('/runs/{run}/stop', [ScriptRunController::class, 'stop'])->whereNumber('run')->name('runs.stop');

    Route::get('/machine-users', [MachineUserController::class, 'index'])->name('machine-users.index');
    Route::get('/machine-users/create', [MachineUserController::class, 'create'])->name('machine-users.create');
    Route::post('/machine-users', [MachineUserController::class, 'store'])->name('machine-users.store');
    Route::get('/machine-users/on/{server}', [MachineUserController::class, 'machine'])->whereNumber('server')->name('machine-users.machine');
    Route::post('/machine-users/on/{server}/scan', [MachineUserController::class, 'scan'])->whereNumber('server')->name('machine-users.scan');
    Route::post('/machine-users/on/{server}/removals', [MachineUserController::class, 'queueRemovals'])->whereNumber('server')->name('machine-users.removals.store');
    Route::delete('/machine-users/removals/{removal}', [MachineUserController::class, 'cancelRemoval'])->whereNumber('removal')->name('machine-users.removals.destroy');
    Route::post('/machine-users/assignments', [MachineUserController::class, 'assign'])->name('machine-users.assign');
    Route::post('/machine-users/on/{server}/adopt', [MachineUserController::class, 'adopt'])->whereNumber('server')->name('machine-users.adopt');
    Route::post('/machine-users/{machineUser}/forget', [MachineUserController::class, 'forget'])->name('machine-users.forget');
    Route::post('/machine-users/preview',[MachineUserController::class, 'preview'])->name('machine-users.preview');
    Route::post('/machine-users/apply/{run}', [MachineUserController::class, 'apply'])->whereNumber('run')->name('machine-users.apply');
    Route::get('/machine-users/{machineUser}/edit', [MachineUserController::class, 'edit'])->name('machine-users.edit');
    Route::put('/machine-users/{machineUser}', [MachineUserController::class, 'update'])->name('machine-users.update');
    Route::delete('/machine-users/{machineUser}', [MachineUserController::class, 'destroy'])->name('machine-users.destroy');

    Route::get('/npm', [NpmController::class, 'index'])->name('npm.index');
    Route::get('/npm/proxies/{zone}', [NpmController::class, 'proxy'])->whereNumber('zone')->name('npm.proxy');
    Route::get('/npm/proxies/{zone}/edit', [NpmController::class, 'edit'])->whereNumber('zone')->name('npm.proxy.edit');
    Route::post('/npm/connection', [NpmController::class, 'connect'])->name('npm.connect');
    Route::delete('/npm/connection', [NpmController::class, 'disconnect'])->name('npm.disconnect');
    Route::put('/npm/domains', [NpmController::class, 'domains'])->name('npm.domains');
    Route::post('/npm/auto', [NpmController::class, 'auto'])->name('npm.auto');
    Route::get('/npm/wizard', [NpmController::class, 'wizard'])->name('npm.wizard');
    Route::post('/npm/wizard', [NpmController::class, 'wizardApply'])->name('npm.wizard.apply');
    Route::get('/npm/import', [NpmController::class, 'importPreview'])->name('npm.import');
    Route::post('/npm/import', [NpmController::class, 'importApply'])->name('npm.import.apply');
    Route::get('/npm/push', [NpmController::class, 'pushPreview'])->name('npm.push');
    Route::post('/npm/push', [NpmController::class, 'pushApply'])->name('npm.push.apply');
    Route::get('/npm/names', [NpmController::class, 'names'])->name('npm.names');
    Route::post('/npm/names', [NpmController::class, 'namesReview'])->name('npm.names.review');
    Route::get('/dns', [DnsController::class, 'index'])->name('dns.index');
    Route::get('/dns/export', [DnsController::class, 'export'])->name('dns.export');
    Route::get('/nodes', [NodeController::class, 'index'])->name('nodes.index');
    Route::get('/nodes/create', [NodeController::class, 'create'])->name('nodes.create');
    Route::post('/nodes', [NodeController::class, 'store'])->name('nodes.store');
    Route::get('/nodes/{node}/edit', [NodeController::class, 'edit'])->name('nodes.edit');
    Route::put('/nodes/{node}', [NodeController::class, 'update'])->name('nodes.update');
    Route::post('/nodes/{node}/push', [NodeController::class, 'push'])->name('nodes.push');
    Route::delete('/nodes/{node}', [NodeController::class, 'destroy'])->name('nodes.destroy');
    Route::get('/dns/adguard', [AdguardController::class, 'index'])->name('dns.adguard');
    Route::post('/dns/adguard/connection', [AdguardController::class, 'connect'])->name('dns.adguard.connect');
    Route::delete('/dns/adguard/connection', [AdguardController::class, 'disconnect'])->name('dns.adguard.disconnect');
    Route::get('/dns/adguard/preview', [AdguardController::class, 'preview'])->name('dns.adguard.preview');
    Route::post('/dns/adguard/apply', [AdguardController::class, 'apply'])->name('dns.adguard.apply');
    Route::post('/dns/owner', [DnsController::class, 'owner'])->name('dns.owner');
    Route::post('/dns/propose', [DnsController::class, 'propose'])->name('dns.propose');
    Route::get('/npm/mirrors', [MirrorController::class, 'index'])->name('npm.mirrors');
    Route::delete('/npm/mirrors/{mirror}', [MirrorController::class, 'forget'])->name('npm.mirrors.forget');
    Route::get('/npm/all', [NpmController::class, 'allPreview'])->name('npm.all');
    Route::post('/npm/all', [NpmController::class, 'allApply'])->name('npm.all.apply');

    Route::post('/settings/tokens', [ApiTokenController::class, 'store'])->name('tokens.store');
    Route::delete('/settings/tokens/{token}', [ApiTokenController::class, 'destroy'])->name('tokens.destroy');

    Route::get('/settings/data', [SettingsController::class, 'data'])->name('settings.data');
    Route::get('/settings/mcp', [AiAccessController::class, 'settings'])->name('settings.mcp');
    Route::put('/settings/mcp', [AiAccessController::class, 'update'])->name('settings.mcp.update');
    // Invitations of everyone. The package's controller tells this page from a member's own by the route name.
    Route::get('/settings/invitations', [InvitationsController::class, 'index'])->name('foundation.admin.invitations');
    Route::post('/settings/invitations', [InvitationsController::class, 'store'])->middleware('throttle:30,1')->name('foundation.admin.invitations.store');
    Route::delete('/settings/invitations/{invitation}', [InvitationsController::class, 'destroy'])->whereNumber('invitation')->name('foundation.admin.invitations.destroy');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/import', [SettingsController::class, 'import'])->name('settings.import');
    Route::get('/settings/export', [SettingsController::class, 'export'])->name('settings.export');
});
