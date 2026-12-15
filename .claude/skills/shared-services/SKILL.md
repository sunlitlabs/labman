---
name: shared-services
description: Use while building any feature in a Sunlit Labs app (Haven, Tabletop Hub, Delve, Switchboard, Printshop, LabMan, Playmark, or one made from laravel-starter) to notice code that should live in sunlitlabs/foundation instead of the app - invitations, roles and permissions, per-tenant modules, notifications and web push, API/MCP tokens, audit logs, uploads, UI components, Docker or health checks, or anything you are about to copy from another app. Covers how to decide, how to extract into the package, and how to record a candidate for later.
---

<!-- Managed by sunlitlabs/foundation (php artisan foundation:sync). Do not edit in the app. -->

# Shared services: spot it, then share it

The developer runs several Laravel apps on one baseline. Code that solves the same problem in two apps should be written once in **sunlitlabs/foundation** (local checkout: `C:\Users\xtrao\Development\Laravel\foundation`) and updated everywhere through `composer update`. Your job in every app session is to keep that happening: use what the package has, and notice what it should have.

## The sibling apps

| App | Local path | Default branch | Notes |
|---|---|---|---|
| Haven | `Laravel\haven` | `main` (work on `dev`) | multi-tenant homesteads, modules, laravel/mcp server |
| Tabletop Hub | `Laravel\tabletop-hub` | `main` (work on `dev`) | multi-tenant campaigns, plugins, web push |
| LabMan | `Laravel\labman` | `main` (work on `dev`) | single-site home-lab manager, own MCP server; Docker-only tests; public repo, so placeholders only |
| Playmark | `Laravel\youtube-manager` | `main` (work on `dev`) | Filament admin, Laravel Cloud |
| Printshop | `Laravel\printshop` | `main` (work on `dev`) | single-site label/receipt/document printing hub; site extensions, printer drivers, media inventory |
| Delve | `Laravel\delve` | `main` (work on `dev`) | roguelike game; live play over Reverb |
| Switchboard | `Laravel\switchboard` | `main` (work on `dev`) | central messaging hub (texts) other apps send through |
| laravel-starter | `Laravel\laravel-starter` | `main` (work on `dev`) | the template new apps start from |

Read a sibling's code freely to compare. Don't edit a sibling app unless the user asked, and never while another session is working in it. Extract to the package, then let each app adopt it on its own branch.

## While you build: the signals

Stop and run the decision below when any of these is true:

- You're about to **copy or re-type code from a sibling app**, or you remember solving this before somewhere else.
- The code has **no domain nouns** in it. Rename the app words (homestead, campaign, playlist, node) to "tenant" or "item": if it still makes sense, it is infrastructure.
- It is on the **usual list**: auth and approval flows, invitations and join links, roles and permission registries, per-tenant modules or plugins and their settings, notifications (mail, web push, in-app), API or MCP bearer tokens and scopes, audit or activity logs, file uploads and image handling, import/export, scheduled cleanup jobs, health checks, Docker and entrypoint steps, CSP and proxy handling, Blade/Livewire UI components (empty states, banners, modals, toasts, form fields).
- You're writing a **workaround for the platform** (Windows, Herd, FrankenPHP, Laravel Cloud, Composer) that the next app will hit too.
- You're adding a **Claude rule** that isn't about this app (workflow, design, testing habits). That goes in the package's `resources/claude/CLAUDE.md`, not the app's.

## Decide

1. **The package already has it**: use it, even if the app has its own copy. Delete the app copy in the same change when that is safe, or make it a thin subclass or wrapper (see "Adopting in an existing app" in the package README).
2. **A sibling app has it, or the package almost has it**: extract it now if it is small (an hour or so) and the current task touches it. Otherwise finish the task with the code written *at the seam* (below) and record a candidate.
3. **Only this app needs it so far**: build it in the app, at the seam, with a short `// shared-candidate: <why>` comment on the class. Record a candidate only if a second app is clearly going to want it.

When unsure, ask the user in one line: "This looks shareable (X does the same). Extract to foundation now, or log it?" Don't stall the task waiting for the answer. Carry on at the seam.

## Write at the seam

Code you suspect is shareable should move with a cut and paste later:

- Keep it in its own namespace folder (`app/Support/…`, `app/Invites/…`), not mixed into a domain service.
- Take the tenant, user and models as parameters, interfaces or config keys. Don't hard-code `Homestead::class` or a table name deep inside.
- Put the app-specific parts (labels, default roles, permission keys) in the caller or config, and keep the engine generic.
- Test it on its own, without the app's domain factories, so the tests can move too.

## Extract into the package

1. In `Laravel\foundation`: `git checkout dev && git pull`, then a `feature/<thing>` branch.
2. Generalise: `Sunlit\Foundation\<Area>\…`, models and tables configurable through `config/foundation.php` (keys deep-merge, so apps set only what differs), extension points as resolvers (`resolveUsing()`), hooks or config, never `if ($app === 'haven')`.
3. Opt-in and backwards compatible: nothing changes for an app until it calls or configures the new piece. Migrations ship as publishable stubs (`foundation:install` or `vendor:publish --tag=foundation-migrations`).
4. Tests under `tests/` (Testbench), plus `vendor/bin/phpunit` green. Then update `README.md` (the "What's inside" table and the adopting notes), the `sunlit-foundation` skill's table, and `CHANGELOG.md`.
5. Merge to `dev`, then `main`, and tag the next minor version (`v1.N.0`), then push with tags.
6. In the app you are working in: `composer update sunlitlabs/foundation` (on Windows, pass `COMPOSER_AUTH` built from `gh auth token` for the command if GitHub rate-limits). Replace the app copy, keep its tests green, and commit on the app's feature branch.
7. Tell the user which other apps hold a copy they could drop, or close the candidate issue with a comment naming them. Don't change those apps unless asked.

To try the change before tagging, add `{ "type": "path", "url": "../foundation" }` above the `vcs` entry in the app's `composer.json` and run `composer update sunlitlabs/foundation`. Revert `composer.json` and `composer.lock` before committing.

## Record a candidate

Candidates live as GitHub issues on the package, so every app's sessions share one list:

```powershell
gh issue list -R sunlitlabs/foundation --label shared-candidate        # check first: add to an existing one
gh issue create -R sunlitlabs/foundation --label shared-candidate --title "Shared: <thing>" --body-file <scratch file>
```

The body says: what it does, **where each copy lives** (`app/path/File.php` per app), how the copies differ, a proposed package API (class names, config keys), and what each app would delete. If you find another copy of an existing candidate, comment on that issue instead of opening a new one.

The package repo is **public**: no hostnames, IPs, names, tokens or customer data in issues. Use `example.test` and RFC 5737 addresses.

## Before you finish a task

Add one line to your final summary: **Shared:** what you used from the package, what you extracted, or what candidate you logged (with the issue link). Write "nothing new" if nothing applies. If the app has a feature tracker, put the same line in the progress note.
