<?php

namespace App\Support;

use App\Models\ApiToken;
use App\Models\User;

/**
 * The whole app's navigation, from one list. The top bar has one entry per thing you do:
 *
 *   Dashboard, Services, Links            what you look at day to day
 *   Servers                               the servers, their users, scripts, runs, how LabMan logs in
 *   Network                               zones, proxies, DNS, other dashboards
 *   Deployments                           Coolify apps, what Coolify runs, the connection
 *   Settings                              the site itself: general, who may see what, users, AI access, data
 *
 * Servers, Network, Deployments and Settings are sections with their own tab strip. Every setting lives in the section
 * of the feature it controls, and the same list feeds the top bar, the tab strip and the overview page.
 */
final class Nav
{
    /**
     * Visible sections for this viewer, each with its pages. A section without pages is a plain link.
     *
     * @return list<array{key: string, title: string, route: string, match: list<string>, items: list<array{label: string, route: string, match: list<string>, status: ?bool, badge: int, hint: string, detail: ?string}>}>
     */
    public static function sections(?User $user): array
    {
        $admin = Access::isAdmin($user);
        $sections = [];

        if (Access::allows($user, 'services') || Access::allows($user, 'servers')) {
            $sections[] = self::plain('dashboard', 'Dashboard', 'home', ['home']);
        }
        if (Access::allows($user, 'services')) {
            $sections[] = self::plain('services', 'Services', 'services.index', ['services.*']);
        }
        if ($admin) {
            // One section for everything about servers: the list, what is run on them and who can log in to them.
            $scripts = \App\Scripts\ScriptRepo::configured();
            $sections[] = self::section('servers', 'Servers', [
                self::item('All servers', 'servers.index', ['servers.*'], 'Your machines: health, addresses and SSH commands'),
                self::item('Users', 'machine-users.index', ['machine-users.*'], 'The accounts, SSH keys and sudo rights LabMan keeps on your servers, previewed first'),
                self::item('Scripts', 'scripts.index', ['scripts.index', 'scripts.connect', 'scripts.disconnect', 'scripts.pull', 'scripts.run*'], 'Run scripts from a git repository on your servers over SSH',
                    status: $scripts, detail: $scripts ? self::short((string) (\App\Scripts\ScriptRepo::config()['url'] ?? '')) : null),
                self::item('Run history', 'runs.index', ['runs.*'], 'Everything that was run: who, what, where and what it printed'),
                self::item('SSH access', 'machines.access', ['machines.access', 'scripts.key', 'scripts.check.*'], 'LabMan\'s SSH key, the account it runs scripts as, a check that it can reach every server, and the Copy SSH button'),
            ]);
        } elseif (Access::allows($user, 'servers')) {
            $sections[] = self::plain('servers', 'Servers', 'servers.index', ['servers.*']);
        }
        if (Access::allows($user, 'services') || Access::allows($user, 'servers')) {
            $sections[] = self::plain('links', 'Links', 'links.index', ['links.*']);
        }

        if ($admin) {
            $sections[] = self::section('network', 'Network', [
                self::item('Zones', 'zones.index', ['zones.*'], 'Trust levels that servers belong to, each with its own proxy, domains and certificates'),
                self::item('Proxies', 'npm.index', ['npm.*'], 'Nginx Proxy Manager, one per zone: import proxy hosts as services and push your edits back, with a preview',
                    status: Secrets::plain('npm.url') !== null, detail: Secrets::plain('npm.url')),
                self::item('DNS plan', 'dns.index', ['dns.index', 'dns.export', 'dns.owner', 'dns.propose'], 'The DNS records your zones need, ready to copy into your resolvers'),
                self::item('AdGuard Home', 'dns.adguard', ['dns.adguard*'], 'Write the DNS plan\'s inside records as AdGuard rewrites, with a preview',
                    status: Secrets::plain('adguard.url') !== null, detail: Secrets::plain('adguard.url')),
                self::item('Other dashboards', 'nodes.index', ['nodes.*'], 'Other LabMan dashboards, one per zone, that this one keeps up to date',
                    status: \App\Models\Node::query()->exists() ?: null),
            ]);

            $coolify = \App\Coolify\Connection::url();
            $sections[] = self::section('deploy', 'Deployments', [
                self::item('Apps', 'deployments.index', ['deployments.*'], 'Deploy your Coolify apps from their GitHub branches', badge: \App\Models\TrackedApp::query()->behind()->count()),
                self::item('Coolify resources', 'coolify.resources', ['coolify.resources', 'coolify.resource'], 'What Coolify runs: link it to your services or add it'),
                self::item('Connection', 'coolify.connection', ['coolify.connection', 'coolify.connect', 'coolify.test', 'coolify.disconnect'], 'Coolify\'s address and the tokens LabMan uses',
                    status: $coolify !== null, detail: $coolify),
            ]);
        }

        $settings = [self::item('Overview', 'admin.index', ['admin.*'], 'Status of everything at a glance')];
        if (Access::allows($user, 'settings')) {
            $settings[] = self::item('General', 'settings.index', ['settings.index'], 'Site title, icons and how often health is checked');
            $settings[] = self::item('Access', 'settings.access', ['settings.access'], 'Whether people can register, and who may see which page');
        }
        if (Access::allows($user, 'users')) {
            $settings[] = self::item('Users', 'users.index', ['users.*'], 'Create accounts, change roles, approve new sign-ups', badge: $admin ? User::query()->where('status', User::STATUS_PENDING)->count() : 0);
        }
        if ($admin) {
            $tokens = ApiToken::query()->count();
            $settings[] = self::item('Vault', 'vault.index', ['vault.*'], 'Logins and tokens, named once and used wherever LabMan needs them');
            $settings[] = self::item('Invitations', 'foundation.admin.invitations', ['foundation.admin.invitations*'], 'Invite people with a link, and see what has been sent');
            $settings[] = self::item('AI access', 'settings.mcp', ['settings.mcp', 'tokens.*', 'foundation.connected-apps.admin*'], 'Let AI assistants read or manage LabMan', status: $tokens > 0, detail: $tokens > 0 ? $tokens.' API token(s)' : null);
            $settings[] = self::item('Import and export', 'settings.data', ['settings.data'], 'Move your whole configuration as a YAML file, or load one');
        }
        if (self::canEnter($user)) {
            $sections[] = self::section('settings', 'Settings', $settings);
        }

        return $sections;
    }

    /**
     * The sections as pages draw them: built once per request, because the top bar, the tabs and the breadcrumbs all need
     * them and every build runs a dozen queries.
     */
    public static function menu(?User $user): array
    {
        $attributes = request()->attributes;
        $key = 'nav.menu.'.($user?->getKey() ?? 'guest');
        if (! $attributes->has($key)) {
            $attributes->set($key, self::sections($user));
        }

        return $attributes->get($key);
    }

    /** The section the current request belongs to, or null (sign-in, setup, ...). */
    public static function current(?User $user): ?array
    {
        foreach (self::menu($user) as $section) {
            if (request()->routeIs($section['match'])) {
                return $section;
            }
        }

        return null;
    }

    /**
     * The trail to a page that is below a section or one of its tabs (create, edit, detail, preview). Empty on the tab pages
     * themselves, which show the tabs instead.
     *
     * @return list<array{0: string, 1: string}> label and address
     */
    public static function crumbs(?User $user): array
    {
        $section = self::current($user);
        if ($section === null) {
            return [];
        }
        $tab = collect($section['items'])->first(fn (array $i) => request()->routeIs($i['match']));
        if (request()->routeIs($tab['route'] ?? $section['route'])) {
            return [];
        }
        $crumbs = [[$section['title'], route($section['route'])]];
        if ($tab !== null && $tab['route'] !== $section['route']) {
            $crumbs[] = [$tab['label'], route($tab['route'])];
        }

        return $crumbs;
    }

    /** Is any settings page open to this viewer? */
    public static function canEnter(?User $user): bool
    {
        return Access::isAdmin($user) || Access::allows($user, 'settings') || Access::allows($user, 'users');
    }

    /** @param list<array<string, mixed>> $items */
    private static function section(string $key, string $title, array $items): array
    {
        $match = [];
        foreach ($items as $item) {
            array_push($match, ...$item['match']);
        }

        return ['key' => $key, 'title' => $title, 'route' => $items[0]['route'], 'match' => $match, 'items' => $items];
    }

    /** @param list<string> $match */
    private static function plain(string $key, string $title, string $route, array $match): array
    {
        return ['key' => $key, 'title' => $title, 'route' => $route, 'match' => $match, 'items' => []];
    }

    /** @param list<string> $match */
    private static function item(string $label, string $route, array $match, string $hint, ?bool $status = null, int $badge = 0, ?string $detail = null): array
    {
        return compact('label', 'route', 'match', 'status', 'badge', 'hint', 'detail');
    }

    private static function short(string $url): string
    {
        return preg_replace('#^https?://#', '', rtrim($url, '/')) ?? $url;
    }
}
