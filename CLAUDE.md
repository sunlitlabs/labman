# LabMan

Public, self-hostable home-lab manager (Laravel 12 + FrankenPHP). These rules come first; the shared baseline follows.

- **Public repository**: placeholders only (`example.com`/`example.org`/`example.dev`, RFC 5737 addresses). Nothing about the developer's own lab: no real hostnames, IPs, domains or names, in code, tests, docs or commits.
- **Minimal dependencies**: `laravel/framework`, `symfony/yaml`, `sunlitlabs/foundation`, and `laravel/mcp` + `laravel/passport` (the MCP endpoint and its OAuth sign-in). NPM, Semaphore, AdGuard and git are implemented in the app. Ask before adding a package.
- **Tests run in Docker**: `docker build --target test -t labman-test .`, then from PowerShell in the repo `docker run --rm -v "${PWD}:/app" -w /app labman-test vendor/bin/phpunit`. Git Bash mangles `-w`. Run the app with `docker compose up -d --build`, then open http://localhost:8080.
- **Delete rule**: LabMan deletes only what it created and recorded (managed hosts, mirrors, AdGuard rewrites), and only as a ticked, previewed item.
- Branch: work on `feature/…` branches and fast-forward `main` once the suite passes.

<!-- sunlitlabs/foundation:start (managed by `php artisan foundation:sync`; edit outside this block) -->
# Sunlit Labs baseline (from sunlitlabs/foundation)

This app is built on **sunlitlabs/foundation**, the shared baseline for Sunlit Labs Laravel apps. This block is synced from the package on every `composer update`; put app-specific rules outside it. Where the Laravel Boost guidelines conflict with this block, this block wins.

## Use the foundation before writing shared code

Before building any of these, use the package version (namespace `Sunlit\Foundation`). If it almost fits, improve the package instead of forking it in the app (see the `sunlit-foundation` skill):

- **Site admins**: `Admins` (`config('foundation.admin.column')`, or `Admins::resolveUsing()`), the `admin` gate, the `admin` route middleware (404 for non-admins), the `HasAdminFlag` trait, the System pages (`foundation.admin.routes`, `/admin/system`; add app screens with `Admins::link()`) and `php artisan foundation:admin`. Grant or revoke in code with `Admins::grant()`/`revoke()`, never by setting the column. Version line: `<x-foundation::version />`.
- **First-run setup**: `SetupState` + the `foundation.setup` middleware, and the setup page (`foundation.setup.routes`) that creates the first system admin. Apps add questions with `SetupWizard::section()` instead of writing their own wizard. "Complete" is cached forever once true and never cached while false.
- **Package screens**: `x-foundation::card`, `page-header`, `field`, `choice`, `button` and `badge` take on the app's own `x-card`/`x-page-header`/`x-text-input`/`x-badge`. Set `--foundation-accent` in the app CSS.
- **Install-wide settings**: `SettingsStore` (key/value table, JSON or raw values, config defaults). Use it for anything an admin changes at runtime, because hosted platforms cannot rewrite `.env`.
- **Tenancy and extensions**: `Tenancy\PermissionRegistry` and the member/role/tenant traits for groups with roles; `Extensions\Extension` + `ExtensionManager` for per-tenant modules and plugins (enable, dependencies, default permissions, settings), with `HookRegistry`, `ExtensionHooks` and `SettingDefinition`. Single-site apps use `Extensions\SiteExtensionManager` instead (install-wide, `foundation.extension:{key}` middleware).
- **Join codes and invites**: `Invitations\Concerns\HasJoinCode`, `JoinCode`, `PendingInvite`, `<x-foundation::invite-card>`. **QR codes**: `Support\QrCode::svg()`. **Registration modes**: `Registration\RegistrationMode`.
- **Security headers**: the `foundation.headers` middleware. **Proxies**: `Foundation::trustProxies($middleware)` in `bootstrap/app.php`, reading `TRUSTED_PROXIES`.
- **Text messages**: `Sms\Sms` (double opt-in consent, STOP/HELP, swappable providers, `SmsChannel`, `onReply()` for the app's own YES/NO questions). Never text a number any other way. **Privacy policy / SMS terms**: `foundation.legal.routes`.
- **Notifications and web push**: `Notifications\AppNotification` (in-app list + push, per-kind switches via `HasNotificationPreferences`), `foundation.push.routes`, `<x-foundation::push-device />`.
- **MCP servers**: system admins only unless `'mcp' => ['access' => 'users']`. System → AI access (`/admin/system/ai`) has the address, tokens and per-agent connection steps (`<x-foundation::mcp-connect />` to show them elsewhere). `Foundation::mcp('/mcp', Server::class)` in `routes/ai.php` (Sanctum tokens always, and OAuth for Claude custom connectors with `MCP_OAUTH=true` and laravel/passport). Connected apps: `<x-foundation::connected-apps />`. Personal tokens: `<x-foundation::access-tokens />`.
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
- Apps that expose their own MCP server put it at `POST /mcp` with `Foundation::mcp()`, accept bearer tokens (Sanctum, with read and write/admin abilities) and, where people should connect from Claude, OAuth (`MCP_OAUTH=true`), and only offer an extension's tools where that extension is enabled.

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
