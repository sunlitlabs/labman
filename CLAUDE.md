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

Namespace `Sunlit\Foundation`. Before building anything with no domain words in it, open the `sunlit-foundation` skill: it maps every need to the package class, config key or component, and says how to search `vendor/sunlitlabs/foundation` (`CHANGELOG.md`, `README.md`, `src/`, `resources/views/components`).

Never hand-roll: admin checks, a users/approvals screen, site name or sign-up settings, invitations or join codes, SMS, push and notifications, toasts, unsaved-changes warnings (`beforeunload`), feedback or bug forms, MCP tokens or OAuth, trusted proxies, security headers, health checks, Docker entrypoint steps. If the package almost fits, improve it instead of forking.

Rules that are easy to get wrong:
- Check abilities (`@can('admin:tickets.reply')`, `ability:` middleware), never `is_admin` or a role name. Grant or revoke admin with `Admins::grant()`/`revoke()`, never by writing the column.
- "Admin" is linked from the account area at the bottom of the sidebar, above Profile and Log out, with a shield icon, for `@can('admin:panel')`. The Admin area has its own shell and menu (`Admin\AdminMenu`): list an app screen with `Admins::link()` and draw its page in `<x-foundation::admin.shell :title="...">`, never in the app layout, and never build an admin menu of your own. Keys and connections go on Admin > Setup (`SystemSetup::group()`), not in `.env` instructions. Default roles are editable on Admin > Roles.
- MCP has two addresses (`/mcp` personal, `/mcp/system` admin) and sign-in, all switched on Admin > AI access. Never add env vars or config that turn MCP or OAuth on.
- Never call `Notification.requestPermission()` cold; use `<x-foundation::push-prompt />`.
- Texts only through `Sms\Sms` (double opt-in); in the homelab through Switchboard (`SMS_DRIVER=switchboard`).
- Feedback is `foundation.feedback.enabled` plus `<x-foundation::feedback />` in the layout. Never build a contact or bug-report page.

## Living on the foundation

- **Don't edit managed files in the app**: this block, `.claude/skills/{sunlit-foundation,feature-tracker,shared-services}/`, or anything under `vendor/sunlitlabs/foundation`. They are overwritten on the next sync. Change the package, or put app rules outside this block.
- **Customise through the seams**: `config/foundation.php` (only the keys that differ; it deep-merges), resolvers such as `Admins::resolveUsing()`, your own gate or middleware alias (the app's wins), subclasses of the extension classes.
- **Stay current**: merge the Dependabot PR after tests pass, or run `composer update sunlitlabs/foundation`, then read `CHANGELOG.md` for anything to adopt.
- `php artisan foundation:doctor` is the first check when something is off.

## Shared first

If the code you are writing is something another Sunlit app has or will need, use the package version; if a sibling has it, extract it when small, otherwise write it at a clean seam and log a `shared-candidate` issue on `sunlitlabs/foundation` (see the `shared-services` skill). End every task summary with a **Shared:** line (used, extracted, logged, or "nothing new").

## Workflow

- Work on a named branch per chunk (`feature/`, `fix/`, `chore/`, `refactor/`), merge into `dev`, delete the branch. When stable, merge `dev` into `main` and push. Every repo has `dev`; `main` is the only release branch; never create `master`. Do this without being asked.
- Commit and push as the last step of every task, only when tests pass. Never commit `.env`, keys or tokens.
- Ask whether a new repository belongs to `sunlitlabs` or a personal account before `gh repo create`.
- Write and update documentation without being asked, in the same change as the code. This replaces the Boost rule "only create documentation files if explicitly requested".
- Track feature work in the feature-tracker artifact when the app has one (see the `feature-tracker` skill).

## Code conventions

- Laravel 12/13 and PHPUnit (not Pest). Use Artisan generators, give each model a factory, use `#[Fillable]`/`#[Hidden]` attributes.
- Every feature ships with tests. Fake outside HTTP (`Http::fake`); never call real services from tests.
- New capabilities are opt-in (per-tenant modules or plugins), so nobody gets features they did not ask for.
- Placeholders only: `example.test`/`example.com` and the RFC 5737 addresses (192.0.2.x, 198.51.100.x, 203.0.113.x). Never a real person's address, hostname, IP or name in code, tests, seeders or docs.
- Demo data comes from a `DemoSeeder` with `@example.test` users and the password `password`.

## Design

- Mobile-first: phones are a primary device. Real tap targets, no hover-only controls.
- Tailwind with a small token set: one brand colour and a neutral. Use `x-…` components over repeated classes. Empty states give a next action.
- Clarity first, with some character. Page titles, plain labels, toasts for saved/failed (`<x-foundation::toasts />`, `SendsToasts`, `Toast::flash()`), undo where deletes are cheap.
- **Never lose someone's input.** Every form or editor that can lose typed or chosen input must warn before leaving unsaved: add `x-unsaved` (with `x-data` if it has none) to the form or editor wrapper; in Livewire use `Support\Concerns\GuardsUnsavedChanges` and call `$this->markSaved()` after a successful save and in a deliberate cancel/discard, never before `validate()`. Mark filters, search boxes and other fields that lose nothing with `data-unsaved-ignore`, cancel/discard buttons with `data-unsaved-discard`, and tabs or modal-close buttons that would throw the form away with `data-unsaved-confirm` (or `$unsaved.confirm()` in Alpine). `<x-foundation::unsaved-changes />` goes once in every layout. Test it: the page renders `x-unsaved`, and saving calls `markSaved()`. README "Unsaved changes".
- **Times are UTC.** Store and exchange (database, JSON, API, MCP, queues, logs) in UTC, with `config('app.timezone')` = `UTC`; published times are ISO 8601 with `Z` or an explicit offset (`Support\Utc::iso()`). Convert to a person's zone only at display. Never store local times, and never call `date_default_timezone_set` for a user (it changes the whole process). Show times in the viewer's zone with `Support\Timezone::current()` (saved zone, else browser cookie, else UTC). Print a time with `<x-foundation::time :value="$at" />` (`format="relative"` for "5 minutes ago"), not `->format()` or `diffForHumans()`; the layout needs `<x-foundation::time-script />` at the end of `<body>`. A saved zone needs `Support\Concerns\HasTimezone` on User and `<x-foundation::timezone-setting />` on the settings page. Parse times people type in `Timezone::current()` and convert to UTC before saving. README "Times and timezones".
- Check UI changes in a real browser (headless Playwright) before calling them done. PHP tests miss JS errors.

## Environment (the developer's Windows machine)

- PHP and Composer come from Herd: run them from PowerShell, not Git Bash. Docker Desktop is available. Apps without local PHP run tests in their Docker `test` target.
- PowerShell: `Set-Content -Encoding utf8` writes a BOM that breaks PHP (use the Write tool); `>` inside `tinker --execute` becomes a redirect (use a scratch file); `git commit -F -` with a here-string fails (write the message to a file).
- `composer` is a `.bat` that strips `^`: `composer require "pkg:^1.9"` saves an exact `1.9`. To take a foundation release run `composer update sunlitlabs/foundation`; to change a constraint, edit `composer.json` by hand.
- Heredocs with apostrophes and `sed` edits containing PHP namespaces fail silently: use the Edit/Write tools for code.
- Don't use the connected Chrome (Claude in Chrome): it is the developer's work browser. Use headless Playwright.
<!-- sunlitlabs/foundation:end -->
