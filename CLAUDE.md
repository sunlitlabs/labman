# LabMan

Public, self-hostable home-lab manager (Laravel 12 + FrankenPHP). These rules come first; the shared baseline follows.

- **Public repository**: placeholders only (`example.com`/`example.org`/`example.dev`, RFC 5737 addresses). Nothing about the developer's own lab: no real hostnames, IPs, domains or names, in code, tests, docs or commits.
- **Minimal dependencies**: `laravel/framework`, `symfony/yaml`, `sunlitlabs/foundation`, and `laravel/mcp` + `laravel/passport` (the MCP addresses and their OAuth sign-in; foundation also brings `laravel/sanctum`). NPM, AdGuard and git are implemented in the app. Ask before adding a package.
- **Tests run in Docker**: `docker build --target test -t labman-test .`, then from PowerShell in the repo `docker run --rm -v "${PWD}:/app" -w /app labman-test vendor/bin/phpunit`. Git Bash mangles `-w`. Run the app with `docker compose up -d --build`, then open http://localhost:8080.
- **Delete rule**: LabMan deletes only what it created and recorded (managed hosts, mirrors, AdGuard rewrites), and only as a ticked, previewed item.
- **Foundation, LabMan's way**: the package's Admin area is off (`foundation.admin.routes`) and its Tailwind/Alpine screens cannot be used (no build step, strict CSP). AI access is **Settings > AI access**, invitations **Settings > Invitations**; override a package page in `resources/views/vendor/foundation/` with plain markup.
- Branch: work on `feature/…` branches, merge to `dev`, then `dev` into `main` once the suite passes (`dev` created 2026-12-14).

<!-- sunlitlabs/foundation:start (managed by `php artisan foundation:sync`; edit outside this block) -->
# Sunlit Labs baseline (from sunlitlabs/foundation)

This app is built on **sunlitlabs/foundation**, the shared baseline for Sunlit Labs Laravel apps. This block is synced from the package on every `composer update`; put app-specific rules outside it. Where the Laravel Boost guidelines conflict with this block, this block wins.

## Use the foundation before writing shared code

Before building any of these, use the package version (namespace `Sunlit\Foundation`). If it almost fits, improve the package instead of forking it in the app (see the `sunlit-foundation` skill):

- **Site admins**: `Admins` (`config('foundation.admin.column')`, or `Admins::resolveUsing()`), the `admin` gate, the `admin` route middleware (404 for non-admins), the `HasAdminFlag` trait, the Admin area (`foundation.admin.routes`, `/admin/system`; add app screens with `Admins::link()`, naming the ability a role needs to see them) and `php artisan foundation:admin`. Grant or revoke in code with `Admins::grant()`/`revoke()`, never by setting the column. Version line: `<x-foundation::version />`.
- **First-run setup**: `SetupState` + the `foundation.setup` middleware, and the setup page (`foundation.setup.routes`) that creates the first system admin. Apps add questions with `SetupWizard::section()` instead of writing their own wizard. "Complete" is cached forever once true and never cached while false.
- **Package screens**: `x-foundation::card`, `page-header`, `field`, `choice`, `button` and `badge` take on the app's own `x-card`/`x-page-header`/`x-text-input`/`x-badge`. Set `--foundation-accent` in the app CSS.
- **Install-wide settings**: `SettingsStore` (key/value table, JSON or raw values, config defaults). Use it for anything an admin changes at runtime, because hosted platforms cannot rewrite `.env`.
- **Tenancy and extensions**: `Tenancy\PermissionRegistry` and the member/role/tenant traits for groups with roles; `Extensions\Extension` + `ExtensionManager` for per-tenant modules and plugins (enable, dependencies, default permissions, settings), with `HookRegistry`, `ExtensionHooks` and `SettingDefinition`. Single-site apps use `Extensions\SiteExtensionManager` instead (install-wide, `foundation.extension:{key}` middleware).
- **Join codes and invites**: `Invitations\Concerns\HasJoinCode`, `JoinCode`, `PendingInvite`, `<x-foundation::invite-card>`. **Invitations and sign-up**: `foundation.invitations.enabled`, `Invitations\Invitations` (create, send, `followCode()`), `Invitations\Signup` for every register page, `Contracts\AcceptsInvitations` on what people are invited into, `<x-foundation::share-link>`, `invite-banner`, `signup-link`, `invite-link`. Never write an app invitation table, invite screen or register logic. **QR codes**: `Support\QrCode::svg()`. **Site name, sign-up mode and approval**: set `foundation.setup.site_name_key` and `foundation.setup.registration.*`, read them with `app(Registration\Registration::class)` (`name()`, `mode()`, `open()`, `approvalRequired()`), put `Registration\Concerns\HasApproval` on User (`isApproved()`, `approve()`), and let Admin → Site and Admin → People manage them. Never write an app `Site` class, settings screen or users screen for these.
- **Security headers**: the `foundation.headers` middleware. **Proxies**: `Foundation::trustProxies($middleware)` in `bootstrap/app.php`, reading `TRUSTED_PROXIES`.
- **Text messages**: `Sms\Sms` (double opt-in consent, STOP/HELP, swappable providers, `SmsChannel`, `onReply()` for the app's own YES/NO questions; `SMS_DRIVER=switchboard` to send through the shared Switchboard, see the README). Never text a number any other way. **Privacy policy / SMS terms**: `foundation.legal.routes`.
- **Notifications and web push**: `Notifications\AppNotification` (in-app list + push, per-kind switches via `HasNotificationPreferences`), `foundation.push.routes`, `<x-foundation::push-device />`. Never call `Notification.requestPermission()` cold: use `<x-foundation::push-prompt />` (explains first; "Not now" never burns the browser prompt) and `$dispatch('ask-notifications')` at a good moment. Menu count badges: `<x-foundation::nav-badge :count="..." />`. Inbox page + bell: `foundation.notifications.routes`, `<x-foundation::notification-bell />`.
- **Feedback** (problems, ideas, questions): `foundation.feedback.enabled`, then `<x-foundation::feedback />` once in the layout (the send window; also keeps recent errors for reports), `<x-foundation::feedback-link>` in the account area above Admin, and `Foundation::mcpTools()` on the MCP server. Tickets have statuses, replies, internal notes, assignment, saved replies, a public ideas board with votes, and private notes per account (`Feedback::resolveAccountUsing()` names a household or group). Staff need `tickets.view`/`reply`/`manage` and `accounts.view`/`notes` (Support has the first two and last two; Admin adds manage). Badge the Admin menu entry: `<x-foundation::nav-badge :count="fn () => app(\Sunlit\Foundation\Feedback\Feedback::class)->attentionCount()" />`. Never build an app-level contact form or bug report page.
- **Admin levels**: System Admin (everything, including roles and MCP), Admin (most things) and Support (tickets) as a tree (`foundation.admin.roles.enabled`; a role holds what the roles beneath it hold and manages them). Apps add or change roles with `AdminRoles::define()` and name what a role may do with abilities such as `tickets.reply`. Check an ability with `@can('admin:tickets.reply')`, `Gate::allows('admin:…')` or the `ability:tickets.reply` route middleware; never test `is_admin` or a role name in app code. The `admin` gate still means "the app's own admin screens" (System Admin and Admin, not Support).
- **MCP servers**: two addresses, each switched on Admin → AI access (`/admin/system/ai`), never in `.env`. Personal (`/mcp`, the app's `Foundation::mcp('/mcp', Server::class)` in `routes/ai.php`) is the app's normal features used as yourself: no admin tools there. System (`/mcp/system`, provided by the package) is for System Admins: admin tools go in `foundation.mcp.system_tools`. Sign-in (OAuth) is the third switch. Don't add env vars or config that turn MCP or OAuth on. Connected apps: `<x-foundation::connected-apps />`. Personal tokens: `<x-foundation::access-tokens />`.
- **Admin placement**: every app links "Admin" (anyone with an admin role: `@can('admin:panel')`) from the account area at the bottom of the sidebar, above Profile and Log out, with a shield icon. The area is called Admin, not "System admin" (that is one role). Keys and connections an admin must enter (Switchboard, Twilio, push) are set on Admin → Setup (`foundation.admin.setup`), where apps add groups with `SystemSetup::group()`; don't tell people to edit `.env` for them.
- **Find it first**: before writing any infrastructure, read `vendor/sunlitlabs/foundation/CHANGELOG.md` and `README.md` and `rg` the package's `src/` and `resources/views/components` (the `sunlit-foundation` skill lists the namespaces and components).
- **Health**: `php artisan foundation:doctor`. Apps add checks with `app(Doctor::class)->check(...)`.
- **Docker**: the entrypoint sources `vendor/sunlitlabs/foundation/docker/lib.sh`. The Caddyfile and base php.ini are copied from the package.

## Living on the foundation

- **Don't edit managed files in the app**: this block, `.claude/skills/{sunlit-foundation,feature-tracker,shared-services}/`, or anything under `vendor/sunlitlabs/foundation`. They are overwritten on the next sync. Change the package instead, or put app rules outside this block.
- **Customise through the seams the package offers**: `config/foundation.php` (only the keys that differ, because it deep-merges), resolvers such as `Admins::resolveUsing()` and `SetupState::completeUsing()`, your own gate or middleware alias (the app's always wins), and subclasses of the extension classes.
- **Stay current**: merge the Dependabot "sunlitlabs/foundation" PR after the tests pass, or run `composer update sunlitlabs/foundation`. Read the package `CHANGELOG.md` for anything to adopt, such as an app copy you can now delete.
- **`php artisan foundation:doctor`** is the first check when something is off in a fresh install or a container.

## Shared first: watch for code that belongs in the foundation

While building anything here, watch for code that another Sunlit app has or will need: something copied from a sibling app (Haven, Tabletop Hub, LabMan, Playmark), code with no domain nouns, or the usual infrastructure (invitations, roles and permissions, per-tenant modules, notifications and push, API/MCP tokens, audit logs, uploads, UI components, Docker, platform workarounds). Then:

- If the package has it, use it. If a sibling has it, extract it to the package when it is small and in scope. Otherwise write it at a clean seam and log it as a `shared-candidate` issue on `sunlitlabs/foundation`.
- The `shared-services` skill has the signals, the extraction steps and the issue format. Check `gh issue list -R sunlitlabs/foundation --label shared-candidate` before starting infrastructure work.
- End every task summary with a **Shared:** line (used, extracted, logged, or "nothing new").

## Workflow

- Work on a named branch per chunk (`feature/`, `fix/`, `chore/`, `refactor/`), merge into `dev`, and delete the branch. When a chunk is stable, merge `dev` into `main` and push. `main` is the only release branch; never create `master`. Do this without being asked.
- Commit and push as the last step of every task. Commit only when the test suite passes. Never commit `.env`, keys or tokens.
- Ask whether a new repository should live under the `sunlitlabs` organization or a personal account before running `gh repo create`.
- Write and update documentation without being asked: README, `DEPLOYMENT.md`, `docs/ARCHITECTURE.md` and guides for module authors. Update docs in the same change as the code. This replaces the Boost rule "only create documentation files if explicitly requested".
- Track feature work in the feature-tracker artifact when the app has one (see the `feature-tracker` skill). Record progress there as you go.

## Code conventions

- Laravel 12/13 and PHPUnit (not Pest). Use Artisan generators, give each model a factory, and use `#[Fillable]`/`#[Hidden]` attributes on models.
- Every feature ships with tests. Fake outside HTTP services (`Http::fake`), and never call real services from tests.
- Make new capabilities opt-in: per-tenant modules or plugins enabled in settings, so nobody gets features they didn't ask for.
- Placeholders only: use `example.test`/`example.com` and the RFC 5737 addresses (192.0.2.x, 198.51.100.x, 203.0.113.x). Never put a real person's address, hostnames, IPs or names in code, tests, seeders or docs.
- Demo data comes from a `DemoSeeder` with `@example.test` users and the password `password`.

## Design

- Mobile-first: phones are a primary device (DMs, homestead chores, couch audiobooks). Use real tap targets and no hover-only controls.
- Tailwind with a small token set per app: one brand color and a neutral (stone/gray). Use components (`x-…`) over repeated class soup. Give empty states a next action.
- Give the UI some character, but clarity comes first. Use page titles, plain-language labels, toasts for saved/failed (`<x-foundation::toasts />` + `SendsToasts` / `Toast::flash()`), and undo where deletes are cheap.
- Check UI changes in a real browser before calling them done (headless Chrome via Playwright works on this machine). PHP tests do not catch JS errors.

## MCP

- The Laravel Boost MCP server (`php artisan boost:mcp`) is configured in `.mcp.json` when Boost is installed. Use its docs search and tinker/database tools before guessing at APIs.
- Apps that expose their own MCP server put it at `POST /mcp` with `Foundation::mcp()` (personal access; admin tools go in `foundation.mcp.system_tools`), accept bearer tokens (Sanctum, with read and write abilities), and only offer an extension's tools where that extension is enabled.

## Environment (the developer's Windows machine)

- PHP and Composer come from Herd, so run them from PowerShell, not Git Bash. Docker Desktop is available. Apps without local PHP run tests in their Docker `test` target.
- PowerShell gotchas:
  - `Set-Content -Encoding utf8` writes a BOM that breaks PHP. Use the Write tool or `[IO.File]::WriteAllText` with `UTF8Encoding($false)`.
  - `>` inside `tinker --execute` becomes a redirect. Put tinker code in a scratch file instead.
  - `git commit -F -` with a here-string fails. Write the message to a file and pass `-F <path>`.
  - `composer` is a `.bat` that goes through cmd.exe, which strips `^`: `composer require "pkg:^1.9"` saves an exact `1.9`. To pick up a foundation release, run `composer update sunlitlabs/foundation` (apps have a `^1.x` constraint). To change a constraint, edit composer.json by hand or use `~`.
- Heredocs with apostrophes and `sed` edits that contain PHP namespaces fail silently. Use the Edit/Write tools for code.
- Don't use the connected Chrome (Claude in Chrome) unless asked, because it is the developer's work browser. Use headless Playwright for browser checks.
<!-- sunlitlabs/foundation:end -->
