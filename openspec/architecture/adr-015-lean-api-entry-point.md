# ADR-015: A lean entry point for the objects API

**Status**: proposed (2026-12-12)

**Date**: 2026-12-12

**Amended**: 2026-12-12, step 2: a minimal boot without `OC::init()` for reads (Rule 2a); step 3: the minimal
boot registers the apps that listen to OpenRegister events, and creates boot without a session (Rule 2b).

## Context

A consuming app that reads or writes objects through OpenRegister pays for the whole Nextcloud request
start-up before the objects API touches any data. `base.php` loads the configuration, starts the session,
runs `register()` and `boot()` of every enabled app (`Coordinator::runInitialRegistration`,
`loadApps()`), runs the login chain, and builds the route table of every app. Only then does
`App::main` dispatch `ObjectsController`. Measured locally, that start-up is most of the time of a small
list, show or create call, and it grows with every app enabled on the instance. Dedicated register
products answer the same calls in a fraction of that time.

The objects API itself cannot be lifted out of Nextcloud. Its services resolve collaborators through the
app container at run time (`container->get()` is called in `MagicMapper`, `RenderObject`,
`PermissionHandler`, `ObjectService` and the controller), depend on `IUserSession`, `IGroupManager`,
`IConfig`/`IAppConfig`, `ICacheFactory` and `IEventDispatcher`, and a create fires `ObjectCreatingEvent`
and `ObjectCreatedEvent` with more than 20 listeners each. A second, hand-wired container would duplicate
that graph and drift from it.

## Decision

**Add an opt-in front controller that boots the same Nextcloud server container, registers and boots
OpenRegister only, logs the API consumer in without a session, and dispatches the same controller action
through `App::main`. Anything it is not sure it can serve identically is handed to the normal stack in the
same PHP process.**

### Rule 1: the entry point

- One file, `lean.php` in the app root, reached through a web-server rule. The URL space is
  `/apps/openregister/api/v2/objects/{register}/{schema}[/{id}]`; the rule maps it to `lean.php`. Without the
  rule nothing changes: the file is not reachable through Nextcloud's own front controller, and the v1 URLs
  keep going through `index.php`.
- On Apache the rule uses the `END` flag, not `L`, and lives in Nextcloud's root `.htaccess` above its
  `DO NOT CHANGE ANYTHING ABOVE THIS LINE` marker. With `L` the rewritten `lean.php` URL passes the
  `.htaccess` again and, with pretty URLs on, Nextcloud's front-controller rule sends it to `index.php` (every
  v2 path 404 in the official `nextcloud:34-apache` image, where server-level rules are not inherited by the
  document root). `END` also skips Nextcloud's own `HTTP_AUTHORIZATION` line, so the rule carries
  `E=HTTP_AUTHORIZATION:%{HTTP:Authorization}` and `lean.php` reads the header from `apache_request_headers()`
  as well; without the token the request falls back and is answered as an anonymous one. The target is the
  apps directory OpenRegister is installed in (`custom_apps` in that image, else `apps`). The rule is in
  `docs/Installation/lean-api-entry.md`.
- The `v2` path answers exactly as the v1 route with the same method and parameters: same body, status and
  headers. `v2` names the entry point, not a new API version; it carries no new behaviour.
- Served in the first version: `GET` list (`objects#index`), `GET` show (`objects#show`), then search
  (list with query parameters), then `POST` create (`objects#create`). Every other method and sub-path falls
  back (Rule 5).
- Off by default. App config `lean_api_enabled` (`'1'`) switches it on per instance; while it is off,
  `lean.php` falls back for every request.

### Rule 2: what the lean boot loads

- `lib/base.php` as is. Nextcloud's `base.php` ends by calling `OC::init()`, so it cannot be loaded without
  it: the autoloaders, `config.php`, the `\OC\Server` container, the database connection, the memory caches
  of `config.php`, error handlers, trusted-domain and installation checks, and `register()` of every enabled
  app all run as on any request. Skipping `init()` would mean copying `base.php`, which is private Nextcloud
  API and moves between majors; this ADR does not do that.
- What the lean boot skips is `OC::handleRequest()`: loading and booting every enabled app (`loadApps()`),
  the session/Basic/app-token login chain (`handleLogin`) and the route table of every app. Only
  `IAppManager::loadApp('openregister')` runs, which boots OpenRegister alone.
- Because every app's `register()` still runs, every listener, middleware and service an app registers through
  `IRegistrationContext` is present on the lean path. What is missing is only what other apps add in their
  `boot()`.
- No route table: the lean router matches the URL shapes of Rule 1 itself and names the controller action and
  URL parameters.
- Dispatch is `App::main('ObjectsController', <method>, <OpenRegister DIContainer>, <url parameters>)`, so
  Nextcloud's security middleware (CORS, CSRF, rate-limit attributes, brute-force) and every OpenRegister
  middleware of `MiddlewareWiring` run in their registered order, and the response is rendered by the same
  `Output`. The request is rewritten to its `/api/v1/objects/...` route before boot, so path-sensitive
  middlewares (API version, deprecation headers) see the normal request.
- Measured locally on a prototype, `OC::init()` is a large share of what remains of a lean list call; the rest
  is OpenRegister's own dispatch (login, middlewares, query, render). Step 2 (Rule 2a) replaces `init()` for
  reads without a core change.

### Rule 2a: the minimal boot for reads (step 2)

Profiled per part, a lean list spends its start-up mostly in `OC::init()` registering every enabled app, in
the server checks, the same-site cookie handling, and in starting a PHP session the consumer never uses (the
session is started lazily, by the first `IUserSession` question, inside Nextcloud's rate-limit middleware).
Step 2 replaces `OC::init()` for reads with a minimal boot, `LeanBoot`, without changing Nextcloud core.

- **How `OC` is loaded without `init()`.** `lib/base.php` declares the `OC` class and ends with one
  `OC::init();`. `LeanBoot` loads a copy of `base.php` without that last line, written once to
  `<datadirectory>/openregister_lean/base-<sha1>.php` (keyed by the root and the source, so an update of
  `base.php` writes a new copy; OPcache caches it like any file). `__DIR__` and relative includes are rewritten
  to the real `lib/` path. If the directory is not writable, nothing is loaded and the read boots normally (step 1).
- **Before anything boots** (`LeanPreflight::reason()`, from `config.php` and `version.php` only), the read
  goes to the step-1 path (full `OC::init()`) unless: `config.php` has `'openregister.lean_boot' => true`;
  Nextcloud is installed and not in maintenance; the major version is one `LeanBoot` mirrors (34); no core
  upgrade is pending; the Host is written out literally in `trusted_domains` (no wildcard, no
  `overwritehost`, no `trusted_proxies`, so Nextcloud's own trusted-domain logic is never second-guessed);
  `base.php` ends in exactly one `OC::init();`; and the query asks no `_extend` (or `extend`). Creates follow
  Rule 2b.
- The preflight reads the config as `OC\Config` does: `config.php`, then every `*.config.php`. A file that
  needs Nextcloud's classes cannot be read before boot. The official image's `apps.config.php` reads only
  `OC::$SERVERROOT`; `LeanServerRoot` reads it from a copy (beside the `base.php` copy in the data directory)
  with each `OC::$SERVERROOT` replaced, token by token, by the real path of the Nextcloud root, the value
  `OC::initPaths()` gives it. Any other file that cannot be read sends the read to the step-1 path. The copy
  serves the preflight only: the boot reads the config again through `OC\Config` with the real `OC` class.
- **What the minimal boot runs**, in `OC::init()`'s order: the PHP settings and the auth-header copy, the
  libxml guard, UTC, the composer and 3rdparty autoloaders, `initPaths()` (config, web root), the server
  container (`new \OC\Server`, `boot()`: database connection with the same settings and table prefix, the
  local and distributed caches of `config.php`), the error, exception and shutdown handlers, the temp-file
  and lock clean-up. Then, only after the checks below: registration of `core`, `openregister` and every
  enabled app of type `authentication` or `prelogin`, the database user and group backends plus
  `OC_User::setupBackends()`, Nextcloud's fallback security headers, booting the authentication apps and
  OpenRegister.
- **Checks after the server boots, before any app registers**: no app upgrade pending
  (`Util::needUpgrade()`), OpenRegister enabled, `lean_api_enabled` on, and a plan (Rule 2b) is recorded;
  after registration, the listener counts must equal the plan's. When one fails, `LeanBoot::completeAndHandle()`
  runs the rest of `OC::init()` in its order (register every app, session apps, `initSession()`, config and
  installation checks, same-site cookies, security headers, `checkServer()`, user backends, hooks, the
  settings app) and hands the request to `OC::handleRequest()`: the normal stack answers, as on step 1.
- **The plan** replaces step 2's foreign-listener record; see Rule 2b.

What the minimal boot skips, and why each skip is safe for a stateless consumer read:

| Skipped | Why it is safe here |
|---|---|
| `register()` of every other app | Apps add listeners, services and middleware through registration. Middleware of other apps applies only to their own controllers. An app that listens to an OpenRegister event is in the plan and is registered (Rule 2b); a listener the plan cannot account for shows as a count difference (full boot then). A read that asks for `_extend` can reach another app's provider, so it takes the step-1 path. |
| Session apps and `initSession()` | The consumer JWT is checked per request and acted on with `setVolatileActiveUser()`, which writes nothing to a session. The server's default in-memory session serves `IUserSession`; no session cookie is set or read. A request with a session cookie but no Bearer JWT never reaches the minimal boot (Rule 3). |
| Same-site cookie protection | It only sets the `nc_sameSiteCookie*` cookies for browsers and refuses strict-cookie routes; the JWT read is neither. The only visible difference on the minimal path is that no `Set-Cookie` is sent. |
| `OC_Util::checkServer()` | It checks the data directory, PHP modules and similar installation health and caches the result in the session. The step-1 path and the full stack still run it; the minimal boot runs only on an installed, non-maintenance instance whose reads already passed it on normal requests. A broken installation still shows on every non-lean request. |
| Trusted-domain check through `TrustedDomainHelper` | Replaced by a stricter preflight: only a Host listed literally in `trusted_domains` boots minimally; everything else takes the step-1 path, where Nextcloud's own check runs. |
| Cleanup, share, encryption, account, resource-collection, reference and app-restriction hooks | They react to logins, logouts, file writes, share changes, account changes and group deletions. A read does none of these. A create runs them (Rule 2b). |
| The built-in profiler and loading the `settings` app | Diagnostics and the admin UI; neither takes part in an objects read. |
| `loadApps()` of every other app and the route table | As on step 1 (Rule 2). |

Unchanged from step 1: the same `ObjectsController` action through `App::main`, every Nextcloud and
OpenRegister middleware in its registered order, the same RBAC, multitenancy and purpose checks, the same
caches. The answer carries `X-OpenRegister-Entry: lean-minimal`.

### Rule 2b: the plan, and creates without a session (step 3)

Step 2 served a read minimally only when no other app listened to any OpenRegister event, which a fleet with
apps on OpenRegister never satisfies, and creates still ran `OC::init()` and so opened a PHP session per
request. Under load that session (one Redis read and write, one cookie) is pure overhead for a stateless
consumer. Step 3:

- **The plan.** While `lean_api_enabled` is on, every full-stack OpenRegister request records, under a key of
  the installed apps and versions, the listener count of every OpenRegister event that has a listener
  (`OCA\OpenRegister\…`, which includes the extension points) and the ids of the apps that own a listener on
  one of them (`LeanMinimalPlan`). An owner is mapped to its app through the app's namespace; Nextcloud's own
  classes map to `core`. When an owner is not an enabled app's class, no plan is recorded and the minimal boot
  never runs for that instance state. The plan is rewritten only when the counts change.
- **A read** registers core, OpenRegister, the authentication and prelogin apps and the plan's apps, boots
  the authentication apps and OpenRegister, and then compares its own listener counts with the plan's. Equal
  counts: it is served without a session. Any difference (a listener another app adds only in `boot()`, a
  missing plan, a changed app set): `LeanBoot::completeAndHandle()`, the full stack answers.
- **A create** (also `lean_api_create` on) registers every enabled app and every hook of `OC::init()`, sends
  the security headers and loads the authentication, filesystem and logging apps as `OC::handleRequest()`
  does; it then makes the same count comparison. It skips only the session apps, `initSession()`, the
  same-site cookie check and `checkServer()`, for the reasons in Rule 2a's table. So every listener on any
  event a create dispatches (activity, notifications, files, other apps) is there, as on the full stack.
- **No session at all.** Neither a lean read nor a lean create starts, reads or writes a PHP session or sends
  a cookie. `LeanSessionFreeTest` counts the session keys in Redis before and after a burst of lean lists,
  shows, searches and creates and expects no change; it also requires every answer to be `lean-minimal`
  without `Set-Cookie`.
- **Fallback stays idempotent.** User backends, hooks and the security headers are set up once per request,
  so a fallback after a minimal boot does not register a backend or hook twice.

Measured locally: reads stay where step 2 put them; a lean create
is a little faster than step 1's, and under ten concurrent users the lean route serves clearly more requests
than the normal route with a better Apdex, because no request opens a session.

### Rule 3: login

- Only a Bearer JWT of an API consumer is accepted. The lean entry point calls the same
  `ConsumerCredentialCheckInterface` (`AuthorizationService::authorizeJwt`) the middleware calls: issuer
  lookup in `openregister_consumers`, pinned algorithm and key, claims, `jti` replay cache, consumer grant
  and its rate limit, enabled-account check, `setVolatileActiveUser`. No second implementation.
- Every other credential (session cookie, Basic, app password, `X-Api-Key`, OIDC, no credential at all)
  falls back. Anonymous public reads fall back too: the anonymous envelope and published rules stay on one
  path until a comparison test covers them.
- A token that fails validation is answered by the lean path with the same 401 the middleware returns; it
  must not fall back, or one bad token would cost a full start-up and a second validation (and a second
  `jti` entry).

### Rule 4: checks that stay identical

Because the lean path runs the same controller action through the same middleware, these are not
re-implemented and must not be bypassed by any lean shortcut:

- RBAC: schema and register authorization, `MagicRbacHandler` list filters, `PermissionHandler::checkPermission`
  for show and create, property RBAC on render and save, consumer and personal token grants.
- Multitenancy (ADR-002): `MagicOrganizationHandler` filters and the active organisation. Without a session
  the active organisation comes from the user value, exactly as the normal stack does for a consumer.
- Purpose binding: `PurposeGuard` on list and show (`X-Processing-Purpose` / `_purpose`), read logging
  (`ReadHistoryService`, `SearchTrailRecorder`) and the reveal audit.
- Publication (ADR-006), maintenance mode, address allowlist, tenant quota, load shedding, API caller
  ceilings, problem-details error bodies and translated messages.
- An integration test sends each served request to the v1 route and to the lean route and compares status,
  body and the headers that are not per-request (date, request id, timing). A difference fails the test.

### Rule 5: fallback to the normal stack

`lean.php` decides before booting OpenRegister, from the method, the path, the credential header and the
cached flags. When it falls back it rewrites `REQUEST_URI`/`PATH_INFO` to the v1 route and requires
Nextcloud's `index.php` in the same process. It falls back when:

- `lean_api_enabled` is off, Nextcloud is in maintenance mode or needs an upgrade, or the host is not a
  trusted domain;
- the request is not one of the served shapes of Rule 1, or not a Bearer JWT (Rule 3);
- it is a create and another app listens to an object write event (below), the schema has a write
  interception (webhook `ObjectWriteRequestEvent` with a subscriber) or the request asks for something the
  lean path does not yet cover (bulk, files, `_extend` into another app's provider).

Writes fire Nextcloud events. A listener another app adds in its `boot()` would not run on the lean path,
so its effect (search indexing by another app, notifications, workflow hooks) would silently be lost.
Therefore: while the flag is on, a full-stack OpenRegister request records the number of listeners of
`ObjectWriteRequestEvent`, `ObjectCreatingEvent` and `ObjectCreatedEvent` in the distributed cache, under a
key made of the enabled apps and their versions. The lean path serves a create only when its own counts
equal the recorded ones, and falls back when nothing is recorded for the current apps and versions (after
any enable, disable or upgrade, until a normal request records again). Creates have their own flag,
`lean_api_create`.

### Rule 6: config and cache reuse

- Config comes from the same sources (system config, `IAppConfig`, user values); the lean path keeps no copy.
  The flags (`lean_api_enabled`, `lean_api_create`) are read through `IAppConfig` after `OC::init()`, from the
  app configuration `init()` has already loaded; the router itself reads only the method, path and
  Authorization header.
- The OpenRegister caches (schema rows, schema list, query results, names, magic metadata, facets, token
  grants, `jti`) are the same cache namespaces through the same `ICacheFactory`, so a write on either path
  invalidates for both. The lean path adds no cache of objects or of permission decisions.
- OPcache must be on; the lean path relies on it for the autoloader and the container.
- Two deployment settings shorten what is left on both entry points, measured locally: persistent database
  connections (`'dbpersistent' => true`, or a connection pooler), because the first query of a request
  otherwise opens a new connection; and PHP 8.4 or later, where Nextcloud builds container services as lazy
  objects, so a controller's dependency graph is no longer constructed in full on every request.
- A lean answer carries `X-OpenRegister-Entry: lean`, so operators and the comparison test can tell which
  entry point answered.
- Every answer that did not take the minimal boot carries `X-OpenRegister-Lean-Reason: <first failed check>`
  (`LeanGate::reasonHeader`), so a benchmark or an operator can count why requests fell back: to step 1 (with
  `X-OpenRegister-Entry: lean`) or to the normal stack (no entry header). The reasons are fixed strings listed
  in the install guide; the header carries no request data.

### Out of scope

- Updates, patches, deletes, merges, bulk writes, file uploads and every non-object route: they stay on the
  normal stack. Extending the lean path to them needs this ADR amended, with their event listeners covered
  by the manifest rule.
- The UI, OCS, DAV, other apps, and every login method other than the consumer JWT.
- A separate container or a second implementation of any check.

## Consequences

- (+) A consuming app's list, show, search and create calls skip booting every other app, the login chain
  and the route table; faster, measured locally.
- (+) Same code path for data and permissions: a fix in a check reaches both entry points.
- (−) Two entry points into one controller. Guarded by the comparison test of Rule 4, run for every served
  shape.
- (−) Risk: something another app sets up in its `boot()` (a listener, an `ObjectSource` or integration
  provider) that the objects API needs would be missing on the lean path. The
  manifest rule covers object write events; the comparison test covers the rest for the served shapes; the
  flag turns the whole path off.
- (−) Risk: Nextcloud internals (`OC::init()` through `base.php`, `App::main`, `setVolatileActiveUser`) are
  private API and may change between majors. The lean boot is one small class with its own test against the shipped
  Nextcloud release, and falls back when an expected class is missing.
- (−) Risk: a web-server rule that routes more than the `v2` objects paths to `lean.php`. The router serves
  only the shapes of Rule 1 and falls back for anything else, so a too-wide rule costs time, not
  correctness.
- (−) Risk (step 2): `LeanBoot` mirrors part of `OC::init()` and calls non-public members of `OC` and of the
  bootstrap coordinator. It is pinned to the Nextcloud majors it was written against (`LeanPreflight::SUPPORTED_MAJORS`),
  refuses a `base.php` of another shape, and the comparison test runs against the minimal boot. A new major
  needs `LeanBoot` reviewed against that major's `OC::init()` before it is added.
- (−) Risk (step 2): a check `OC::init()` gains in a minor release would be missing on the minimal path until
  `LeanBoot` adopts it. The preflight requires `config.php` to opt in (`openregister.lean_boot`), so an
  operator who does not set it keeps step 1.
- (−) Hosting needs an extra web-server rule (Apache and nginx examples ship with the change). Without it
  nothing changes. A wrong rule is silent: a v2 request that reaches `index.php`, or reaches `lean.php` without
  its `Authorization` header, still answers, as v1 or as an anonymous caller. The guide therefore says to check
  the `X-OpenRegister-Entry` header and to compare a v2 list with the v1 list once after adding the rule.
