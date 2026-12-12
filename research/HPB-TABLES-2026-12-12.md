# Nextcloud high performance backends, Tables, and OpenRegister

Research lane research-hpb-n1, 12 Dec 2026. Answers Ruben's question of 12 Dec: "investigate the Nextcloud high performance backend, and see if we could use / add to that. … perhaps a good route would be a high performance backend for NC Tables, and start using NC Tables under our apps instead of OpenRegister?"

**Sources (code read, not docs only):**
- nextcloud/notify_push (HEAD of default branch).
- strukturag/nextcloud-spreed-signaling, the Talk high performance backend.
- nextcloud/files_lock.
- nextcloud/tables at 2b8a9bc (11 Dec 2026).
- ConductionNL/tables: `main` plus the feature branches listed in §2.
- ConductionNL/openregister main at e774a89d, plus branch `perf/lean-api-adr` (ADR-015).
- Notes on this state branch: PERF-HANDOFF.md, LANES.md and the 12 Dec entries in decisions/RUBEN-DECISIONS.md.

Every number in this report is an estimate read off code paths or earlier notes. None is a new benchmark result.

---

## Short answer

1. **Nextcloud's "high performance backends" are not data-serving engines.** notify_push only pushes "something changed" signals, and Talk's HPB only relays signaling. Neither serves application data. Neither decides permissions itself: both hand the hard questions back to PHP. No Files HPB that serves reads exists in the code.
2. **A compiled daemon could serve object reads, but authorization is the hard part, not SQL.** The daemon would have to re-implement OpenRegister's RBAC, multitenancy, purpose binding and read logging in a second language. If that copy drifts from PHP, the result is a data leak. Creates are a poor fit for a daemon.
3. **Tables cannot replace OpenRegister under our apps today.**
   - Upstream Tables lacks JSON Schema, multitenancy, property-level RBAC, purpose binding, a hash-chained audit trail, row search, facets, file attachments and the manifest UI contract.
   - Most of the schema-side gaps sit in unmerged Conduction branches of the fork. Even with those merged, Tables still lacks multitenancy, property-level RBAC, purpose binding, the hash-chained audit trail, file attachments and the manifest/AppHost contract.
   - Tables' EAV storage is slower per row than OpenRegister's per-schema magic tables, not faster.
4. **Recommendation: route (a), the lean OpenRegister entry point (ADR-015), now.** Keep route (b) as a narrow follow-up for anonymous reads of published data only, if (a) does not close the gap. Do not do route (c). Keep contributing to Tables upstream as a product in its own right, and use the "reverse option" (OpenRegister data shown inside Tables) for interoperability, not as a storage swap.

---

## 1. What Nextcloud's high performance backends are today

### 1.1 notify_push ("Client Push", Rust)

**What it does.** It holds websockets open to desktop, mobile and web clients and tells them when files, activities or notifications changed. It serves no file data. It is "best effort" (README.md:12-25).

**Authentication.**
- The client sends a username, then a password or a pre-auth token (src/connection.rs:259-278).
- For passwords and app passwords, the daemon does not check anything itself. It calls back into PHP with `GET /index.php/apps/notify_push/uid` using HTTP Basic auth (src/nc.rs:46-93). PHP answers with `IUserSession->getUser()->getUID()` (lib/Controller/AuthController.php:56-58).
- So Nextcloud core does all of the auth work: app passwords in oc_authtoken, 2FA and brute-force protection. The result is not cached. The daemon calls back once per socket login.
- The web UI avoids cookies through pre-auth. A logged-in browser POSTs `/apps/notify_push/pre_auth`. PHP publishes a random token on the redis channel `notify_pre_auth`, and the daemon accepts that token once, within 15 s (AuthController.php:40-48; src/lib.rs:209-216; src/connection.rs:29).

**Database.**
- It parses config.php with the `nextcloud-config-parser` crate and connects with sqlx, supporting MySQL, Postgres and SQLite (Cargo.toml:23, 49-56; src/config/nc.rs:11-23).
- It runs exactly one read-only query: the `oc_mounts` ⨝ `oc_filecache` join that maps a storage to its users (src/storage_mapping.rs:128-153). The result is cached for 4-5 minutes (:28-50).

**How PHP talks to it.**
- Redis pub/sub. PHP listeners on filecache, share, group and activity events publish to channels such as `notify_storage_update` and `notify_activity` (lib/Listener.php:38-131; lib/Queue/RedisQueue.php:22-24). The daemon subscribes to them (src/event.rs:209-230).
- HTTP from the daemon to PHP is used only for auth and the self-test.

**Deployment.** It runs as a systemd service on 127.0.0.1:7867, reverse-proxied under `/push/`. `occ notify_push:setup` writes the proxy rules and runs a self-test (lib/SetupWizard.php:233-277; lib/SelfTest.php:69-160).

### 1.2 Talk HPB (nextcloud-spreed-signaling, Go)

**Authentication.** Nextcloud and the HPB share a secret. Each side signs its requests with HMAC-SHA256 over random + body (talk/api.go:44-76; server/backend_server.go:981-995). Clients log in in one of two ways:
- Hello v1: the HPB forwards the client's opaque auth to Nextcloud's `ocs/v2.php/apps/spreed/api/v1/signaling/backend` (server/clientsession.go:62; server/hub.go:1591-1634).
- Hello v2: the HPB verifies a Nextcloud-issued JWT locally. It fetches the public key from the capabilities and caches it (server/hub.go:1636-1750).

**Database.** None. No .go file imports a database driver.

**Permissions.** Fully delegated to Nextcloud.
- A room join asks Nextcloud, which returns a list of permissions (talk/api.go:380).
- The HPB stores that list and enforces it (server/hub.go:2648; server/clientsession.go:286, 344).
- Nextcloud pushes later changes to the HPB.

### 1.3 Files

The code shows no Files high performance backend that serves reads.
- The only Files-side daemon is notify_push.
- files_lock is pure PHP (lib/Service/LockService.php, lib/DAV/LockPlugin.php).
- Collabora and OnlyOffice are document editors, not HPBs.

I cannot see from public code whether Nextcloud GmbH ships an enterprise-only binary.

### 1.4 Could the pattern serve object reads, lists, searches and creates?

The pattern proven in Nextcloud has four parts:
- a compiled daemon that reads config.php;
- direct SQL for one narrow, coarse query;
- authentication either delegated to PHP or done with a Nextcloud-signed token;
- redis pub/sub for PHP to push facts to the daemon.

Both existing HPBs sit on paths where a wrong answer is harmless. A false positive in notify_push costs one extra client sync. Talk's HPB receives its permissions from PHP. Neither writes to Nextcloud's database.

For OpenRegister objects the parts compare as follows:

| Part | Feasible in a daemon? | Notes |
| --- | --- | --- |
| Read config.php, connect to DB | Yes | Same as notify_push. |
| Authenticate a JWT (consumer, or Nextcloud-issued) | Yes | Talk v2 model: verify locally with a public key. |
| Authenticate app passwords | Possible, fragile | Means copying core's PublicKeyTokenProvider: hash of token+secret, expiry, wipe, `last_check`, brute-force. Breaks across Nextcloud versions. notify_push deliberately does not do this. |
| Authenticate browser sessions | No (practically) | Sessions live in PHP's session handler and may be encrypted. notify_push sidesteps this with pre-auth tokens. |
| Object RBAC (schema + row predicates) | Only by re-implementing | `MagicRbacHandler` builds SQL predicates (lib/Db/MagicMapper/MagicRbacHandler.php:835, 2390). Must stay byte-for-byte equivalent. |
| Property RBAC | Only by re-implementing | `PropertyRbacHandler` (lib/Service/PropertyRbacHandler.php:114-428). |
| Multitenancy | Only by re-implementing | Organisation UUIDs (MagicOrganizationHandler.php:117, 215, 621). |
| Purpose binding + read logging + hash-chained audit trail | Only by re-implementing, and the daemon must then *write* | PurposeGuard, SearchTrailRecorder, AuditHashService. |
| _extend, rendering, facets | Large | RenderObject, FacetHandler, with facet-cache invalidation via PHP listeners. |
| Creates | Poor fit | opis/json-schema validation with custom formats (ValidateObject.php:2029-2056), ObjectCreating hooks that can veto or change data (MagicMapper.php:8169), and 23 ObjectCreated listener sites: webhooks, flows, search index, auto-transitions. |

**Conclusion.** A daemon can serve reads, but only by making a second implementation of OpenRegister's access rules the thing that guards government data. That is a large and lasting cost, and a security risk. The realistic subset is anonymous or JWT-consumer reads of published objects on schemas with simple RBAC, with PHP pushing permission and tenant facts into redis or into the token claims.

---

## 2. A high performance backend for Tables

### 2.1 What the Tables API does per request today

**Routes.**
- Rows are listed and read through the classic API v1: `GET /api/1/tables/{id}/rows`, `/api/1/views/{id}/rows` and `/api/1/rows/{id}` (appinfo/routes.php:57-66).
- The OCS API v2 is write-only for rows upstream (lib/Controller/RowOCSController.php:65, 125, 176). The Conduction row-listing branches add list and read routes to v2.

**Permission check** (PermissionMiddleware.php:54-104, then PermissionsService.php:638-689). It runs in this order:
- owner;
- the OR of share flags across user, group and circle shares, where a view inherits from its table and manage implies all (ShareMapper.php:160-194; PermissionsService.php:443-523);
- context bitmasks, through a large join, where a context owner gets all rights (PermissionsService.php:526-561; ContextMapper.php:270).

Results are memoised per request.

**Storage.** Tables uses EAV storage:
- Each row has a "sleeve" in `oc_tables_row_sleeves`.
- Values live in six typed cell tables (ColumnsHelper.php:17-24).

**List** (Row2Mapper::findAll, :128-270) takes roughly 5-10 queries:
- view filters become `IN (subselect)` clauses, one per condition;
- each sort column adds a LEFT JOIN plus MAX/GROUP BY;
- rows are fetched with one UNION ALL over the six cell tables per chunk of 1000.

This is not N+1, but each extra filter or sort column makes the query heavier. Paging is limit/offset only and returns no total.

**Create** (RowService::create, :211-299):
- per-column validation;
- one query per unique-column check;
- relation checks that load the target's whole label map (RelationBusiness.php:68-86);
- one sleeve INSERT plus one INSERT per cell, with no transaction (Row2Mapper.php:857-878).

**Update** does a find plus an update for each changed cell (N+1).

**Side effects on every write:**
- RowAdded, RowUpdated and RowDeleted events. These are webhook-compatible (lib/Event/AbstractRowEvent.php:16-30).
- Activity fan-out to every recipient. For each view, a filter query decides who can see the row (Activity/ActivityManager.php:317-350; Service/RowVisibilityService.php).
- Notifications.
- An admin audit entry, for deletes only.

There is no workflowengine integration.

**Search.** Only table and view titles are searchable (SearchService.php:157-193). Searching row contents is a Conduction branch (feat/3207/search-index).

### 2.2 What a daemon serving Tables rows would need

1. **Auth.**
   - A Nextcloud-signed JWT or a pre-auth token, as notify_push and Talk v2 do.
   - App passwords and OIDC through a PHP callback with a short cache.
   - Public link shares need PHP's session-based password check (ShareControlMiddleware.php:54-80).
2. **Sharing and permissions.** The full algorithm above:
   - group membership, including LDAP groups that are not in the database;
   - Teams (circles), including nested circles;
   - context bitmasks and the context-owner rule;
   - 404-before-403 semantics;
   - federated tables, which have to be proxied instead.
3. **Views and contexts.**
   - Every filter operator per type, including default-value matching for empty cells.
   - Per-user placeholders such as `@my-name` and `@my-groups`.
   - Sort with an id tie-breaker.
   - Column projection.
4. **Writes.** All validation, plus the events, the activity fan-out and notifications. In practice writes must go back through PHP.
5. **Schema drift.** The Conduction branches add row UUIDs, an index table, formats and a search index, each with its own migrations. The daemon must follow every one of them.

### 2.3 What it would gain

- **Reads.**
  - A daemon skips Nextcloud bootstrap: base.php, every app's register(), session and the route table. That is the bulk of a small request's cost.
  - On top of that it runs a compiled version of the same 5-10 EAV queries.
  - Rough estimate: a warm row list of 50-100 rows on a small table could drop from tens of milliseconds to the low tens or single digits. The EAV UNION and the filter subselects remain, so large or heavily filtered tables gain much less.
- **Writes.** Little gain unless validation, events and activity are rebuilt.
- **Scale of the work.** Tables has fewer permission rules than OpenRegister (no tenants, no property RBAC, no purpose binding), so a Tables read daemon is a smaller project than an OpenRegister one. But it speeds up a product that our apps do not run on.

---

## 3. Tables instead of OpenRegister under our apps

### 3.1 Feature by feature

Labels used in the table:
- "Fork branch" means work that exists in an unmerged ConductionNL/tables feature branch, not in upstream.
- "Gap" means nobody has built it.

| What the fleet uses from OpenRegister | OpenRegister (code) | Tables upstream | Tables + Conduction branches |
| --- | --- | --- | --- |
| JSON Schema validation, formats (BSN, IBAN, NL phone, licence plate, …) | opis/json-schema + lib/Formats (ValidateObject.php:2029-2056; ADR-008) | Per-type checks only: min/max, pattern, length, unique, mandatory | Fork branch: formats, format packs, JSON Schema import/export (feat/3128-3130) |
| Nested objects, arrays | Native JSON in magic tables | No | Fork branch: array column, nested schema import (feat/3347-3351) |
| Relations and `_extend` | RenderObject + RelationHandler, dot-paths, preloads | Single-valued relation column; labels fetched separately | Fork branch: multi-relation, relation filter and sort, delete behaviour |
| RBAC per schema and row | MagicRbacHandler (SQL predicates) | Per table or view, through shares | Same as upstream |
| RBAC per property | PropertyRbacHandler | No. Views can hide columns, which is not access control on the API | Gap |
| Multitenancy (organisations) | MagicOrganizationHandler, ADR-002 | No | Gap |
| Purpose binding (AVG/GDPR) | PurposeGuard, X-Processing-Purpose | No | Gap |
| Audit trail | Hash-chained AuditTrail, read logging (ADR-003) | Activity stream; admin_audit for deletes only | Gap |
| Webhooks | Own webhook engine + ObjectWriteRequestEvent (body rewrite) | Row events are IWebhookCompatibleEvent, via core webhook_listeners (NC30+) | Same as upstream |
| Events and flows | 126 event classes, Creating hooks that can veto, FlowTriggerListener, auto-transitions | Three row events, no workflowengine | Gap |
| Files on objects | Files API per object (routes.php:1759-1765) | Link column only | Research note only |
| Search and facets | Database search over magic tables, FacetHandler with cache | Table and view titles only | Fork branch: token search index; aggregation engine and GraphQL |
| UUIDs, stable public ids | Yes | Numeric ids | Fork branch: row UUIDs, routes by name |
| Register/schema import and export, example sets | ConfigurationService (`lib/Settings/<app>_register.json` on install), OpenAPI export (OasService) | Table and context schema import/export, CSV/XLSX import | JSON Schema export/import |
| Common Ground / ZGW APIs | Building blocks only (ZGW JWT validation, mapping filters). The ZGW APIs live in dossiq on top of OpenRegister | No | No |
| Manifest-driven UIs (nextcloud-vue, AppHost leaf apps) | AppHost `Routes::standard()`, manifest.json, CnIndexPage / useObjectStore over the objects API | Contexts: pages with grid widgets and menus | Fork branch: application shell and grid pages (stack/*). Not compatible with the nc-vue manifest contract |
| Storage performance | One table per schema with real columns, which indexes well | EAV: six cell tables, one row per cell | Same EAV (the fork's research note flags this as the main worry) |

### 3.2 Migration effort per app (estimates)

Every app reaches OpenRegister through one or more of three paths:
- PHP injection of ObjectService;
- the objects HTTP API through nextcloud-vue;
- AppHost manifests.

Moving an app to Tables means replacing the data model (register JSON → tables and columns), every query (OpenRegister filters and `_extend` → Tables view filters), every event hook, and the nc-vue store layer.

| App type | Examples | Estimate |
| --- | --- | --- |
| Thin manifest/AppHost leaf apps | portaliq, humaniq, launchpad, thematiq | 3-6 weeks each, *after* a shared nc-vue store adapter for Tables exists (that adapter alone: 2-3 months) |
| UI apps with real logic on objects | pipelinq, opencatalogi, stackiq | 2-4 months each |
| Apps that use PHP services, events, RBAC and tenancy | dossiq (ZGW APIs), decidiq, filinq, integriq | 4-9 months each, and blocked until Tables has multitenancy, property RBAC, purpose binding and an audit trail |

**What Tables would have to gain first:**
- multitenancy;
- property-level access control on the API;
- purpose binding and read logging;
- a tamper-evident audit trail;
- veto-capable pre-write events and flow integration;
- file attachments with access control;
- row search and facets;
- the JSON Schema, formats, relations and UUID branches merged;
- an nc-vue adapter;
- probably a non-EAV storage option for large tables.

Each of these needs upstream agreement with Nextcloud GmbH, so the timeline is not in our hands.

**Order of magnitude.** One to two years of platform work before the first complex app could move, plus the per-app migrations and data migration for existing installs.

### 3.3 The reverse option: OpenRegister objects in, or as, Tables

- **Exposed as Tables (recommended if wanted).**
  - Let a register/schema appear in Tables as a read-only, federated-style "external table". Tables already proxies federated nodes (RowOCSController.php:91-98).
  - Alternatively, a Tables widget or context page could read OpenRegister's objects API.
  - Users get Tables' grid, views and contexts on OpenRegister data. Permissions stay in OpenRegister.
  - Effort: rough estimate 1-2 months, mostly upstream discussion plus an adapter.
- **Stored in Tables (not recommended).** OpenRegister writes its objects into Tables' EAV cells. This loses per-schema columns and indexing, and it splits the rules between two apps. No gain.

---

## 4. Three routes compared

| | (a) Lean OpenRegister entry point (ADR-015) | (b) Rust/Go daemon for the objects API | (c) Tables HPB + move apps to Tables |
| --- | --- | --- | --- |
| **What** | `lean.php` boots only OpenRegister, DB, cache and JWT consumer auth; the same ObjectsController and middlewares run; anything unsafe falls back to the full stack | Compiled daemon, notify_push-style, serving reads (later more) straight from the magic tables | Read daemon for Tables rows, plus migrating every app's data and UI to Tables |
| **Speed (estimate)** | Removes most of the Nextcloud start-up per request. OpenRegister's own work remains (~20 middlewares, about 30-60 queries on a rendered list). Likely lands near, not below, Open Klant on simple reads | Best possible on the paths it serves: single-digit ms for a simple published read is plausible | A Tables read daemon is fast for small tables, but EAV makes large, filtered lists slower than magic tables. Writes are not faster |
| **Effort (estimate)** | Weeks. ADR written, prototype next (lane perf-lean-n1) | Read-only published subset: 2-3 months. Authenticated reads with full RBAC, tenancy and purpose: 6-12 months, plus lasting double maintenance | Years: Tables platform gaps (§3.2) plus every app migrated |
| **Risk** | Low to medium: uses private Nextcloud APIs (`\OC\Server`, bootstrap coordinator); misses anything another app registers; a too-wide web-server rule. Permission code is unchanged | High: a second implementation of access rules for government data. If it drifts from PHP, data leaks. A new language and runtime in our stack | Very high: depends on upstream acceptance; loses features governments rely on (tenancy, purpose binding, audit); a data migration for every customer |
| **Common Ground fit** | Good: same API, same OAS, same ZGW building blocks | Good on the wire if responses stay identical, but two implementations must be tested against each other | Poor: Tables has no OAS-per-schema, no ZGW building blocks, and no JSON Schema upstream |
| **Nextcloud ecosystem fit** | Medium: an extra web-server rule; still a normal app | Medium: the same deployment model as notify_push/Talk HPB (systemd + proxy rule), which admins know | Best in name (a core-adjacent app), but only after large upstream changes |

### Recommendation

1. **Do (a) now.** It is decided and underway. It keeps one implementation of every permission rule and attacks the cost that dominates small requests: Nextcloud start-up.
2. **Keep (b) as a narrow, later option**, only if (a) measured locally still leaves a gap that matters:
   - limited to anonymous or consumer-JWT reads of published objects on schemas without property RBAC or purpose binding;
   - built the Talk v2 way: verify a Nextcloud-signed JWT locally, and let PHP publish permission and tenant facts over redis;
   - writes always go through PHP.
   Design it so the lean path's response comparison test can be pointed at the daemon too.
3. **Do not do (c).** Moving the apps to Tables would trade a fast storage model for a slower one and drop features the fleet depends on. It would also make the roadmap depend on upstream decisions. Keep investing in Tables upstream for what it is good at (the grid, contexts and end-user tables), and consider the reverse option, OpenRegister data shown inside Tables, as an interoperability feature.
4. **Low-cost items that help every route** (from PERF-HANDOFF.md): trim the route table (many /api/v1 duplicates), make sure memcache.local and memcache.distributed are set (otherwise there are metadata probes on every request), and reduce OpenRegister's own register() cost, which unrelated requests pay too.
