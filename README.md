# LabMan Homelab Manager

> Built on [sunlitlabs/foundation](https://github.com/sunlitlabs/foundation), a small, public, MIT-licensed baseline shared by Sunlit Labs apps. It provides first-run setup, the admin resolver, security headers, the Docker entrypoint steps and the Caddyfile. Its only dependency is Laravel itself.

**LabMan Homelab Manager** (LabMan for short) is a self-hostable **heads-up display and manager for a home lab**. A dashboard to land on, two lists behind it:

- **Dashboard** (the home page): an overall "all systems operational / 2 items need attention" banner and a tile per service and server, each with an icon matched from its name. Click a service tile to open it, a server tile to copy its SSH command. Updates live.
- **Services**: name, domain, backend address and live health. Click one to open it (public URL, else backend URL).
- **Servers**: name, domain, address and live health. Click one to **copy its SSH command** (`ssh admin@192.0.2.5`).

**Icons** come from the public [Dashboard Icons](https://github.com/homarr-labs/dashboard-icons) library (Apache-2.0; the logos belong to their respective owners). Nothing is bundled: LabMan matches the service or server name to an icon (or you type an icon name), downloads it once through its own server and caches it, so your browser never contacts anyone else. A letter avatar shows when there is no match. Switch icons off under Settings > General, set `LABMAN_ICONS_FETCH=false` to stop all downloads, or give one item `icon: none`.

Plus a filter box (press `/`), a status summary, light/dark theme that follows your OS, and a layout that works down to phone width. Laravel 12, plain Blade, no JavaScript framework, no build step.

> Status: v0.3. Configure it in the admin UI or a YAML file, let an AI assistant manage it over [MCP](#mcp-model-context-protocol), sync with [Nginx Proxy Manager](#nginx-proxy-manager), and run [scripts](#scripts-run-history-and-server-users) on your machines over SSH, with an audit trail and a confirmation first.

## How the app is laid out

The menu (a side bar on a wide screen, a bar across the top on a phone) has one entry per thing you do, and every setting lives in the section of the feature it controls:

| Section | Pages | What is there |
|---|---|---|
| **Dashboard**, **Services**, **Links** | one page each | What you look at day to day |
| **Servers** | **All servers**, **Users**, **Scripts**, **Run history**, **SSH access** | Your machines and everything done on them. Click a server to copy its SSH command. **SSH access** has LabMan's key, the account it runs scripts as, the reachability check and the Copy SSH defaults |
| **Network** | **Zones**, **Proxies** (Nginx Proxy Manager), **DNS plan**, **AdGuard Home**, **Other dashboards** | How your network is laid out, and the services that publish it |
| **Deployments** | **Apps**, **Coolify resources**, **Connection** | Deploying your Coolify apps when you push to GitHub, and seeing what Coolify runs |
| **Settings** | **Overview**, **General**, **Access**, **Users**, **AI access**, **Import and export** | The site itself: title, icons and health-check timing; registration and who may see which page; accounts; API tokens; YAML |

Servers, Network, Deployments and Settings show their pages as tabs, with a dot for each integration that is connected and a count for accounts waiting for approval; pages below them (add, edit, details, previews) show a breadcrumb instead. **Settings > Overview** lists the settings pages. Step-by-step workflows (reviewing a run, reviewing an NPM push) hide the tabs and show a breadcrumb so they get the full width. People who are allowed to *see* the Settings or Users pages (see [Roles and visibility](#roles-and-visibility)) get a read-only version of those pages; the other sections, and the Servers tabs beyond the list, are admin-only.

## Quick start

You need Docker with the Compose plugin.

```sh
git clone <this repository> labman
cd labman
docker compose up -d --build
```

Open <http://localhost:8080>. A fresh install always redirects to the **setup wizard**, where you create the admin account, set the site title, choose the registration mode and who can see which screen, and optionally import a YAML file. There are no default credentials.

Everything that must survive upgrades lives in the `labman-data` volume (`/data`): the SQLite database, the generated application key, logs and sessions. Rebuild or recreate the container freely.

```sh
docker compose logs -f labman     # health-check rounds are logged here
docker compose down               # stop, keep your data
docker compose down -v            # stop and DELETE all data (back to the wizard)
```

### Plain HTTP and TLS

The container speaks plain HTTP on port 8080 and does not manage certificates. Put a reverse proxy in front for HTTPS and set `LABMAN_TRUSTED_PROXIES` to the proxy's address (or `*` if the container is only reachable through it) so LabMan sees the real scheme and client IP.

The copy button works over plain HTTP too: `navigator.clipboard` only exists in secure contexts, so LabMan falls back to a hidden textarea and `document.execCommand('copy')`.

## Configuration

### Environment variables

| Variable | Default | Purpose |
|---|---|---|
| `LABMAN_SETUP_TOKEN` | unset | If set, the setup wizard also demands this value. Use it whenever the port is reachable by anyone you do not trust. |
| `LABMAN_TRUSTED_PROXIES` | unset | Comma separated proxy IPs/CIDRs, or `*`. |
| `LABMAN_MCP_ALLOWED_ORIGINS` | unset | Comma separated browser origins allowed to call the MCP addresses besides LabMan's own. Non-browser clients send no `Origin` and are unaffected. |
| `APP_KEY` | generated | Normally leave unset: the entrypoint creates one in `/data/app.key` on first start (mode 600). Setting it overrides the file. |
| `DB_CONNECTION` | `sqlite` | `sqlite`, `mysql` or `pgsql`. |
| `DB_DATABASE` | `/data/database.sqlite` | SQLite file path, or the database name for MySQL/PostgreSQL. |
| `DB_HOST` `DB_PORT` `DB_USERNAME` `DB_PASSWORD` | unset | For MySQL/PostgreSQL. |
| `LARAVEL_STORAGE_PATH` | `/data/storage` | Laravel's storage directory (logs, sessions, compiled views). |
| `LOG_LEVEL` | `warning` | Logs go to stderr (`docker logs`). |

SQLite runs in WAL mode with a 5 s busy timeout so the web process and the monitor can share the file. See `.env.example` for a copy-paste template (placeholders only).

### Settings (admin UI or YAML)

| Setting | Meaning |
|---|---|
| title | Site title. |
| check_interval | Seconds between health-check rounds, minimum 5 (default 30). |
| timeout | Per-check timeout, 0.5 to 60 seconds (default 4). |
| ssh_user | Default user for Copy SSH. |
| ssh_target | `address` or `domain`: which name the SSH command connects to (domain only if the server has one). |

Registration mode (closed / invite only / open with admin approval / open), who may invite, and per-screen visibility are admin-UI/setup-wizard settings and deliberately not part of the YAML file, so importing a file can never loosen access.

### YAML import / export

Servers, services and settings can be managed as a file. Import upserts by `name` (add `--replace`, or tick "Replace", to also delete anything not in the file). Validation is all-or-nothing: if anything is wrong, nothing is imported and every problem is listed.

```sh
# put a file in the data volume, or mount one, then:
docker compose exec labman php artisan labman:import /data/labman.yml
docker compose exec labman php artisan labman:import /data/labman.yml --replace
docker compose exec labman php artisan labman:export /data/labman.yml
```

The same import/export is available under **Settings > Import and export** and in the setup wizard. A complete, commented example with placeholder data is in [`labman.example.yml`](labman.example.yml):

```yaml
settings:
  title: LabMan          # site title
  check_interval: 30     # seconds, minimum 5
  timeout: 4             # seconds, 0.5-60
  ssh_user: admin        # default user for Copy SSH
  ssh_target: address    # "address" or "domain"
servers:
  - name: nas
    address: 192.0.2.10  # IP or hostname checked
    domain: nas.example.com
    group: Storage
    ports: [445]         # extra TCP ports to check besides SSH
    ssh_user: deploy     # overrides settings.ssh_user
    ssh_port: 22
    notes: ""
services:
  - name: Wiki
    domain: wiki.example.com
    server: docker-1     # a server name, OR use address (exactly one of the two)
    port: 3000           # default 80, or 443 when scheme is https
    scheme: http         # http | https
    path: /              # must start with /
    group: Apps
    expect: 200-499      # healthy statuses: 200, 200-399,401 ... (default 200-499)
    health_path: /health # optional: request this instead of path for the health check
    icon: wikijs         # optional icon name; omit to guess from the name, "none" for no icon
    monitor: true        # false hides the status ("not monitored")
    check_tcp: true      # an open port counts as up even if the web check fails
    verify_tls: true     # applies to the public (domain) check only
    public_check: true
    websockets: false    # informational for now
    notes: ""
```

Messages number entries from 1 (`servers[1]: 'name' is required`) and name the entry once it has a name (`server 'nas': port 99999 is outside 1-65535`).

## MCP (Model Context Protocol)

LabMan is an MCP server, so an AI assistant (Claude Code, Claude Desktop, any MCP client) can use it. There are two addresses (both Streamable HTTP, JSON responses):

| Address | Who | What it can do |
|---|---|---|
| `POST /mcp` (personal) | anyone with an account | reads what that person can see in LabMan: `list_services`, `list_servers`, `list_links`, `get_status`, `get_settings`. Changes nothing, whoever connects. |
| `POST /mcp/system` (system) | administrators | everything an administrator can do in the UI |

**Settings > AI access** switches each address, and sign-in (OAuth), on or off. Nothing about this is set in the environment. A client authenticates with a **bearer API token** or by signing in (below). Admins create tokens on that page; everyone else creates their own read-only token under **AI access** in the top bar. A token is shown once and only its SHA-256 hash is stored.

```sh
# read-only, as yourself
claude mcp add --transport http labman https://labman.example.com/mcp --header "Authorization: Bearer lm_xxxxxxxx"
# administration (a system access token)
claude mcp add --transport http labman-system https://labman.example.com/mcp/system --header "Authorization: Bearer lm_xxxxxxxx"
```

**Claude custom connector (OAuth).** Instead of a token, Claude (claude.ai, desktop, mobile) can connect with a sign-in: with a public https `APP_URL` and sign-in switched on, add a custom connector in Claude with one of the two addresses, sign in to LabMan and approve it. The connector acts as the person who approved it, and the system address still needs that person to be an admin. Approved apps are listed (and can be disconnected) at `/connected-apps`, and admins see everyone's at `/admin/connected-apps`. API tokens keep working next to it. This is `laravel/mcp` plus `laravel/passport`, wired by `sunlitlabs/foundation`; the signing keys are generated into the data volume on first start (or set `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY`). Old tokens and codes pile up in the database: run `php artisan passport:purge` now and then.

Two kinds of token:

| Token | Tools |
|---|---|
| personal | the five read tools above, on `/mcp` only |
| system access | works on both. On `/mcp/system`: the read tools and `export_yaml`; `run_health_check`; `create/update/delete_server`; `create/update/delete_service`; `create/update/delete_link`; `update_settings` (including registration mode and per-screen visibility); `import_yaml` (with `dry_run` and `replace`); `list_users`, `create_user`, `update_user` (role, status, password reset), `approve_user`; invitations and site health; and the Nginx Proxy Manager tools below |

- Admin tools use exactly the same validation as the UI (shared code), so an AI cannot store an address, path or SSH user the forms would reject.
- Tool annotations mark what is read-only and what is destructive, so clients can ask you before deleting, replacing via import, or writing to NPM. The server instructions also tell the assistant to confirm those.
- **Everything you can do in the admin screens has a tool**, including the Coolify, NPM, AdGuard and scripts connections, API tokens, connected apps and notices. Only first-run setup, signing in, creating your first token and the AI access switches need a browser. An admin token can therefore make more tokens (`api_token_create`, which asks for `confirm`): treat it like your admin password, and check **Settings > AI access** if one leaks, since revoking it alone does not remove tokens it made. Credentials you give a tool pass through your AI chat; LabMan stores them encrypted and never returns them (a new API token is the one value returned, once).
- An admin token is only as strong as its owner: if the admin who created it is disabled or demoted it stops working. The "cannot demote or disable yourself / the last admin" guards apply to the token's owner.
- Rate limited (120 calls a minute per user). Browsers' `Origin` header is checked against `APP_URL`, localhost and `LABMAN_MCP_ALLOWED_ORIGINS` (DNS-rebinding protection). A signed-in browser session is **not** a credential for either address.

## Vault

**Settings > Vault** holds the logins and tokens LabMan uses, each with a name: Nginx Proxy Manager, AdGuard Home, Coolify, GitHub and the scripts repository. Each connection page has a list to pick one, and **+ New** adds one without leaving the page. Changing a credential changes it everywhere it is used, and one in use cannot be deleted. Secrets are encrypted with the application key and never shown again, exported or returned over MCP (`credential_list`, `credential_save`, `credential_delete`; the connection tools take a credential name). Over MCP, using a saved credential with an address it has not been used with needs `confirm`. Node tokens stay on the node form.

## Nginx Proxy Manager

**LabMan is the source of truth.** With "Update NPM automatically" on (the default once NPM is connected), a change to a service, to the address of the server it runs on, or to the certificate chosen for a kind of domain is sent to NPM straight away, after the page has been saved: the matching proxy host is updated (domain, forward target, websockets, certificate), or created when it does not exist yet. Only what LabMan owns is written, an automatic update never deletes anything in NPM, and a failure is shown on the NPM page and as a notice (the change in LabMan is kept). Switch it off and the guided sync and the push preview still work by hand. Your domains and their certificates live on this page too, under Domains and certificates; picking a different certificate for local or public domains moves every proxy host of that kind to it.

Connect LabMan to your Nginx Proxy Manager (NPM) under **Network > Proxies** (tested against NPM 2.17). Paste any page of NPM's web UI (the address is cut back to host and port), enter an NPM user's e-mail and password, and LabMan logs in to prove it works. NPM has an API but no permanent API keys: it issues short-lived tokens in exchange for an account's e-mail and password, which is why LabMan has to keep the login (encrypted). Create a dedicated NPM user for it with permission to manage proxy hosts only. Use a dedicated NPM user; accounts with two-factor authentication are not supported. The login is stored **encrypted with the application key** in `/data`, and is never displayed again, exported to YAML, or returned by an MCP tool.

Everything is **preview first, then apply what you tick**:

- **Local and public domains**: if you use one domain at home and another from the internet, list them on the Nginx Proxy Manager page under Domains and certificates (or `local_domains` / `public_domains` in the YAML; several each, nothing is assumed when empty) and pick the NPM certificate for each. A service then has a `domain` (the primary, usually local one, which clicking opens) and an optional `public_domain`, each with its own proxy host and link. LabMan shows both, health-checks both (`local` and `public` checks: up if any passes, degraded if the backend is fine but a name fails), tells imported proxy hosts apart by which list their name falls under, files `wiki.<public>` under the same service as `wiki.<local>`, and gives a proxy host it creates the certificate you chose for that kind of domain (with SSL forced).
- **Several names, add / remove**: the domain lists in Settings, and the local and public name lists on a service (and the name list on a server), are add / remove lists. In Settings one entry per list is the **default**; on a service or server, **Add** pre-fills `<name as a host label>.<default domain>` (Jellyfin -> `jellyfin.home.example.com`) and the first entry is the primary name (what clicking opens, what NPM links to). Further names are saved as `extra_domains`, shown everywhere, and health-checked (`local 2`, `public 2`, ...); NPM sync only links the primary names.
- **Suggested local names (opt-in, off by default)**: with a default local domain set, the NPM wizard has a switch ("Also suggest local domain names...") that adds one row per service and server that has no local name, built from its name; ticked rows are saved in LabMan only, and a later sync can then create their proxy hosts. The YAML export has the same switch (Settings > Import and export, `labman:export --suggest-domains`, or `suggest_domains` on the MCP `export_yaml` tool), which only affects the file. A suggestion is never one that another item already has.
- **Guided sync (the wizard)**: connecting for the first time takes you straight to *Match up with NPM* (also reachable any time from the NPM page, and per service from its edit page). It compares both sides once and groups the results: proxy hosts with no service, services that match by domain but are not linked, linked pairs whose settings differ, and services with a domain but no proxy host. Each row has a default already chosen: add new hosts as services, link matches, take NPM's values for differences (it is what really routes traffic) and leave "in LabMan only" services alone. The defaults change only LabMan; writing to NPM is always an explicit choice per row. It applies through the same fingerprint check as the previews below, so a change made anywhere since the page was shown refuses the whole apply.
- **Import (NPM → LabMan)**: lists every proxy host and what would happen to your services: *new service*, *update*, *in sync* or *skipped* (wildcard domains, unusable forward targets). Only fields NPM owns are touched on an existing service (scheme, port, backend, websockets, domain, the link). A forward host that equals a server's address links the service to that server. NPM is never written to.
- **Push (LabMan → NPM)**: for each service with a domain, shows a diff against its proxy host (`forward_scheme`, `forward_host`, `forward_port`, websocket upgrade, and adding the domain name) and offers to create proxy hosts that do not exist yet (unticked by default; created without SSL, add a certificate in NPM). Updates are partial: SSL, certificates, access lists and everything else in NPM are left alone.
- A service is linked to its proxy host by NPM host id (stored on first import/push) or by its domain.
- **Safety:** each previewed item carries a fingerprint. Apply recomputes the plan and refuses any item whose fingerprint changed (an edit in LabMan *or* in NPM since you looked), applying nothing. **LabMan deletes in NPM only a proxy host it created itself** (it keeps a list), only once nothing asks for it any more, only as a previewed item you tick (never ticked for you, never by an automatic update), and only if the host is still in NPM under the name LabMan gave it.

The same two-step flow is available to MCP clients (`npm_import_preview` / `npm_import_apply`, `npm_push_preview` / `npm_push_apply`), plus `npm_get_connection`, `npm_set_connection`, `npm_test_connection` and `npm_remove_connection`. Apply tools take the `key` and `fingerprint` copied from the preview.

**Zones over MCP.** All of these are admin tools, validated by the same code as the screens, and none returns a password or token. `list_zones`, `create_zone`, `update_zone` (only the settings you give change; certificate policy is merged), `delete_zone` (the default zone and a zone with servers are refused), `assign_server_zone`, `zone_for_address` (which zone a network block suggests), `set_service_zone` (a service own zone, certificate choice and "also publish in" list; `create_service` and `update_service` take the same `zone`, `certificate` and `publish_in` arguments). When an apply finds an item already in the wanted state (automatic updates did it since the preview), it reports it as already up to date instead of refusing the batch. Every `npm_*` tool above also takes an optional `zone` (name or id): without one it acts on the default zone and, when there are several zones, says so in a `hint`. `npm_preview_all` is one grouped preview (a section per proxy, each item with a key, fingerprint, a plain-language summary, warnings and errors; an unreachable proxy shows its own error), and `npm_apply_all` applies the approved items to their own zones (one proxy failing does not stop the others; an item that changed since the preview, or has an error, is refused). Certificates: `npm_list_certificates` (a proxy certificates with days left, plus where each host name stands) and `npm_match_certificate` (which certificate a name would get and why; nothing is requested). Mirrors: `list_mirrors`, `mirror_preview` (apply with `npm_push_apply`), `forget_mirror` (stops tracking an orphan; nothing is deleted in NPM; a delete goes through the push preview and apply). DNS: `dns_plan` (records and conflicts as JSON, or as a readable plan, hosts list or AdGuard rewrites) and `dns_set_owner` (settle a domain or name two zones both want). Every result ends with a short `next` saying what to do from there, and applies made over MCP appear in the zone "What changed" log as "MCP (token name)".

## Scripts, run history and server users

LabMan runs scripts on your machines itself, over SSH. It replaces Semaphore: the scripts live in a git repository, LabMan pulls them, and every run is recorded.

**The scripts repository.** Under **Servers > Scripts** give the address of a git repository (public needs no token; a private one needs a read-only access token). It holds one folder per script under `scripts/<key>/`: `script.yml` (name, description, category, `shell: sh|bash`, `changes`, `sudo`, `dry_run`, `run_as`, `timeout`, `params`) and `run.sh`. LabMan checks the repository for new commits whenever you open the scripts, start a run or list scripts over MCP (no timer; a run always uses the newest commit, and if git cannot be reached it says so and uses the last copy); a script that does not parse is listed as *Not usable* with the reason. A starter set (system info, package updates, reboot, Laravel and Docker Compose updates, service restart, journal errors and more) lives in the companion `labman-scripts` repository; its README documents the format. Scripts never reach a machine except through a confirmed run, but anyone who can push to the branch can change what runs, so protect it like the machines themselves.

**SSH.** LabMan makes its own ed25519 key (**Servers > SSH access**; the private half is stored encrypted and never shown). Put the public key in the `authorized_keys` of the SSH user on each machine (the server's run user, else the default run user from the settings; this is separate from the Copy SSH user). Host keys are trusted on first use and then checked against `storage/app/known_hosts`. For scripts that `sudo`, the user needs passwordless sudo (`sudo -n`).

**Checking access.** **Check SSH access to all servers** on the Scripts page (or the `ssh_check` MCP tool) logs in to every server, reports the account it connected as and whether passwordless sudo works, and explains what is wrong when it cannot (key refused, host key changed, unreachable). It changes nothing and is not recorded as a run.

**Running.** Pick a script, choose the targets from your server list (single servers, or whole groups including machines added later), fill in its parameters and choose a dry run when the script has one. LabMan then shows exactly what will run (script, commit, machines, values, mode) and only starts after you confirm. Machines run one after the other; the page follows the output live and a run can be stopped. On the **Servers** page, tick servers and choose **Run a script on the selected servers**.

**Auditing.** Every run is kept under **Servers > Run history**: who started it (a user, or the MCP client's token), from where, when, the repository commit and checksum, the exact script text that was sent, the values, and per machine the result, exit code and output (capped at 1 MB). Runs are never deleted, so you can always see what a past run really did. A confirmation is bound to the repository commit you reviewed: if the repository moved meanwhile, the run is refused and you review again.

**Updating a service.** On a service's edit page, under **Update**, pick the script that updates it and the values it needs (`NAME=value` lines). An **Update** link then appears on the service list and opens that script's run form already aimed at the service's server, with the values filled in; you review and confirm like any run.

**Machine users.** **Servers > Users** is a feature of LabMan, not a script: define an account once (login name, full name, shell, sudo, SSH public keys, enabled) and say where it lives: every machine, groups, or single servers. LabMan first runs a **preview** (a dry run over SSH that lists exactly what it would create, change or take back on each machine), and only an **apply** made from a fresh preview (under two hours old, and refused if the users changed since) changes anything. LabMan only manages what it created: its keys sit between marked lines in `authorized_keys` (your own keys are untouched), sudo is a file `/etc/sudoers.d/labman-<name>` checked with `visudo`. It never deletes an account: disabling or unassigning a user removes the keys and sudo LabMan gave it, and (only for accounts LabMan created) sets a nologin shell and expires the account, keeping the home directory. It refuses system accounts (uid under 1000, root) and the account LabMan itself connects as.

Over MCP the same things exist as tools (`scripts_*`, `ssh_key_*`, `machine_user*`, `machine_users_preview`/`apply`). Running a script or applying users needs `confirm: true`, which an AI client must only set after the user approved exactly that run.

## Links

**Links.** For pages that are not services or servers (a network controller, a cloud dashboard), use **Add link** on the **Links** tab (next to Servers and Services; the dashboard has the same button). A link has a name, an http(s) address, an optional group, notes and icon; it appears as a tile on the dashboard, opens in a new tab and is never health-checked. Anyone who may see the dashboard can read the Links tab; only admins change links.

**The dashboard.** Tabs (**All**, **Services**, **Servers**, **Links**, with counts) narrow the view, and the search box (press `/`) filters whatever tab you are on, with the counts following the search. Every server, service and link has a **Show on the dashboard** switch on its form (and `on_dashboard` in YAML and over MCP): untick it for something that should not be a tile, for example a service entry for LabMan itself. A hidden item is only kept off the dashboard: it is still monitored, listed in the admin lists, synced to NPM and exported, and it does not count in the dashboard's status banner.

## The dashboard board, more addresses and families

- **Board:** groups are cards laid out next to each other (about 3 or 4 across on a wide screen), each with two columns of compact tiles, like Dashy. A group card holds items of every kind (services, servers, links) that share the group heading; items with no group get a card per kind. The All / Services / Servers / Links tabs and the search still narrow what shows.
- **More addresses:** a server or service can list further addresses, each with an optional label and domain (for example a PiKVM on LAN and on Wi-Fi). The main address stays the preferred one and drives the status. Each further address shows on the tile with its own status dot and link (its domain if it has one). A down further address never turns an item yellow, but if the main address is dead and another one answers the item shows as degraded rather than down. In YAML: `alternates: [{label, address, domain}]`; over MCP: `alternates` on the server and service tools. Further addresses are not written to DNS or Nginx Proxy Manager.
- **Same as:** give services the same "Same as" name (`family:` in YAML) and a card with two or more of them shows one tile, with a status dot per member and the worst state on the tile. For example, one Nginx Proxy Manager per zone.
- **Zone badges:** in a zone's settings, "Show zone badges to people on this network" turns on, for anyone opening the dashboard from an address in that zone's network blocks, a zone badge on each item and a Groups / Zones switch that arranges the cards by zone (most trusted first). Leave it off for zones that do not need it. Admins can preview with `/?indicator=1`.
## Nodes (a dashboard inside each zone)

The same image also runs as a **node**: a small read-only dashboard for one network zone, with no sign-in, no admin pages and no health checks of its own. The main LabMan keeps it up to date by pushing, after every health-check round, the zone's services, servers and links with their current status. Give the node its own domain by listing it as a service in the main LabMan.

On the node's host, start the container with two extra variables (everything else is the same as the main install):

```yaml
services:
  labman-node:
    image: ghcr.io/sunlitlabs/labman:latest   # or build from this repository
    environment:
      LABMAN_MODE: node
      LABMAN_NODE_TOKEN: <a long random secret, at least 16 characters>
    ports: ["8080:80"]
    volumes: ["./data:/data"]
```

In the main LabMan open **Network > Other dashboards > Add node**: give the node's address (for example `http://192.0.2.60:8080`), the same token, and the zone it shows. LabMan sends the dashboard right away, then keeps it current. **Send now** pushes on demand; the list shows whether the last push worked and why not. In MCP: `node_list`, `node_save`, `node_push` and `node_remove`.

- A node accepts pushes only with the token, and every page other than the dashboard answers 404. What is pushed contains no connections, tokens or users (see `app/Node/NodeSnapshot.php` for the exact fields); it does include the zones' network blocks, so the node can show zone badges to the people who ask for them.
- The status on a node is the status the main LabMan measured. If the main server stops pushing, the node's dots turn stale after a few minutes rather than showing old results as fresh.
- A node does not yet run checks from inside its own zone; that would catch services only reachable from there, and is a natural next step.
## Zones

**How zones work.** Servers belong to zones, and a service follows its server. Each zone can have its own proxy (an Nginx Proxy Manager), its own domains (for example `lab.example.com` inside, `example.dev` public) and its own certificate policy. A name belongs to the zone with the longest matching domain, and an exact tie is settled by picking an owner. To let people in one zone reach a host another zone publishes, by the same name, the first zone's proxy mirrors it. A lab with one zone sees no change anywhere. The quickest way in is the setup wizard (**Network > Zones**). Everything that changes a proxy is previewed first and applied only for the items you approve; a proxy host is deleted only if LabMan created it and you ticked that previewed item; secrets are never shown, exported or returned over MCP; and LabMan lists DNS records but does not write them. The paragraphs below cover each part.

**Zones.** A zone is a trust level that servers belong to (for example management, internal, LAN, external); higher levels are more trusted, and LabMan only ever uses the level to warn. Every install has one **Default** zone holding everything, and with one zone nothing else in LabMan changes. Add more under **Network > Zones**: each zone has a level, optional network blocks (to suggest a zone for a new server from its address), optional domains, and the address other zones forward to. Once there are two zones, the server form gets a Zone field and the service form an optional override (a service normally follows its server). Zones are in the YAML export and import (`zones:`, and `zone: <name>` on a server or service); a file without zones still imports. A name belongs to the zone with the longest matching domain (so `*.a.example.dev` beats `*.example.dev`).

**One proxy per zone.** Each zone can have its own Nginx Proxy Manager. On **Network > Proxies**, pick a zone (the Proxies list shows each one: connected or not, NPM version, host count, and drift) and connect, preview or apply for that zone only; a zone's proxy only ever sees the services of that zone. **Preview push to all proxies** (or import) shows one page with a section per proxy, each with its own switch; an unreachable proxy shows its error in its own section and the others still work. The default zone keeps the original connection and its two certificate choices; other zones create new hosts without a certificate until certificate policies arrive. LabMan still never deletes anything in NPM.

**Certificates.** Each zone has a certificate policy (**Network > Zones > edit**): what to do for a host with no certificate (use one that already covers the name, request one from Let's Encrypt with the HTTP or DNS challenge, or none), pins that say "always use certificate N for this domain", and whether the proxy sits behind a CDN or tunnel that terminates TLS publicly (an "edge-managed" zone: its certificates are origin certificates, never requested from Let's Encrypt, and never reused on a proxy that browsers connect to directly). A certificate that already covers a name is always chosen before a new one is requested; a wildcard covers exactly one label (`*.sub.example.dev` covers `a.sub.example.dev`, not `a.b.sub.example.dev`). A service can override the choice on its own form. The NPM page shows each host name as covered, expiring (under 21 days), missing or not covered, with a preview of the fixes. Nothing is requested while previewing: a request is made only when you apply a previewed change, once per set of names, and automatic updates never request one (they only attach an existing covering certificate to a host that has none). For the DNS challenge LabMan borrows the provider settings of an existing DNS-challenge certificate in NPM, sends them to NPM in that one request, and never stores the token.

**Mirrors.** A mirror is an entry in one zone's proxy that forwards to another zone's proxy for a name that other zone owns, so people on the inner network can use a publicly published name without going out and back. It is off by default: tick **Mirror the hosts of** another zone on a zone's page, or tick zones under **Also publish in** on a service (the service's setting wins). The mirror forwards to the other zone's **proxy address** (an IP or a stable internal name, never the public name, so it cannot loop through DNS) and keeps the original Host header, and SNI over HTTPS. The hop is HTTP, HTTPS with verification, or HTTPS without verification (for an origin certificate); automatic looks at how the other proxy serves the name and picks the safest that works, and the preview says why. A mirror needs its own browser-trusted certificate on the mirroring proxy (a wildcard it already has, or one the zone is set to request); without one it is not created and the preview says so. When the source changes (a new proxy address, websockets, a renamed service) the next preview proposes an update. LabMan deletes in NPM only a proxy host it created itself, never automatically: a mirror nothing asks for any more is listed as orphaned (**NPM > Mirrors**), and shows up in the push preview as a delete you can tick. If its host was edited in NPM so it is no longer the mirror LabMan made, it is not offered for deletion: remove it by hand, then forget it here. Proxy hosts LabMan created for services are handled the same way once the service no longer uses them. A lower zone reaching into a higher one is allowed but warned about, and so is a host that forwards to a server in a more trusted zone.

**Which names a mirror covers, and the direct hop.** A mirror covers only the names of the service that fall under the **mirroring zone's own domains** on the inside resolver (longest-suffix ownership, as the DNS plan decides it), because those are the names that zone's resolver answers with its own proxy. A name another zone owns and answers itself (for example the service's `app.example.me` when the Other zone's wildcard answers `example.me`) is left alone: no mirror host and no DNS change. Under **Also publish in**, the service form lists its names as checkboxes ticked by that rule; ticking a different set stores your choice (`names:` in `publish_in` in YAML, `names` in `set_service_zone` over MCP), while exactly the rule's own set is stored as no choice, so it keeps following the rule. The upstream setting also has **Direct**: the mirroring zone's proxy forwards straight to the service's own backend (address, port, scheme, WebSocket setting) instead of to the other zone's proxy, for when the mirroring zone can reach the service but not that proxy. The backend then sees the mirroring proxy's address as the client, so apps with a trusted-proxy list (Home Assistant, for one) need it added; the preview warns about it. A direct mirror over HTTPS does not verify the backend's own certificate. The DNS plan never gives one name two answers: when a mirror and a service or server record would answer the same name differently, it is flagged as a conflict (**duplicate name**) and neither record is written, until only one source wants the name. After an upgrade, mirror hosts LabMan made earlier for names that no longer qualify become orphans: the next push preview offers them for deletion (never ticked for you, and only if LabMan created them), and the AdGuard preview offers to update or delete the rewrites LabMan wrote for them.

**DNS plan.** The zones create DNS records, so **Network > DNS plan** lists them per resolver (read-only unless you connect AdGuard Home, below): the **inside** resolver on your network and the **public** provider. Each zone domain gets a wildcard pointing at the zone proxy (inside) or at the zone public address (public, set on the zone page); with split-horizon on, a zone public names are also answered inside by its proxy; each server gets a record at its own address (a suggested name when it has no domain); a service name a wildcard does not cover gets its own record; and each mirror name is answered inside by the mirroring zone proxy. Export it as a readable plan, a hosts-style list, AdGuard Home rewrites, or JSON (records with no answer yet are left out of the machine formats). Collisions are never guessed: when two zones list the same domain or use the same name, the page shows it, no record is made until you pick the owning zone, and then the other zone can be set to mirror the owner hosts. A more specific sub-domain zone always beats its parent by the longest matching suffix, with nothing to pick. A server record that hides a proxied name, a name stranded below a record of its own, a zone with no proxy address, and a mirror whose upstream name would resolve back to its own proxy are flagged. **AdGuard Home.** Under **DNS plan > AdGuard Home** you can connect your AdGuard Home (address and, if it has one, a login; stored encrypted and never shown again) and write the plan's **inside** records to it as DNS rewrites. It works like the NPM push: a preview lists every rewrite to add or to change (a name that already answers something else shows the old and new answer), you tick what to write, and anything that changed since the preview is refused. A change edits the existing rewrite in place (AdGuard Home's own update call, sent as a PUT, naming the rewrite exactly as AdGuard holds it, for example `*.example.me` from `192.0.2.5` to `192.0.2.10`). An AdGuard Home version too old to have that call is not worked around by deleting and re-adding: that item is reported as not applied, with the rewrite to edit by hand, and the other items are still written. LabMan keeps a list of the rewrites it wrote itself, and the preview offers a delete only for one of those that the plan no longer asks for (never ticked for you). It leaves every other rewrite alone (it only counts them), and rewrites written before this list existed are not on it. A name with several rewrites of the same type is skipped with the reason rather than guessed. The MCP tools are `adguard_get_connection`, `adguard_set_connection`, `adguard_test_connection`, `adguard_remove_connection`, `adguard_preview` and `adguard_apply`. Pushing the public records to a DNS provider is a later feature; a `DnsProvider` interface marks where one plugs in.

**One name per service (the zone ladder).** The simplest setup needs no mirrors: every service has one name, its zone decides which proxy answers it, and every client gets the same answer. List a shared domain (say `example.dev`) on the External zone as a public domain with split-horizon on and on the LAN zone as a local domain, then pick External as the owner of the domain on the DNS page. External's wildcard answers its own services, and each LAN service gets its own record pointing at the LAN proxy, so no proxy relays for another and mirrors become unnecessary (existing ones keep working; stop using them by removing the mirror rule). The zone decides exposure: a service's public name is published only when the zone lists its domain as a public domain (otherwise it is answered inside and the plan says **not public**), and a name outside all of its zone's domains is flagged **off zone name**. The plan also notes which services of other zones sit under a public wildcard (they stay unreachable from the internet while the zone's proxy has no host for them). The **Firewall ladder** section of the DNS page (and the `zone_ladder` MCP tool) lists, per zone, the proxies it may reach (its own and every lower-level zone's) and the ones it must not, to compare with your firewall, and can test from where LabMan runs which proxies accept a connection. LabMan never changes a firewall. Per-service NPM access lists and forward-auth are not managed by LabMan yet.

**Zones overview and setup wizard.** **Network > Zones** shows one card per zone, most trusted first: its proxy status (connected, unreachable or none, remembered from the last check so the page opens at once; **Refresh proxy status** asks the proxies again), its domains, how many servers and services it holds, certificate coverage and drift, and any issue with its fix beside it (connect a proxy, set a domain, see the certificates, preview the push). A zone's own page lists its servers (with a move control and a suggestion when a network block matches the address), its services, the issues, the option to let another zone mirror it, and **What changed**: every apply to that zone's proxy with the time, who applied it (or "automatic update"), and what happened. The **setup wizard** (Zones > Set up zones) has five steps (name the zones from a template or by hand, place the servers with network-block suggestions, connect each proxy, set each zone's domains and certificate choice, review); each step saves straight away, can be skipped, and can be revisited in any order. The review screen for pending proxy changes reads each item as a sentence ("Add wiki.example.dev to the LAN proxy, forwarding to ...") with the raw changes behind a toggle; warnings sit next to the line they affect, and a new host that would be created broken (for example a pinned certificate the proxy does not have) is shown as an error and cannot be applied. On the service form, the resulting address, the zone and the other zones it will also be published in update as you type.

## Times and time zones

LabMan stores and exchanges every time in UTC (database, API, MCP, node snapshots). Pages show times in your zone: the one saved under **Your settings** (your name in the top bar), else the one your browser reports, else UTC. "15 minutes ago" stays current while the page is open; hover over it, or tap it, for the exact date and time. On Deployments the version now deployed says how long ago it went out. All of it comes from [sunlitlabs/foundation](https://github.com/sunlitlabs/foundation) (`<x-foundation::time>`, wrapped by `<x-when>` for the relative form). An existing install needs only `php artisan migrate` (the container does it on start): the stored times were UTC already.

## Install as an app

LabMan is a progressive web app. Open it over HTTPS (or `localhost`) and use your browser's **Install** option (Chrome and Edge show an install icon in the address bar; on iOS use Share, then Add to Home Screen). It then opens in its own window with the LabMan icon. The app is named after the site title in Settings. Its service worker caches nothing, so you always see live status and never a stale or signed-in page from a cache.

The logo is drawn by `node tools/make-icons.mjs`, which rewrites `public/favicon.svg` and the PNGs in `public/app-icons/` (no dependencies).

## How health checks work

Checks run in the background, never when a page loads. `php artisan labman:monitor` is a resident loop started by the container entrypoint (and restarted if it exits); it re-reads the settings every round, so changing the interval needs no restart. Results are stored in the database; the pages render what is stored and the browser polls a small JSON endpoint (`/status`) every interval.

Checks use **IPv4 only**: names are resolved to their A record, so a host with a broken or missing IPv6 route is not reported as degraded. (An address you typed as an IPv6 literal is still used as typed for TCP checks.)

- **Server**: a TCP connect to the SSH port (default 22, switch off with `check_ssh: false`) plus each extra port. A server with a domain is also reached by that name (the same first port), so the tile shows a dot for the name and a dot for the address; a name that fails while the address answers makes it `degraded`, like a service. `up` = all connect, `degraded` = some, `down` = none, `unknown` = not checked yet.
- **Service**: it is **up when any check passes**:
  - the web check: an HTTP(S) GET to `scheme://address:port/health_path` (`health_path` falls back to `path`), healthy when the status is inside `expect` (default `200-499`, i.e. anything but a server error: login pages answering 401 and API-only apps answering 404 on `/` are running). `expect` takes a list, e.g. `200-399,401`. Backend TLS is **not** verified and redirects are **not** followed. For a service with a domain the request is also sent with `Host: <domain>`, which is what name-based reverse proxies and apps such as Nextcloud need;
  - an **open backend port** (`check_tcp`, on by default): an app that answers oddly but is plainly listening counts as up;
  - the **public address** (`public_check`, `https://<domain><path>` with certificate verification unless `verify_tls: false`): if LabMan cannot reach the backend (another VLAN, a firewall) but the public name answers, the service is up.
  - `degraded` only when the backend is up but the public check fails (proxy or DNS broken); `down` only when nothing passes. A service with no address is `down` ("no address").
- **Hide a status you cannot get right**: untick *Monitor* on a service or server (`monitor: false`). It stays listed as "not monitored", costs no checks and is not counted in the totals.
- **Diagnose** (admin, on a service's edit page, or the `diagnose_service` MCP tool) probes one service several ways at once: the port, http and https, with and without the domain as `Host`, a set of likely health paths (plus the known one for common apps such as Jellyfin, Plex, Sonarr, Grafana, Home Assistant, Proxmox), and the other common web ports on the same address. It then says what is wrong ("connection refused: nothing is listening on that port", "timed out: usually a firewall or VLAN rule", "answers on :8443 over https") and offers settings that would make the check pass; nothing changes until you press Apply.
- Each check records a label (`backend`, `public`, `ssh :22`, `tcp :445`), pass/fail, milliseconds and a detail such as `HTTP 200`, `HTTP 500 (expected 200-499)`, `timed out`, `connection refused`, `certificate: ...`.
- All checks in a round run concurrently (non-blocking sockets with `stream_select` for TCP, Laravel's `Http::pool` for HTTP), each bounded by the timeout, so a dead or slow host costs one timeout for the whole round, not one per host. A failing round is logged and the loop carries on.
- Limitation: if a host is given by *name*, the DNS lookup happens before the timeout applies and is bounded by your resolver.
- Stored results older than three intervals (minimum 60 s) are shown as `(stale)`, so a stopped monitor is visible.

## Roles and visibility

Three kinds of visitor: **guest**, **user**, **admin**. For each of the four screens (Services, Servers, Settings, Users) an admin chooses who may *see* it: everyone, signed-in users, or admins only. Defaults: Services and Servers = signed-in users; Settings and Users = admins only.

- The rule is enforced on the server by middleware/gate on every route, including the JSON status endpoint (which only includes the sections the viewer may see). Hiding a link is never the only protection.
- Guests are redirected to the login page; signed-in users without access get 403 (JSON callers get 401/403).
- **Editing is always admin-only**, whatever a screen's visibility. A non-admin who may see Settings or Users gets a read-only page.
- Admins can create and disable users, change roles, approve pending accounts and reset passwords. An admin cannot demote or disable themselves, nor the last active administrator. Disabled users are signed out on their next request.
- Registration modes: **closed** (nobody signs up on their own), **invite only**, **open with admin approval** (the default; pending accounts cannot sign in) and **open**.
- **Invitations**: admins make invitation links under **Settings > Invitations** (with an email when a mailer is configured, or shared by copy, mail or text message). An invited person gets an active account whatever the sign-up mode. **Settings > Access** can let everyone with an account invite too, with a limit per person (except while sign-up is closed: then only admins invite). Each link makes one account.
- **Passwords** may contain any characters (symbols, spaces, unicode) up to 255 characters and are never trimmed or altered, so a password-manager-generated password works. They are hashed with **argon2id** (bcrypt silently ignores everything past 72 bytes); accounts created with an older bcrypt hash keep working and are upgraded the next time they sign in.

## Security notes

- **Claim risk on a fresh install.** Until the setup wizard has been completed, *anyone who can reach the port can create the administrator*. Finish setup before exposing the service, or set `LABMAN_SETUP_TOKEN` so the wizard needs a secret only you know. After the first admin exists, `/setup` is gone (404) permanently; the lock is re-checked inside the transaction that creates the admin so two simultaneous submissions cannot both win.
- No default credentials, no secrets in the image or repository. The application key is generated into the data volume (keep it in your backups: it protects sessions and cookies).
- Passwords are hashed with Laravel's hasher; sessions and CSRF protection are Laravel's; login attempts are throttled per email + IP (5 per minute); every Blade output is escaped (a service named `<script>` is shown as text; there is a test for it).
- A strict `Content-Security-Policy` (no inline scripts or styles), `X-Frame-Options: DENY`, `nosniff` and `same-origin` referrer policy are sent on every page.
- Everything an admin types is validated: hosts/IPs (IPv6 allowed), ports 1-65535, paths start with `/`, domains are host names, and the SSH user may only contain letters, digits, `_`, `.` and `-` and must not start with `-`. The SSH command is built only from those stored fields, so a pasted command cannot smuggle options or shell syntax.
- **Admins can make the server connect to any address they enter.** Health checks connect only to addresses stored by admins, but that includes internal ones, and failure details (such as `connection refused`) are shown to everyone who may see the page. Treat the admin role as trusted, and consider who you give the Services/Servers screens to.
- **MCP tokens are powerful.** An `admin` token can change servers, services, settings (including who can see what), users and your NPM proxy hosts. Treat it like an admin password: create one per client, prefer `read` scope when that is enough, revoke it under Settings when done, and put LabMan behind HTTPS before using tokens over a network (a bearer token sent over plain HTTP can be sniffed). Switch off what you do not use under **Settings > AI access**.
- **Script runs are the most powerful thing here.** An admin (or an admin MCP token) can run scripts as the run user (and with sudo) on your real hosts, and anyone who can push to the scripts repository changes what those scripts do. Every run needs an explicit confirmation, host limits and variables are validated, and read tokens cannot run anything, but you are still handing out the ability to run your automation: use a dedicated, limited Semaphore user and keep admin MCP tokens few.
- The NPM login in LabMan is encrypted at rest with the application key. Anyone who can read both the database and `/data/app.key` can decrypt it, so protect and back up the volume accordingly, and give LabMan its own NPM user.
- The container runs as an unprivileged user (uid 10001); the only writable location is `/data`.

## Architecture

| Piece | Where |
|---|---|
| Health engine | `app/Monitoring`: `TcpProbe`, `HealthChecker`, `Verdict` (pure state logic), `StatusView` |
| YAML config | `app/Config/YamlConfig.php` |
| Navigation | `app/Support/Nav.php` (one list feeding the top bar, the tabs and the overview), `AdminController` (overview), `resources/views/layouts/admin.blade.php` (the tab strip) |
| Access rules | `app/Support/Access.php`, middleware `screen:` and `admin`, gates `view-screen` / `admin` |
| Setup wizard | `app/Http/Controllers/SetupController.php`, middleware `RedirectToSetup` (from sunlitlabs/foundation, configured in `config/foundation.php`) |
| Shared validation | `app/Domain` (`ServerInput`, `ServiceInput`, `SettingsInput`, `UserAdmin`): used by the forms **and** the MCP tools |
| MCP servers | `app/Mcp` (`LabManServer` for `/mcp`, `SystemMcpServer` for `/mcp/system`, the tool definitions and `ToolAdapter` that serves them through laravel/mcp), `routes/ai.php`, the `labman-token` guard (`ApiToken::userFor`) |
| Invitations and sign-up | `sunlitlabs/foundation` (`Invitations`, `Signup`), with LabMan's own pages in `resources/views/vendor/foundation` |
| Nginx Proxy Manager | `app/Npm`: `NpmClient`, `Connection` (encrypted login), `NpmSync` (plan / fingerprint / apply) |
| Scripts and machine users | `app/Scripts` (`ScriptRepo`, `Script`, `Params`, `Payload`, `Runner`, `SshTransport`, `SshKey`), `app/Machine` (`UserSync`, `MachineUserInput`, `PublicKey`), `resources/remote/users.sh` |
| Commands | `labman:monitor`, `labman:check`, `labman:import`, `labman:export` |
| Frontend | `resources/views` (Blade), `public/css/labman.css`, `public/js/labman.js` (no build step) |

The image is built on **FrankenPHP** (Caddy + PHP in one binary): a single small process serves the app with compression and good defaults, instead of an nginx + php-fpm + supervisor stack. It is a multi-stage `Dockerfile` (default target `runtime`, plus a `test` target) on the Alpine variant, roughly 400 MB.

### Dependencies

Runtime: `laravel/framework` (the application framework; its bundled HTTP client does the HTTP checks and talks to NPM) and `symfony/yaml` (reading and writing the YAML config). The MCP server uses `laravel/mcp` and `laravel/passport` (OAuth sign-in), through `sunlitlabs/foundation`, which also provides invitations (and pulls in `laravel/sanctum`, unused here). Development only: `phpunit/phpunit` (tests) and `mockery/mockery` (needed by Laravel's console test helpers). No front-end packages, no starter kit, no admin framework.

## Unsaved changes

A form that can lose input asks before you leave it: add `x-unsaved` to the `<form>` (or to a wrapper, when its
fields sit outside it). Fields that lose nothing get `data-unsaved-ignore`, Cancel links `data-unsaved-discard`, and
buttons that submit another form over unsaved input `data-unsaved-confirm`. The guard is sunlitlabs/foundation's;
`labman.js` attaches it because there is no Alpine here, and `partials/unsaved.blade.php` gives its script the CSP
nonce. A script that changes a guarded value without an input event has to call `markChanged()`.

## Development and tests

PHP is not needed on the host; everything runs in Docker.

```sh
docker build --target test -t labman-test .
docker run --rm labman-test
```

The suite (PHPUnit) covers the setup wizard and its lock-out, the four screens x three roles (including the JSON endpoint), registration modes and approval, user administration guards, YAML validation messages, health-state logic against real local endpoints (PHP's built-in server and TCP listeners: redirect = answered, `expect` ranges, degraded via a failing public name, dead hosts not blocking), input validation, and HTML escaping. For MCP it covers token authentication and scopes, the protocol (initialize, errors), OAuth connectors, every tool, and the token UI. For scripts it uses a real git repository per test and a fake SSH connection: the catalog, the confirmed run flow, the audit trail, the per-server SSH check, the run user and the machine-users preview and apply. For NPM it covers connection handling and encryption, import and push plans, apply, stale-preview refusal and the guarantee that nothing is ever deleted, against an in-memory fake NPM whose responses were recorded from a real NPM 2.17 container.

Useful one-offs against a running container:

```sh
docker compose exec labman php artisan labman:check     # one round now, printed as a table
docker compose exec labman php artisan labman:monitor --once
```

## Roadmap

Done: Nginx Proxy Manager import and push, an MCP server (v0.2); a scripts runner with run history and server users, replacing Semaphore, and no Ansible inventory any more (servers and groups are organised in LabMan only); dashboard links, per-service updates, and zones with per-zone proxies, certificate matching, mirrors, a DNS plan, a setup wizard and MCP tools.

2. **More NPM coverage**: redirection hosts, streams and 404 hosts. (Deleting a proxy host that LabMan created is done: it is previewed and needs a tick.)
3. **MCP**: finer-grained token scopes (per tool group), and resources/prompts for common workflows.
4. **DNS**: push the public records to a DNS provider (a `DnsProvider` interface marks where it plugs in; AdGuard Home is done for the inside records), and an inside record for a lower zone to reach a higher zone's hosts directly.
5. Later ideas: websocket-aware checks (the `websockets` flag is informational today), notifications on state changes, history graphs.

## License

[MIT](LICENSE)

**Per machine.** Open a machine under **Servers > Users** to **scan** it: LabMan lists every account people log in with (uid 1000 and up), with sudo, SSH key count and whether LabMan made it, so extras are visible. Tick accounts LabMan did not make to queue **take access away** (every SSH key removed with a copy kept beside the file, sudo rights removed, nologin shell, expired; the account and its home directory stay). Queued items go through the same preview and apply as everything else, and the Apply button is on that machine's page.

**Who is where.** The **Servers > Users** page is a table of accounts against machines. **Scan** (all or ticked machines, with live progress), tick who belongs where and save, then preview and apply. An account found on a machine can be added to LabMan (with the keys and sudo it has there, on that machine only) or queued to lose its access. **Stop managing** makes LabMan forget a user without touching any machine.

**Deleting proxy hosts.** LabMan deletes in NPM only a host it created and recorded, and only when you tick it. When you delete a service, its page (and the MCP `delete_service` tool, with `delete_proxy_hosts`) offers to delete that service's hosts too. Hosts left unused for any other reason are listed, unticked, in the push preview, and the guided match-up links to it. A host renamed in NPM, or one LabMan did not create, is never offered.

**Names on proxy hosts.** **Network > Proxies > (a proxy) > Names on hosts** lists every proxy host of that zone with its names: tick a name to take it off, or type a name to add to a host, then review. The review is the push preview, so you see the exact change and only what you tick there is written; the host keeps its other names and its certificate. LabMan refuses to remove a name a service or mirror still uses or a host's only name, and to add a name another host already serves (it warns when the host's certificate does not cover a new name). LabMan keeps a record of the names it added: the first full preview of a zone also puts on record every name currently on a host LabMan keeps track of (one it created, a mirror, or one a service is linked to), and from then on a recorded name that nothing uses any more is offered in the push preview for removal, unticked. Over MCP, `npm_push_preview` and `npm_push_apply` take `remove_names` and `add_names` (each a list of `{host_id, domain}`; pass the same lists to both).

## Deployments through Coolify

LabMan can deploy your [Coolify](https://coolify.io) applications when you push to GitHub. Whoever pushes needs no access to LabMan, Coolify or your network: LabMan looks at the branch itself (every 10 seconds by default, with conditional requests that cost nothing when nothing changed).

1. **Deployments > Connection:** Coolify's address and an API token with only the `read` and `deploy` abilities (Coolify must have API access enabled), plus a fine-grained GitHub token with read-only **Contents** on the repositories. Both are stored encrypted and never shown, exported or returned over MCP. Over MCP, `coolify_set_connection` does the same step (the tokens then pass through your AI chat).
2. **Deployments > Apps > Track apps:** pick applications. LabMan records what Coolify last deployed and deploys nothing.
3. Leave an app **manual** (you press Deploy after seeing the waiting commits) or make it **automatic**. Turning automatic on for an app that is behind asks first.

**Deployments and services go together.** Link an app to the service it deploys when you track it (LabMan offers the match by domain, or server and port), on the app's page, or on the service's page. The service then shows the deployment's state on the Services page and its edit page, with a **Deploy** link when commits are waiting; the dashboard shows it only when something needs a look. Administrators only. Over MCP, `deploy_app_track` links the match (or the `service` you name), `coolify_link` changes it, and `list_services` includes each service's deployments.

**Updates.** **Deployments > Apps** puts the apps that have commits waiting at the top as cards, each with the commits and an **Update** button. Tick several and press **Update ticked**, or press **Update all**; each app is asked separately, so one that cannot be deployed (one already deploying, say) does not stop the rest. Every update asks you to confirm first, and the **Deployments** entry in the menu shows how many apps are waiting. Over MCP, `deploy_apps_with_updates` lists them and `deploy_apps_deploy` updates the named apps or all of them (`all`), only with `confirm` set after the user agreed. What LabMan can tell you is when a tracked application's branch is ahead of what Coolify deployed; Coolify does not report newer container images for its services and databases, so those are not listed.

**Live progress.** While a deployment runs, its page shows the stage and how long it has taken, and the state next to the service and in the app list updates by itself. The build log stays in Coolify (the page links to it): Coolify only sends logs to a token that may read secrets, which LabMan does not ask for.

Each commit is deployed once. Nothing is queued while a deployment runs; afterwards only the newest commit goes out. A failed commit is not retried by itself. Errors and rate limits make LabMan wait longer, and the page says why. Keep the app that deploys LabMan itself manual: the restart happens mid-deploy, and LabMan settles the record when it comes back.

**Deployments > Coolify resources** lists applications, services and databases, suggests which LabMan service each one is (by domain, or server and port), and can add new services. It never changes or deletes an existing service and pushes nothing to the proxy or DNS. Placeholder domains such as `*.sslip.io` are ignored. Rollback, failure notifications and GitHub webhooks are not part of this.

