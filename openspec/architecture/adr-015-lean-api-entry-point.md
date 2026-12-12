# ADR-015: A lean entry point for the objects API

**Status**: proposed (2026-12-12)

**Date**: 2026-12-12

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
  is OpenRegister's own dispatch (login, middlewares, query, render). Removing `init()` needs a change in
  Nextcloud core and is a follow-up outside this ADR.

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
- A lean answer carries `X-OpenRegister-Entry: lean`, so operators and the comparison test can tell which
  entry point answered.

### Rule 7: the minimal bootstrap (phase 2, amends Rule 2)

Rule 2 keeps `OC::init()`. Phase 2 adds an opt-in minimal bootstrap that replaces it on the lean path. It is
switched on by `'openregister.lean_bootstrap' => true` in `config.php`, or per virtual host or request by the
web-server environment variable `OPENREGISTER_LEAN_BOOTSTRAP` (`on` or `off`, which wins over `config.php`).
Without it the lean path boots as in Rule 2.

- **Loading class `OC` without `init()`.** `lib/base.php` defines class `OC` and calls `OC::init()` on its last
  line. `LeanBootstrap` writes a copy without that line once per Nextcloud build (keyed by the path, size and
  modification time of `base.php`), with its two location-dependent paths (`__DIR__`, the relative
  `require_once` of `Constants.php`) pinned to the real ones, and loads it through OPcache. The copy lives in
  `OPENREGISTER_LEAN_CACHE_DIR`, else in a private directory under the system temp directory; the directory
  must be owned by the PHP process user and not be writable by group or others, or the path falls back. When
  the last line is not `OC::init();` (a Nextcloud that changed `base.php`), the path falls back.
- **What it runs**, in `init()`'s order: the required ini values, the XML entity guard, the UTC timezone, the
  composer and 3rdparty autoloaders, `OC::initPaths()` (config, web root, app roots), the `\OC\Server`
  container and its `boot()`, Nextcloud's error and exception handlers, the installed, maintenance and
  needs-upgrade checks, the trusted-domain check, the user and group database backends and
  `OC_User::setupBackends()` (LDAP and other configured backends), the temp-file and lock clean-up at shutdown,
  and the fallback security headers `init()` sends when `mod_headers` is missing.
- **Registration.** A read registers `core` and `openregister` only. A create registers every enabled app, as
  `init()` does, and connects the hooks `init()` connects (clean-up, share, encryption wrapper, account,
  resource collection, file and render reference, app restriction) and loads the settings app, so the listener
  manifest of Rule 5 compares the same set it compares today.
- **What it skips, and why that is safe for an objects request authenticated by a consumer JWT:**
  - *The PHP session.* A memory session stands in. The consumer login sets the user volatile (Rule 3) and never
    reads or writes the session; the active organisation is resolved per request from the user value. No session
    cookie is sent, no session is stored in the session handler, and no session lock is taken: under load the
    normal route opens one session per JWT request.
  - *Every other app's `register()` on reads.* No read of the objects API dispatches an event or reads a service
    another app registers; the comparison test covers each served read shape. Writes keep them (above).
  - *`loadApps(['session'])`.* Session apps hook the session start; there is no session.
  - *`OC_Util::checkServer()`.* It checks the installation (data directory, PHP modules) and renders a setup error
    page; the normal stack still runs it on every other request.
  - *The CSRF token and CSP nonce of `addSecurityHeaders()`.* The API response sets its own policy, which replaces
    the base policy on both routes; the remaining fallback headers are sent.
  - *Same-site cookie protection.* It sets and checks browser cookies; a JWT client sends none, and the normal
    route answers it the same way.
  - *The built-in profiler and the event logger.* Diagnostics only.
  - *On reads, the hooks of `init()` and loading the settings app.* They react to user, group, share and file
    changes, which a read does not make.
- **Fallback.** Once class `OC` is loaded, `index.php` can no longer be required. The fallback then runs
  `OC::init()` (unless the bootstrap already registered apps, which must not happen twice) and
  `OC::handleRequest()` in the same process. Every check that can send a request elsewhere (installed,
  maintenance, upgrade, trusted domain) runs before registration, so a fallback after registration only follows
  the flag and listener checks of Rule 5.
- **Web-server rule.** With Apache the rule must end rewriting (`END`, not `L`): otherwise Nextcloud's own
  `.htaccess` front-controller rule rewrites `lean.php` to `index.php`. It must also pass the `Authorization`
  header on (`E=HTTP_AUTHORIZATION:%{HTTP:Authorization}`), which Nextcloud's `.htaccess` does for its own
  routes; without it every request falls back as unauthenticated.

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
- (−) Risk (Rule 7): the minimal bootstrap copies `base.php` without its last line. It depends on the line being
  `OC::init();` and on the order of `init()`, both private Nextcloud API. It is off unless switched on, falls
  back when the line is missing, and the comparison test runs against each Nextcloud release before it is
  switched on.
- (−) Hosting needs an extra web-server rule (Apache and nginx examples ship with the change). Without it
  nothing changes.
