---
name: sunlit-foundation
description: Use when touching admin access, first-run setup, install-wide settings, module/plugin hooks, QR codes, security headers, trusted proxies, Docker images/entrypoints, or health checks in a Sunlit Labs app, and whenever code you are about to write would be useful in more than one app. Explains what sunlitlabs/foundation provides and how to extend the package instead of duplicating it.
---

<!-- Managed by sunlitlabs/foundation (php artisan foundation:sync). Do not edit in the app. -->

# sunlitlabs/foundation

The package lives at https://github.com/sunlitlabs/foundation (public). Locally it is the `foundation` folder beside the apps. Apps require it as `sunlitlabs/foundation: ^1.1` through a `vcs` repository entry in `composer.json`.

## What it provides

| Need | Use |
|---|---|
| Is this user a site admin? | `app(Admins::class)->check($user)`, `Gate::allows('admin')`, `$user->isAdmin()` (`HasAdminFlag`) |
| Admin-only routes | `->middleware('admin')`: returns 404 to non-admins (`foundation.admin.deny_status`) |
| Feedback: bug reports, feature requests, support, ideas board | `'feedback' => ['enabled' => true]` and `'admin' => ['roles' => ['enabled' => true]]`, then `php artisan migrate`. `<x-foundation::feedback />` once in the layout, `<x-foundation::feedback-link>` (opens the window; `type="bug"`) in the account area. The ticket MCP tools are already on `/mcp/system`. Pages: `/feedback` (mine), `/feedback/ideas`, `/admin/feedback` (queue). Name accounts with `app(Feedback::class)->resolveAccountUsing(fn ($user) => $user->household)` and `->accountModel('household', Household::class, 'Household')`. Types, statuses, priorities, categories are config. Change tickets only through `Tickets` (never write the tables). Badge the Admin entry with `attentionCount()`. |
| Admin area / who may do what | `'admin' => ['routes' => true]` gives `/admin/system` and `/admin/system/users`. With `'admin' => ['roles' => ['enabled' => true]]` there are levels: System Admin, Admin, Support (a tree: a role holds what the roles beneath it hold and manages them). Add roles with `app(AdminRoles::class)->define('support_l3', 'Level 3', ['tickets.reply'], reportsTo: 'support')` and name abilities with `->ability('tickets.reply', 'Reply to tickets', 'Tickets')`; admins can also add roles on Admin → Roles. Gate on abilities, never on `is_admin` or role names: `@can('admin:tickets.reply')`, `Gate::allows('admin:…')`, `ability:tickets.reply` middleware. List app admin screens with `app(Admins::class)->link('Site settings', 'admin.settings', ability: 'admin')`. CLI: `php artisan foundation:admin you@example.test [--revoke\|--list]`. Don't build an app-level users/admins page. Link "Admin" (`@can('admin:panel')`, any admin role) from the account area at the bottom of the sidebar (above Profile and Log out), the same place in every app. Keys and connections (Switchboard, Twilio, push) live on Admin → Setup (`SystemSetup::group()` to add more), not in `.env` instructions. |
| Which build is running | `<x-foundation::version name="App" />` in the sidebar or footer. Set `APP_VERSION` in Docker builds. |
| Different admin rule | `app(Admins::class)->resolveUsing(fn ($user) => $user->role === 'admin')` in a provider |
| First-run wizard | `foundation.setup` middleware on the web group, plus your own `/setup` page that creates the first admin. Call `SetupState::markComplete()` after creating it. `completeUsing()` changes the rule. |
| Site name, who may sign up, approval | Don't write a `Site`/settings class or a settings screen for these. Set `foundation.setup.site_name_key` and `foundation.setup.registration.{key,modes,default}` once; read them with `app(Registration::class)` (`name()`, `mode()`, `open()`, `approvalRequired()`). `Registration\Concerns\HasApproval` on User gives `isApproved()` (admins always), `approve()` and the `approved()`/`pendingApproval()` scopes. Admin → Site (`foundation.admin.site`) edits both. The first-run page and Admin → People already create, approve, delete and role people: never build an app users screen. |
| Runtime settings | `app(SettingsStore::class)->get/set/many/forget/flush()`. Configure the table, encoding and defaults in `config/foundation.php`. |
| Groups with members, roles and permissions | `Tenancy\PermissionRegistry` (singleton), `Concerns\ResolvesMemberPermissions` on the tenant (`allows()`), `HoldsRoles` on the member, `HasRolePermissions` on the role |
| Modules or plugins per tenant | Subclass `Extensions\ExtensionManager` (pivot model + columns; seams `registering`, `guardEnable`, `changed`, …) and `Extensions\Extension`. Hooks: `HookRegistry`/`ExtensionHooks`. Settings: subclass `SettingDefinition` with `defaultScope()`. |
| Modules or plugins for a single-site app (no tenants) | `Extensions\SiteExtensionManager` (singleton): `register()`, `enable()`/`disable()`, `settings()`/`updateSettings()`; `foundation.extension:{key}` middleware for its routes; unscoped hooks (`$hooks->filter('x', $value)`) run while enabled |
| QR code | `Support\QrCode::svg($url)` (needs `bacon/bacon-qr-code`) |
| Invitations, sign-up, guest accounts | `foundation.invitations.enabled`. `app(Invitations::class)`: `create($by, [name, email, phone, subject, data])`, `send()`, `follow()`, `followCode()`. `Invitations\Signup` in the register page (`allowed()`, `register($data)` → `SignupResult`). Models people are invited into implement `Contracts\AcceptsInvitations`; join-code classes are registered with `Invitations::codes()` and their `/join/{code}` route has no auth middleware. `<x-foundation::share-link>`, `invite-banner`, `signup-link`, `invite-link`. Admin → Site holds who may invite, the per-person limit and guest accounts; Admin → Invitations lists them. README "Invitations". |
| Join codes / invite links | `Invitations\Concerns\HasJoinCode` on the tenant (`findByJoinCode`, `newJoinCode`, `regenerateJoinCode`), `Invitations\JoinCode::fromPasted()`, `Invitations\PendingInvite` (remember before sign-up, `pull()` after), `<x-foundation::invite-card>` |
| Toasts (saved / failed messages) | `<x-foundation::toasts />` once in the layout; `Support\Concerns\SendsToasts` (`$this->toast('Saved.')`) in Livewire; `Support\Toast::flash()` before a redirect |
| Warn before leaving unsaved input (every form or editor) | `<x-foundation::unsaved-changes />` once in each layout; `x-unsaved` (or `x-unsaved="name"`) on the form/editor; Livewire: `Support\Concerns\GuardsUnsavedChanges` + `$this->markSaved()` after saving or discarding; `data-unsaved-ignore` on fields that don't count, `data-unsaved-discard` on cancel buttons, `data-unsaved-confirm` on tabs/modal closes that would discard; `$unsaved.confirm()` / `window.FoundationUnsaved.confirm()` from JS. Never hand-roll `beforeunload`. |
| Times and timezones | Store UTC (`app.timezone` = `UTC`); publish with `Support\Utc::iso()`. Viewer's zone: `Support\Timezone::current()` (`Timezone::utc(fn)` for mail or work done for someone else inside a request). Show: `<x-foundation::time :value="$at" format="date\|time\|datetime\|relative" />` or `@foundationTime`, with `<x-foundation::time-script />` at the end of each layout's `<body>`; in PHP `Support\Time`, `Support\RelativeTime::describe()`; in JS `FoundationTime`. Preference: `Support\Concerns\HasTimezone` on User, `foundation-timezone-migrations` publish tag, `<x-foundation::timezone-setting />`. README "Times and timezones". |
| Text messages | `app(Sms\Sms::class)`: `requestConsent()` (double opt-in; `ConsentSource::Invited` when someone else adds the number), `send()` (only to confirmed numbers), `optOut()`, `SmsChannel` for notifications, `onReply(fn (InboundMessage $m, SmsConsent $c) => ?string)` to answer replies from confirmed numbers. In the homelab, apps text through Switchboard: `SMS_DRIVER=switchboard` + `SWITCHBOARD_URL/TOKEN/CALLBACK_SECRET`, `foundation:switchboard --sync`. Never send texts any other way. Providers: `SmsManager::extend()`. `Sms\Concerns\ReceivesTexts` on User (`smsConsent()`, `wantsText()`). |
| In-app + push notifications | Extend `Notifications\AppNotification` (`kind/title/body/url`); User gets `HasNotificationPreferences` + webpush's `HasPushSubscriptions`; `foundation.push.routes`, `foundation:install --push`, `<x-foundation::push-device />`; ask permission with `<x-foundation::push-prompt />` (never a cold `requestPermission()`), inbox at `foundation.notifications.routes` (`foundation:install --notifications`), `<x-foundation::notification-bell />`, `$user->notify(new YourNotification)`; opening the page in `url()` marks it read (opened without a page visit: `Notifications\Opened::mark($user, $url)`); a count pill on a menu item that needs action: `<x-foundation::nav-badge :count="fn () => ..." />` |
| MCP server (Claude Code tokens + Claude connectors) | Two addresses with switches on Admin → AI access (`/admin/system/ai`), no env vars. `/mcp` personal: `Foundation::mcp('/mcp', Server::class)` in `routes/ai.php`, normal features only, default on via `mcp.defaults.personal`. `/mcp/system`: provided by the package (status, settings, people, invitations, tickets) for System Admins; add admin tools with `mcp.system_tools`. Sign-in (OAuth) keys are made automatically. Tables: `foundation:install --mcp` + Sanctum's `HasApiTokens`. UI: `<x-foundation::access-tokens />`, `<x-foundation::connected-apps />`, `<x-foundation::mcp-connect />`. Write checks: `McpOAuth::tokenCan($user, 'write')`. Never hand-roll OAuth or token checks. |
| Privacy policy / SMS terms | `foundation.legal.routes` → `/privacy`, `/sms-terms`; `<x-foundation::sms-disclosure />` beside an unchecked opt-in box |
| Headers / proxies | the `foundation.headers` middleware with `foundation.headers.csp`; `Foundation::trustProxies($middleware)` |
| Health | `php artisan foundation:doctor [--json]`; add checks with `app(Doctor::class)->check('Name', fn () => true\|false\|'warning')` |
| Docker | Source `docker/lib.sh` in `deploy/entrypoint.sh` (`fdn_boot`, `fdn_optimize`, `fdn_queue_worker`, `fdn_scheduler`, `fdn_vapid_keys`, `fdn_passport_keys`, `fdn_serve`). Copy the Caddyfile and php.ini from `vendor/sunlitlabs/foundation/docker/`. |
| Claude files | `php artisan foundation:sync` (runs after `composer update`); `--check` for CI |

## Find it first (before writing infrastructure)

The table above is a map, not the whole package. Before you write a helper, component, middleware, command or settings screen that has no domain words in it:

1. Read what shipped: `vendor/sunlitlabs/foundation/CHANGELOG.md` (newest first, one paragraph per feature) and `README.md` (full usage).
2. Search the package, not just the app: `rg -i "<word>" vendor/sunlitlabs/foundation/src vendor/sunlitlabs/foundation/resources/views`.
3. Namespaces under `src/`: `Admin` (admins, roles, abilities), `Registration` (modes, site name, approval), `Settings` (SettingsStore, SystemSetup), `Setup` (first run), `Extensions` and `Tenancy` (modules/plugins, members, roles), `Invitations`, `Sms`, `Notifications`, `Mcp`, `Feedback` (tickets, ideas, recent errors), `Support` (toasts, QR, URLs, version), `Http\Middleware` (admin, setup, headers, ability, extension), `Doctor`, `Legal`.
4. Blade components are `<x-foundation::…>` (`ls vendor/sunlitlabs/foundation/resources/views/components`): page, page-header, card, button, badge, input, field, choice, flash, toasts, version, nav-badge, invite-card, invite-banner, invite-link, signup-link, share-link, feedback, notification-bell, push-prompt, push-device, access-tokens, connected-apps, mcp-connect, sms-disclosure, unsaved-changes, time, time-script, timezone-detect, timezone-setting. They wear the app's own `x-card`, `x-badge` and `x-primary-button` when it has them, so don't rebuild them.
5. Still not there? Apply the `shared-services` skill: build it at the seam and log or extract it.

Never hand-roll: admin checks and middleware, a users/admins/approvals screen, a settings page for site name or sign-up mode, toasts, date formatting, time zones and "x minutes ago", trusted proxies and https URLs, security headers, QR codes, join codes, SMS consent, push, MCP tokens and OAuth, feedback forms, health checks, Docker entrypoint steps.

## Changing the package

When a change belongs to more than one app:

1. Edit the package checkout (`Laravel\foundation`) on a `feature/…` branch off `dev`. Add tests under `tests/` and run `vendor/bin/phpunit` there.
2. Keep changes backwards compatible within the major version. Every new behaviour is opt-in or defaulted to what apps already do.
3. Update `README.md` and `CHANGELOG.md`, merge the branch to `dev`, then `dev` into `main`, then tag the next semver (`git tag v1.x.y && git push --tags`).
4. In each app, run `composer update sunlitlabs/foundation`. Dependabot also opens a PR daily. Then run the app's tests.

To try an unreleased package change in an app, add a `path` repository pointing at `../foundation` above the `vcs` entry, run `composer update sunlitlabs/foundation`, and remove the entry before committing.

Never copy package code into an app to tweak it. Add a hook, config key or resolver to the package instead.

For spotting what *should* be shared while you build an app feature, and for logging candidates, see the `shared-services` skill.
