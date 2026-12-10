<?php

namespace App\Support;

use App\Models\ApiToken;
use App\Models\User;

/**
 * The admin panel's navigation: which sections and pages the current viewer may see, and a small
 * status for each integration (connected or not) taken from what is stored, with no network calls.
 */
final class AdminNav
{
    /** Route-name patterns that belong to the admin panel (the main nav highlights "Admin" on any of them). */
    public const ROUTES = ['admin.*', 'settings.*', 'users.*', 'inventory.*', 'scripts.*', 'runs.*', 'machine-users.*', 'npm.*', 'tokens.*', 'zones.*', 'dns.*', 'nodes.*'];

    /**
     * @return list<array{title: string, items: list<array{label: string, route: string, match: list<string>, status: ?bool, badge: int, hint: string, detail: ?string}>}>
     */
    public static function sections(?User $user): array
    {
        $admin = Access::isAdmin($user);
        $sections = [];

        // The site itself: what the people who use it see and may do.
        $site = [self::item('Overview', 'admin.index', ['admin.*'], 'Status of everything at a glance')];
        if (Access::allows($user, 'settings')) {
            $site[] = self::item('General', 'settings.index', ['settings.index'], 'Site title, how often health is checked, Copy SSH and the user scripts run as');
            $site[] = self::item('Access', 'settings.access', ['settings.access'], 'Whether people can register, and who may see which page');
        }
        if (Access::allows($user, 'users')) {
            $site[] = self::item('Users', 'users.index', ['users.*'], 'Create accounts, change roles, approve new sign-ups', badge: $admin ? User::query()->where('status', User::STATUS_PENDING)->count() : 0);
        }
        $sections[] = ['title' => 'Site', 'items' => $site];

        if (! $admin) {
            return $sections;
        }

        // How your network is laid out.
        $sections[] = ['title' => 'Network', 'items' => [
            self::item('Zones', 'zones.index', ['zones.*'], 'Trust levels that servers belong to, each with its own proxy, domains and certificates'),
            self::item('DNS plan', 'dns.index', ['dns.index', 'dns.export', 'dns.owner', 'dns.propose'], 'The DNS records your zones need, ready to copy into your resolvers'),
            self::item('Nodes', 'nodes.index', ['nodes.*'], 'Other LabMan dashboards, one per zone, that this one keeps up to date', status: \App\Models\Node::query()->exists() ?: null),
        ]];

        // Doing things on your machines.
        $scripts = \App\Scripts\ScriptRepo::configured();
        $sections[] = ['title' => 'Machines', 'items' => [
            self::item('Scripts', 'scripts.index', ['scripts.*'], 'Run scripts from a git repository over SSH, and check LabMan can log in', status: $scripts,
                detail: $scripts ? self::short((string) (\App\Scripts\ScriptRepo::config()['url'] ?? '')) : null),
            self::item('Machine users', 'machine-users.index', ['machine-users.*'], 'The accounts, SSH keys and sudo rights LabMan keeps on your machines, previewed first'),
            self::item('Run history', 'runs.index', ['runs.*'], 'Everything that was run: who, what, where and what it printed'),
        ]];

        // Other services LabMan talks to.
        $inventory = Secrets::plain('inventory.repo_url');
        $sections[] = ['title' => 'Integrations', 'items' => [
            self::item('Nginx Proxy Manager', 'npm.index', ['npm.*'], 'Import proxy hosts as services and push your edits back, with a preview', status: Secrets::plain('npm.url') !== null, detail: Secrets::plain('npm.url')),
            self::item('AdGuard Home', 'dns.adguard', ['dns.adguard*'], 'Write the DNS plan\'s inside records as rewrites, with a preview', status: Secrets::plain('adguard.url') !== null, detail: Secrets::plain('adguard.url')),
            self::item('Inventory (Ansible)', 'inventory.index', ['inventory.*'], 'Keep your servers and the Ansible inventory in git lined up', status: $inventory !== null, detail: $inventory !== null ? self::short((string) $inventory).' · '.Secrets::plain('inventory.path') : null),
        ]];

        $sections[] = ['title' => 'Tools', 'items' => [
            self::item('AI access (MCP)', 'settings.mcp', ['settings.mcp', 'tokens.*'], 'API tokens that let an AI assistant manage LabMan', status: self::tokenCount() > 0, detail: self::tokenCount() > 0 ? self::tokenCount().' API token(s)' : null),
            self::item('Import and export', 'settings.data', ['settings.data'], 'Move your whole configuration as a YAML file, or load one'),
        ]];

        return $sections;
    }

    /** Is any admin page open to this viewer? */
    public static function canEnter(?User $user): bool
    {
        return Access::isAdmin($user) || Access::allows($user, 'settings') || Access::allows($user, 'users');
    }

    public static function tokenCount(): int
    {
        return ApiToken::query()->count();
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
