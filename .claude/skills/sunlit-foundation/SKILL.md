---
name: sunlit-foundation
description: Use when touching admin access, first-run setup, install-wide settings, module/plugin hooks, QR codes, security headers, trusted proxies, Docker images/entrypoints, or health checks in a Sunlit Labs app, and whenever code you are about to write would be useful in more than one app. Explains what sunlitlabs/foundation provides and how to extend the package instead of duplicating it.
---

<!-- Managed by sunlitlabs/foundation (php artisan foundation:sync). Do not edit in the app. -->

# sunlitlabs/foundation

The package lives at https://github.com/sunlitlabs/foundation (public). Locally it is at `C:\Users\xtrao\Development\Laravel\foundation`. Apps require it as `sunlitlabs/foundation: ^1.1` through a `vcs` repository entry in `composer.json`.

## What it provides

| Need | Use |
|---|---|
| Is this user a site admin? | `app(Admins::class)->check($user)`, `Gate::allows('admin')`, `$user->isAdmin()` (`HasAdminFlag`) |
| Admin-only routes | `->middleware('admin')`: returns 404 to non-admins (`foundation.admin.deny_status`) |
| System admin pages / grant an admin | `'admin' => ['routes' => true]` gives `/admin/system` and `/admin/system/users`. List app admin screens with `app(Admins::class)->link('Site settings', 'admin.settings')`. CLI: `php artisan foundation:admin you@example.test [--revoke\|--list]`. Don't build an app-level users/admins page. |
| Which build is running | `<x-foundation::version name="App" />` in the sidebar or footer. Set `APP_VERSION` in Docker builds. |
| Different admin rule | `app(Admins::class)->resolveUsing(fn ($user) => $user->role === 'admin')` in a provider |
| First-run wizard | `foundation.setup` middleware on the web group, plus your own `/setup` page that creates the first admin. Call `SetupState::markComplete()` after creating it. `completeUsing()` changes the rule. |
| Runtime settings | `app(SettingsStore::class)->get/set/many/forget/flush()`. Configure the table, encoding and defaults in `config/foundation.php`. |
| Groups with members, roles and permissions | `Tenancy\PermissionRegistry` (singleton), `Concerns\ResolvesMemberPermissions` on the tenant (`allows()`), `HoldsRoles` on the member, `HasRolePermissions` on the role |
| Modules or plugins per tenant | Subclass `Extensions\ExtensionManager` (pivot model + columns; seams `registering`, `guardEnable`, `changed`, …) and `Extensions\Extension`. Hooks: `HookRegistry`/`ExtensionHooks`. Settings: subclass `SettingDefinition` with `defaultScope()`. |
| Modules or plugins for a single-site app (no tenants) | `Extensions\SiteExtensionManager` (singleton): `register()`, `enable()`/`disable()`, `settings()`/`updateSettings()`; `foundation.extension:{key}` middleware for its routes; unscoped hooks (`$hooks->filter('x', $value)`) run while enabled |
| QR code | `Support\QrCode::svg($url)` (needs `bacon/bacon-qr-code`) |
| Join codes / invite links | `Invitations\Concerns\HasJoinCode` on the tenant (`findByJoinCode`, `newJoinCode`, `regenerateJoinCode`), `Invitations\JoinCode::fromPasted()`, `Invitations\PendingInvite` (remember before sign-up, `pull()` after), `<x-foundation::invite-card>` |
| Toasts (saved / failed messages) | `<x-foundation::toasts />` once in the layout; `Support\Concerns\SendsToasts` (`$this->toast('Saved.')`) in Livewire; `Support\Toast::flash()` before a redirect |
| Text messages | `app(Sms\Sms::class)`: `requestConsent()` (double opt-in; `ConsentSource::Invited` when someone else adds the number), `send()` (only to confirmed numbers), `optOut()`, `SmsChannel` for notifications, `onReply(fn (InboundMessage $m, SmsConsent $c) => ?string)` to answer replies from confirmed numbers. Never send texts any other way. Providers: `SmsManager::extend()`. `Sms\Concerns\ReceivesTexts` on User (`smsConsent()`, `wantsText()`). |
| In-app + push notifications | Extend `Notifications\AppNotification` (`kind/title/body/url`); User gets `HasNotificationPreferences` + webpush's `HasPushSubscriptions`; `foundation.push.routes`, `foundation:install --push`, `<x-foundation::push-device />` |
| MCP server (Claude Code tokens + Claude connectors) | Admins only by default; `'mcp' => ['access' => 'users']` lets everyone connect as themselves. System → AI access (`/admin/system/ai`) shows the address, tokens and steps for Claude, Claude Code, ChatGPT, Codex, Cursor, VS Code and Gemini CLI (`<x-foundation::mcp-connect />` elsewhere; `mcp.admin_page => false` to drop the page). `Foundation::mcp('/mcp', Server::class)` in `routes/ai.php`. OAuth for custom connectors: `MCP_OAUTH=true` + laravel/passport, `foundation:install --mcp-oauth`, `<x-foundation::connected-apps />` on the profile, `/admin/connected-apps` for admins. Personal tokens UI: `<x-foundation::access-tokens />` (`foundation.mcp.tokens.routes`). Write checks in tools: `McpOAuth::tokenCan($user, 'write')`. Never hand-roll OAuth or token checks. |
| Privacy policy / SMS terms | `foundation.legal.routes` → `/privacy`, `/sms-terms`; `<x-foundation::sms-disclosure />` beside an unchecked opt-in box |
| Headers / proxies | the `foundation.headers` middleware with `foundation.headers.csp`; `Foundation::trustProxies($middleware)` |
| Health | `php artisan foundation:doctor [--json]`; add checks with `app(Doctor::class)->check('Name', fn () => true\|false\|'warning')` |
| Docker | Source `docker/lib.sh` in `deploy/entrypoint.sh` (`fdn_boot`, `fdn_optimize`, `fdn_queue_worker`, `fdn_scheduler`, `fdn_vapid_keys`, `fdn_passport_keys`, `fdn_serve`). Copy the Caddyfile and php.ini from `vendor/sunlitlabs/foundation/docker/`. |
| Claude files | `php artisan foundation:sync` (runs after `composer update`); `--check` for CI |

## Changing the package

When a change belongs to more than one app:

1. Edit the package checkout (`Laravel\foundation`) on a `feature/…` branch. Add tests under `tests/` and run `vendor/bin/phpunit` there.
2. Keep changes backwards compatible within the major version. Every new behaviour is opt-in or defaulted to what apps already do.
3. Update `README.md` and `CHANGELOG.md`, merge to `main`, then tag the next semver (`git tag v1.x.y && git push --tags`).
4. In each app, run `composer update sunlitlabs/foundation`. Dependabot also opens a PR daily. Then run the app's tests.

To try an unreleased package change in an app, add a `path` repository pointing at `../foundation` above the `vcs` entry, run `composer update sunlitlabs/foundation`, and remove the entry before committing.

Never copy package code into an app to tweak it. Add a hook, config key or resolver to the package instead.

For spotting what *should* be shared while you build an app feature, and for logging candidates, see the `shared-services` skill.
