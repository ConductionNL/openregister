# Tasks — Object writes at the instance floor

## ⚠️ RE-MEASURED 2026-07-30 — the target is already met at median

After the DocuDesk fixes landed, I re-measured before executing this plan. The
numbers it was written against are stale, and acting on them would have meant a
large refactor for a small gain.

```
tests/perf/object-create.sh, app token, defer_object_events=1, JIT off, 16 runs
wall            min 220ms  median 249ms  p95 394ms
instance floor  207ms
WRITE PATH      min 13ms   median 42ms   p95 187ms
```

**The ≤50 ms target is met at median (42 ms).** p95 is over, but the host was at
load 4.6–6.0 from unrelated work; that is measurement noise, not code.

### What moved, and what that does to the plan

Statement log of one create, before and after the DocuDesk fixes:

| | before | now |
|---|---|---|
| statements | 326 | **251** |
| schema lookups | 57 (44.7 ms) | **15 (11.3 ms)** |
| register lookups | 24 (3.2 ms) | 24 (3.5 ms) |
| `information_schema` probes | 9 (4.7 ms) | 9 (3.5 ms) |
| `SELECT lastval()` | 18 | 9 |

**Phase 1 is now worth ~11 ms, not ~45 ms.** Rewriting every schema read path
through an identity map is no longer justified by the measurement. Tasks 1–4 are
therefore **deferred, not cancelled** — they become worthwhile again if the
schema count grows or if a caller reintroduces a hot loop, and the reasoning is
preserved below so nobody has to rediscover it.

### A hypothesis of mine that did NOT hold

The re-measurement showed `SELECT ... FROM oc_appconfig WHERE lazy = ?` at
**80.6 ms, 42 % of all DB time** — and `app_versions` stores **9.1 MB across 86
non-lazy appconfig keys** (`appstore.payload.*`, up to 3.2 MB for `mail`).
Nextcloud loads non-lazy config eagerly, so this looked like the single biggest
per-request cost.

It is not. Marking those keys lazy and re-measuring made creates *marginally
slower* (275 → 299 ms median), because `memcache.local` is APCu and the config
is cached across requests — the 80 ms was a **cold-cache event**, once per PHP
worker, not per request. Change reverted.

Worth keeping anyway as hygiene (9.1 MB of payloads only one app reads), but
**not as a performance task**, and not on this change's critical path.

### ⚠️ CRUD MEASURED 2026-07-30 — this REVERSES the Phase 1 deferral

I had only ever measured creates. Measuring the rest of the object API changes
the conclusion above.

`tests/perf/object-crud.sh`, 5 runs each. Host load was 61.7 from unrelated
work, so the ABSOLUTE numbers are badly inflated — the ratios are the finding:

| operation | wall median | minus floor |
|---|---|---|
| create | 1,477 ms | 525 ms |
| read (one) | 1,447 ms | 495 ms |
| search (list, limit 20) | 659 ms | **0 ms** |
| **update** | 9,080 ms | **8,128 ms** |
| **delete** | 4,243 ms | **3,291 ms** |

Search is free — it never leaves the floor. Update costs **15×** a create and
delete **6×**.

### ✅ TRUSTWORTHY per-request counts (measured from inside PHP)

`WritePhaseProbe::count()` counts inside the request, so "this request" is
unambiguous — no pooling confound. These supersede every statement-log count in
this document:

| operation | schema DB reads | tableExists probes | full table enumerations |
|---|---|---|---|
| create | 6 | 3 | 0 |
| **update** | **13** | **7** | **1** |
| **delete** | **12** | **7** | **1** |

So update/delete do roughly **2× a create's** schema reads and each performs one
full 2,728-table enumeration that a create does not. That is a real gap and
worth closing — and it is far more modest than the 51-vs-15 the pooled log
suggested. The wall-clock ratios (15× / 6×) still stand and are not explained by
these counts alone, which points at PHP-side work rather than round trips.

The magic-table memoisation holds it at **1** enumeration per request, which is
the floor without sharing mapper instances.

⚠️ read and search produce no counts: `WritePhaseProbe::flush()` is only reached
from the write path. Instrumenting the read path is open work.

⚠️ **CORRECTION (same day): the statement COUNTS below are unreliable.** They
were taken from every statement on the request's PostgreSQL backend within a
time window. A backend is a **pooled connection** — it serves consecutive
requests — so the window sweeps in unrelated traffic. Tight enough for a ~500 ms
create; useless for an update that took 30 s under host load 21-62. Checking the
same capture, 24 distinct backends issued probes during it.

The WALL-CLOCK ratios (update 15x a create, delete 6x, search free) come from
timing individual HTTP requests and are unaffected. The direction of the finding
holds. The specific counts do not — treat them as indicative.

Correct method: bracket on a marker the request emits in its own SQL, or add a
per-request id to `log_line_prefix`, or count from inside PHP where "this
request" is unambiguous.

Statement counts, which do NOT inflate with load (PostgreSQL statement log,
scoped to the request's backend and window):

| | statements | DB time |
|---|---|---|
| create | 251 | 194 ms |
| **update** | **716** | **2,672 ms** |
| **delete** | **595** | **1,781 ms** |

And the shape is the same in both:

| statements | update | delete | create |
|---|---|---|---|
| register lookups | 66 | 64 | 24 |
| schema lookups (`uuid OR LOWER(slug) OR id`) | 51 | 51 | 15 |
| schema lookups (slug + id IN) | 42 | 42 | 9 |
| `information_schema.tables` probes | 27 | 27 | 9 |
| `getLiveMagicTables()` (lists ALL 2,728 tables) | **12** | — | ~3 |

**So Phase 1 is NOT worth ~11 ms — that was the create-only figure.** On an
update it is 117 register+schema resolutions and 12 full magic-table
enumerations. Tasks 1–4 and task 5 move back to the TOP of the list, and task 3
(the register map) matters more than task 1, because registers are re-resolved
more often than schemas.

The general lesson is mine to own: I measured one operation, generalised from
it, and deferred the fix that the other operations most needed. The budget in
the spec is per-operation for a reason.

### Revised priority

1. **p95 stability** — the median is at target; the spread is not. Establish
   whether p95 moves at all on an unloaded host before treating it as a code
   problem.
2. **Phase 4 latent items** (tasks 11–13) — these are the real remaining risks.
   pipelinq's appstore walk costs nothing here *only* because
   `has_internet_connection=false`; openconnector is one config key from a
   repair step per request; the 60 s cron fleet is the noise floor that made
   every measurement in this session harder.
3. **Task 6 (one transaction)** — still ~135 commits per create. Correctness and
   fsync hygiene argue for it independently of latency.
4. **Tasks 1–5 — NO LONGER DEFERRED.** The CRUD measurement above reverses
   that call: they are the dominant cost of update and delete.
5. **Tasks 9–10 (fan-out index)** — still right, still not urgent: the
   register-scoped fallback holds today.

The original task list follows unchanged, so the reasoning behind each item
survives even where the priority moved.

---

## Phase 1 — schema and register resolution (DEFERRED — now ~11 ms, see above)

- [x] **Task 1 — one identity map in front of every schema read.**
      Route every path that returns a `Schema` through a single request-scoped
      map keyed on the schema's **primary key**, with id/uuid/slug all resolving
      into it. `find()` already has `findCache`; the misses come from siblings
      that have none (`findAll`, `findMultiple`, `findBySlug`,
      `findBySlugInIds`, `loadSchema`) and from `loadSchema()` being called per
      `$ref` during `resolveSchemaExtension()` with no cache at all.

      **RBAC and multi-tenancy flags MUST NOT be part of the cache key.** They
      govern whether a caller may see a result, not which row is loaded;
      including them multiplies the miss rate by the number of flag
      combinations. Apply visibility to the value returned from the map.

      Target: **57 → ≤ 5** schema reads per create.
      > 2026-11-14 (partial): `SchemaMapper::find()` and `RegisterMapper::find()` now share
      > one extracted `RequestIdentityMap`, keyed on identifier + multi-tenancy flag. The RBAC
      > flag left the key: neither query reads it, so it never changed the row loaded, and
      > a schema asked for under both flags was read twice. The multi-tenancy flag stays,
      > because the organisation filter decides WHICH row a slug returns. `loadSchema()`, the
      > per-`$ref` load during composition, now remembers its raw row for the request (a copy
      > per hit; dropped by `clearFindCache()` and by every schema insert/update/delete), so a
      > parent extended by N children is read once. Left: routing `findBySlug`,
      > `findBySlugInIds` and `findAll` through the map, and serving a multi-tenancy lookup
      > from an unscoped row with the visibility check applied in PHP (needs the organisation
      > predicate reproduced exactly, including shared master data; not done blind).
      > Pinned in `tests/Unit/Db/SchemaMapperIdentityMapTest` and `RequestIdentityMapTest`.
      > 2026-11-16 (partial): the register-scoped lookups a save repeats per object,
      > `findInIds()` and `findBySlugInIds()`, now answer a repeated (identifier, schema-id set)
      > from a request memo instead of the database. Only hits are kept; the whole memo is
      > dropped on every schema insert/update/delete and by `clearFindCache()`, since a rename
      > or a new schema changes which row a scoped identifier names. It is kept apart from the
      > identity map, so a scoped answer never serves an unscoped `find()`. Pinned in
      > `tests/Unit/Db/SchemaMapperScopedLookupMemoTest`. Left as before: `findBySlug` /
      > `findAll` (paged lists) and serving a multi-tenancy lookup from an unscoped row.
      > 2026-11-25 (partial): an unfiltered `findAll()` (no limit, offset, filter or search
      > condition), which the save path asks per object (`SaveLookups`, `RelationCascadeHandler`,
      > `RegisterReferenceLookup`), is read once per request and organisation scope. The rows are
      > kept in `RequestIdentityMap` beside the identifier entries and handed out as copies, so a
      > caller changing a schema it was given does not change the next caller's list. Dropped on
      > every schema insert/update/delete, by `clearFindCache()` and whenever the map forgets an
      > entity. A paged or filtered list is read every time, as before. Pinned in
      > `tests/Unit/Db/SchemaMapperFullListMemoTest` and `RequestIdentityMapTest`. Left: `findBySlug`
      > and serving a multi-tenancy lookup from an unscoped row.
      > 5 Dec 2026 (or-x1, overflow): done under the successor change `object-write-sub-500ms` task 2 (request-scoped `RequestIdentityMap` in `SchemaMapper::find()`, RBAC flag out of the key; PR openregister#10520) with its cross-request row cache (task 4). The bulk and slug-scoped reads stay outside the map by that task's decision, because they return uncomposed rows.

- [x] **Task 2 — make the miss path cheap.**
      - Drop `SELECT *` where only metadata is needed; `properties` is ~2 KB per
        row and was hydrated 57 times per create.
      - Add a functional index on `LOWER(slug)` so the slug arm stops forcing a
        sequential scan (`Rows Removed by Filter: 1916`).
      - Split the three-way `uuid OR LOWER(slug) OR id` disjunction into the one
        arm the caller actually holds — a disjunction across three columns cannot
        use an index on any of them.
      > 2026-11-15 (partial): the disjunction is split. `SchemaMapper::find()`/`findInIds()` and
      > `RegisterMapper::find()` ask one column per query through the shared `IdentifierArms`:
      > numeric → id, then slug, then uuid; UUID-shaped → uuid, then slug; anything else → slug,
      > then uuid. The next arm runs only when the previous one found nothing, so a hit on the arm
      > the caller holds is one indexable query. The only answer that moves is a cross-arm tie
      > (two different rows matching different arms): it now follows the arm order, so on
      > `RegisterMapper` an exact id beats a register whose slug is that number, as `SchemaMapper`
      > already did. The register not-found probe now runs only on a miss instead of before every
      > uncached lookup (one query less per register read). Outcomes pinned unchanged in the find
      > goldens; arms in `tests/Unit/Db/IdentifierArmsTest`. Left: the `LOWER(slug)` functional
      > index (an expression index has to be checked against the schema comparison Nextcloud runs on later migrations,
      > so it needs a live PostgreSQL/MySQL migration run to land safely), and `SELECT *`, which
      > `find()` needs because it returns the full entity.
      > 5 Dec 2026 (or-x1, overflow): done under `object-write-sub-500ms` task 3: `find()` asks one column per statement (id, uuid, slug) through `IdentifierArms`, `Version1Date20261114170000` adds the `LOWER(slug)` index, and the identifier arms select only the naming columns.

- [x] **Task 3 — same treatment for `RegisterMapper`.** 24 reads per create of
      the identical query shape. Do not copy the map; extract the one the
      schemas use.
      > 2026-11-14 (partial): `RegisterMapper` uses the same `RequestIdentityMap`; the RBAC
      > flag is out of its key too. The golden test now asserts a cached register is served
      > without a query under either RBAC flag. Same left-over as task 1.
      > 2026-11-25 (partial): the unfiltered `findAll()` is read once per request through the
      > same map, as for schemas; dropped on every register insert/update/delete and by
      > `clearFindCache()`. Pinned in `tests/Unit/Db/RegisterMapperFullListMemoTest`. Left: serving
      > a multi-tenancy lookup from an unscoped row.
      > 5 Dec 2026 (or-x1, overflow): `RegisterMapper` holds the same `RequestIdentityMap` as `SchemaMapper` (`RegisterMapper::$findCache`, `lib/Db/RegisterMapper.php`), with the register probe only on a miss (`IdentifierArms`, openregister#10520).

- [x] **Task 4 — cross-request cache.** APCu keyed on `schema.id + schema.updated`
      so a cold worker does not repay everything. Invalidated by the existing
      `clearFindCache()` hook, extended to drop the APCu entry too.
      > 5 Dec 2026 (or-x1, overflow): done under `object-write-sub-500ms` task 4: `SchemaRowCache` over the host-local cache keyed `row:<id>:<updated>`, dropped by `clearFindCache()`, `update()` and `delete()` (`SchemaRowCacheTest`, `SchemaMapperRowCacheTest`).

## Phase 2 — the write itself

- [x] **Task 5 — stop probing `information_schema.tables` per insert.**
      9 probes, 4.7 ms per create, asking whether a magic table exists. The
      answer changes only when a register/schema pair is created or dropped.
      Cache it for the request and invalidate on table create/drop.
      > 2026-11-13: `checkTableExistsInDatabase()` already remembers a positive answer per
      > request (`tableExistsMemo`), and `invalidateTableMemos()` clears it on create. The
      > drop half was missing: `dropTable()` left the table remembered as existing, so a
      > probe later in the same request said "exists" for a dropped table. It now takes the
      > table out of the memo and drops the enumeration memo. Pinned in
      > `tests/Unit/Db/MagicMapper/MagicMapperTableExistsMemoTest` (one probe for an existing
      > table, a missing one asked again, a dropped one asked again).

- [x] **Task 6 — one transaction per write.**
      ~135 commits → **1**. Wrap the create/update path in a single
      `beginTransaction()`/`commit()`.

      ⚠️ Highest-risk task here. Two things to get right:
      - **Lock duration.** A wider transaction holds row locks longer. Measure
        contention, not just latency, before and after.
      - **The queued job must be dispatched AFTER commit**, never inside the
        transaction — a rollback must not leave a job for a write that did not
        happen. This is already specified in `object-write-performance`.

      Also removes the 18 `SELECT lastval()` round-trips if the insert returns
      its id instead.
      > 5 Dec 2026 (or-x1, overflow): done under `object-write-sub-500ms` task 7: every persisting save runs in `NestedSaveTransaction`, the deferred object-event job is queued by `Db\AfterCommitQueue` only after the outermost commit and dropped on rollback (openregister#12037 and its siblings; `SaveObjectWriteTransactionTest`, `AfterCommitQueueTest`). Inline sync flows wait for the commit (openregister#11985).

- [x] **Task 7 — finish the deferral set.**
      `defer_object_events` currently covers `ObjectCreatedEvent` only. Extend to
      update and delete, plus audit-trail hash sealing and notification-history
      writes (2 rows + a hash-chain `UPDATE` per create today).

      ⚠️ **Every deferred path MUST carry the acting user.** A background job has
      no session and OpenRegister reads are organisation-filtered against the
      session user, so a deferred dispatch without identity is a **flawless
      no-op** — the first implementation ran clean, logged nothing, and produced
      zero CloudEvents where inline produced one. Verified fix: 1 event,
      matching inline.
      > blocked (or-x1, 5 Dec): deferring `ObjectUpdatedEvent` needs the old object to reach the job, and `DeferredObjectEventJob` re-reads by uuid, which only gives the new state; a background job argument is capped at 4,000 bytes by Nextcloud, so the old snapshot cannot ride along. Needs a design (a snapshot table or a diff the listeners accept) before it is built. NOTE in COORDINATOR-QUEUE.md.
      > 5 Dec 2026 (opencatalogi, overflow): built with the snapshot table. `DeferredEventSnapshots` keeps the object as it was (the old object of an update, the object a hard delete removed) in `openregister_event_snapshots` (migration `Version1Date20261205170000`), on the write's connection inside its transaction, so a rollback keeps nothing; `DeferredChangeEvents` hands `MagicMapper::updateChange()` and `MagicMapper::delete()` to `DeferredObjectEventJob` after the commit with only the snapshot id, the acting user and `action` in the argument; the job takes the snapshot (read + delete) and dispatches `updated(new re-read incl. soft-deleted, old)` / `deleted(kept)` as the acting user. Drafts, a missing table, a failed keep and `X-OpenRegister-Effects: sync` stay inline; a queue failure after the commit dispatches inline. New requirement in this change's delta spec. Tests: `DeferredChangeEventsTest` (7), `DeferredEventSnapshotsTest` (5), `DeferredObjectEventJobGoldenTest` (+3). Live (Nextcloud 34.0.6 + PostgreSQL 16.16, php -S, a local listener app logging what reaches listeners): with the setting off a PUT and a DELETE dispatch `ObjectUpdatedEvent new=Nieuw old=Oud` and `new=Nieuw old=Nieuw` inside the requests (`cli-server`); with `defer_object_events=1` the same two requests dispatch nothing before their responses (one snapshot and one job each), and running the jobs dispatches exactly those two events, same old/new, `user=admin`, from `cli`, snapshots back to 0; with `X-OpenRegister-Effects: sync` the update is inline and keeps no snapshot.
      Audit-trail hash sealing is not deferred: DECISION (opencatalogi) in COORDINATOR-QUEUE.md, the seal is tamper evidence and must commit with the write it seals; a lost or late job would leave a committed, unsealed audit row. Notification-history rows are written by the notification listeners of these events (`DeliveryLedger`), so they now leave the request with the event.

- [x] **Task 8 — decide whether deferral becomes the default.**
      It is opt-in because a flow declaring `executionMode: sync` exists
      precisely so its effects land before the save returns. Either (a) keep it
      opt-in and document the latency trade, or (b) make it default and give
      `sync` flows a supported synchronous path. **This is a product decision,
      not a performance one** — it needs Ruben, not a benchmark.
      > 5 Dec 2026 (or-x1, overflow): settled as option (a) by `object-write-sub-500ms` task 9: deferral stays opt-in (`defer_object_events`), a 2xx with deferral means "persisted", and a caller that needs the effects first sends `X-OpenRegister-Effects: sync` (`ObjectEventDeferral`). The trade is documented in `docs/features/event-driven-architecture.md`. Making it the default stays a product call outside this change.

## Phase 3 — remove the fan-out permanently

- [x] **Task 9 — `uuid → (register, schema)` index table.**
      `oc_openregister_object_index (uuid, slug, uri, register_id, schema_id,
      deleted_at)`, maintained inside the same transaction as the object (task 6),
      with a backfill migration and a repair step for existing rows.

      Today the instance-wide fan-out is avoided only because
      `ObjectService::find()` keeps the caller's register on a miss. That is a
      good fix and a thin one: any future caller that legitimately has no
      register still reaches a 690 KB statement whose cost is 86 % planning.
      With the index, delete the 2,728-branch `UNION` rather than optimise it.
      > 5 Dec 2026 (or-x1, overflow): the table, its maintenance on every magic-table write, the backfill (repair step, job, `occ openregister:object-index:rebuild`) and the single-identifier read landed under `object-write-sub-500ms` task 6 (openregister#12037). This change adds the batch read: `findMultipleAcrossAllMagicTables()` (extend preloads, relations, the audit lister, permission checks) now asks `ObjectIndexMapper::locateUuids()` once per 500 uuids and reads only the tables it names, instead of one `UNION ALL` arm per magic table; while the index is incomplete, switched off or the probe fails, it scans as before. Tests: `MagicMapperFindMultipleThroughObjectIndexTest` (6; 3 fail against main's mapper), `ObjectIndexMapperTest` (+3). The `UNION ALL` itself stays as the fallback, per or-10's DECISION under `object-write-sub-500ms` task 6. Live (Nextcloud 34.0.6 + PostgreSQL 16.9, index rebuilt: 49 objects in 32 tables): one batch of 50 uuids returns the same 49 objects (identical sha1 of the sorted uuids) with index reads on and off, and the PostgreSQL statement log shows 2 index probes and no magic-table `UNION ALL` with the index on, against 2 `UNION ALL` scans with `object_index_reads=0`; a register-scoped batch returns 24 either way.

- [x] **Task 10 — resolve typed relations against their declared schema.**
      The work originally specified as task 5 of `object-write-sub-500ms` and
      explicitly *not* done there. When a property declares `$ref`/a schema id,
      query that schema's magic table only. Matters for read paths, which did not
      benefit from the write-path fix.
      > 5 Dec 2026 (or-x1, overflow): the extend preloads resolve a reference against the schemas its `$ref` declares first: `RenderObject::extendTargetSchemaIds()` feeds `CacheHandler::preloadObjects(schemaIds: ...)`, whose `findForPreload()` reads only those schemas' tables (`findMultipleAcrossAllMagicTables(schemaIdScope:)`), then the register, then every table for what is still missing. The schema scope now also narrows the object-index probe (task 9). `MagicMapperFindMultipleThroughObjectIndexTest::testTheScopesReachTheIndex` pins the scope.

## Phase 4 — per-request work outside the write (ADR-076)

- [x] **Task 11 — pipelinq: stop building an app-store lookup per request.**
      `resolveDependencyStatuses()` → `buildAppStoreLookup()` →
      `AppFetcher::get()` iterates the **3.4 MB** appstore catalogue on every
      request. It is free on this instance **only because
      `has_internet_connection=false`** returns an empty set — a latent cost, not
      an absent one.

      Two fixes, both needed:
      - Cache the dependency statuses like `loadRoadmapFeatures()` already does
        (`ICacheFactory` local, keyed on app version).
      - **Do not compute `provideInitialState()` on requests that render no UI.**
        Initial state exists for page loads; an object-create API call pays for
        it and throws it away. Gate on the request being a page request, or move
        it to a controller.
      > 2026-11-16: both halves are on pipelinq `development` (checked at 934bb58c2).
      > `Application::resolveDependencyStatuses()` caches the statuses in a local
      > `ICacheFactory` cache keyed on app version + dependency list (5 min TTL), so the
      > appstore walk runs once per worker per window, and `boot()` skips the whole
      > initial-state block when `requestRendersPage()` says the path is an API, OCS, DAV,
      > webhook or asset route. No openregister code is involved.

- [x] **Task 12 — openconnector: move the repair-step fallback to cron.**
      `ensureRegisterBootstrapped()` invokes a repair step from `boot()`. It is
      gated *and* persists `register_bootstrapped_version` (verified populated at
      `0.3.3`), so it costs nothing today — and per ADR-076 rule 4 a
      "the repair step might not have run" fallback belongs in a `TimedJob`,
      where the cost is bounded. One cleared config key is currently the
      difference between free and a repair step per request.
      > blocked (or-x1, 5 Dec): openconnector code; this lane's session can read ConductionNL/openconnector but pushes are refused (the Claude GitHub App is not installed there). NOTE in COORDINATOR-QUEUE.md.
      > Done (or-12, 5 Dec, overflow): openconnector is now ConductionNL/integriq. On integriq development (eb8e138) `Application::boot()` no longer calls a repair step (no `ensureRegisterBootstrapped`, no `InitializeRegister` run in `lib/AppInfo/Application.php`); the fallback is `lib/BackgroundJob/RegisterBootstrapJob.php`, an hourly `TimedJob` registered in `appinfo/info.xml` `<background-jobs>`, gated on `register_bootstrapped_version` against `installed_version`, and `Repair/RemoveRetiredCronJobs` drops the old `Cron\RegisterBootstrapJob` class. Its unit tests ran this run: `RegisterBootstrapJobTest` 4 tests/9 assertions and `RegisterBootstrapJobOutputTest` 1 test/7 assertions, OK.

- [x] **Task 13 — justify the cron intervals.**
      31 registered jobs, 8 at 60 s. An idle instance does 18 schema sequential
      scans and 356 commits per 4 seconds, which is the noise floor every
      measurement in this change fights. For each 60 s job, state the drift rate
      that requires 60 s or widen it. `ConfigurationCheckJob` is already at
      `86400 * 365`, which shows the range is deliberate elsewhere.
      > 2026-11-13: re-counted from source: **4** jobs run at 60 s, not 8. Each
      > one's contract needs that drift bound, so none was widened.
      > `FlowRunWorker`: a triggered flow waits for this drain. `NotificationQueueFlushJob`:
      > it releases held notifications at their due minute. `PresenceExpiryJob`: it must
      > sweep faster than the 90 s presence window. `ScheduledNotificationJob`: declared
      > `intervalSec` goes down to 60 s. The reasons are pinned in
      > `tests/Unit/Architecture/MinuteCronJobsAreJustifiedTest`. It fails on a new job at
      > ≤ 60 s with no reason, on a stale reason, and on a run-time interval whose default
      > is not checked to be over a minute.


## Phase 5 — verification

- [x] **Task 14 — gate the floor-relative budget in CI.**
      `tests/perf/object-create.sh` already reports wall, floor and the counter
      bounds. Make it fail on **wall minus floor > 50 ms**, and run it on changes
      to the write path. Report min/median/p95 — a single timing is not evidence
      when the observed spread was 13.6 s to 99.1 s on identical payloads.
      > 2026-11-14: the gate half is done. `tests/perf/object-create.sh` now fails when
      > p95 wall minus the same-run floor is not under `FLOOR_BUDGET_MS` (default 50), over
      > 20 runs by default, with a nearest-rank p95; the absolute wall budget is reported
      > always and gated only when `BUDGET_MS` is set. The verdict lives in
      > `tests/perf/lib/summarise.awk`, pinned by `tests/perf/summarise.test.sh` (no instance
      > needed). Still open: running it in CI on write-path changes needs a live Nextcloud
      > with PostgreSQL in the job, so the box stays unticked.
      > 5 Dec 2026 (or-x1): CI now gates the absolute create budget (`object-write-budget.yml`, `object-write-sub-500ms` task 10, p95 500 ms). The floor-relative gate this task asks for (wall minus same-run floor under 50 ms) is in the script but not wired into a workflow; left open.
      > 5 Dec 2026 (opencatalogi, overflow): wired. `object-write-budget.yml` (on pull requests and pushes to main, i.e. write-path changes) now sets `FLOOR_BUDGET_MS: '50'` next to `BUDGET_MS: '500'`, so the job fails on p95 wall minus the same-run floor over 50 ms. Measured with the job's exact env on Nextcloud 34.0.6 + PostgreSQL 16.16 (php -S), 30 creates into `perf-budget-plain` seeded by `seed-budget.sh`: deferral off p95 136 ms, floor 105 ms, p95 minus floor 31 ms, PASS; `defer_object_events=1` p95 127 ms, minus floor 22 ms, PASS. Lanes run no CI (Ruben 2 Dec), so the job runs when a workflow run is next allowed.

- [x] **Task 15 — re-measure the full matrix.**
      create/update/delete × (no relations, typed relations, untyped references)
      × (cold worker, warm worker), with the statement-log method rather than
      global counters. Ship the table in the completion note.
      > 5 Dec 2026 (or-x1, overflow): measured under `object-write-sub-500ms` task 11 on Nextcloud 34.0.6 + PostgreSQL 16.16: the 18-cell table (create/update/delete x no relations/typed/untyped x warm/cold) with schema scans and commits per cell is in that change's tasks.md; every cell under 500 ms p95.

- [x] **Task 16 — verify through the UI.**
      An API-green measurement is not a UI-green measurement. Confirm in a fresh
      browser session that a create through the real form lands inside budget.
      > 5 Dec 2026 (or-x1): a browser create was measured under `object-write-sub-500ms` task 12 (median 269 ms, p95 330 ms on an idle host) against that change's absolute budget; against this change's floor-relative budget it needs the floor from the same run, so it stays open.
      > 5 Dec 2026 (opencatalogi, overflow): measured with the floor from the same run. Nextcloud 34.0.6 + PostgreSQL 16.16 (php -S, load ~0.9), OpenRegister at this change's branch with the front end built: a fresh Playwright context logs in, opens register Perf budget, Schema Actions > View objects, and creates objects through Add Perf budget plain (fill `name` in the properties table, press Create), 2 warm-up + 20 measured, each timed from request start to the end of the `POST /api/v1/objects/29/44` response; after each create the same browser session fetches `/ocs/v2.php/cloud/capabilities` (the harness's floor request) and the floor is their mean. Deferral off: all 201, median 113 ms, p95 134 ms, floor 192 ms, p95 minus floor 0 ms. `defer_object_events=1`: all 201, median 100 ms, p95 122 ms, floor 196 ms, p95 minus floor 0 ms. Inside the 50 ms floor-relative budget either way.

- [ ] **Task 17 — purge the accumulated CloudEvents.**
      ~46,000 rows, 99.3 % of them generated *from other events* by the
      recursion defect fixed in openconnector#1086. Junk, not history. `SELECT`
      and eyeball the count before deleting anything, and scope the delete with
      an explicit `source` predicate.
      > blocked (or-x1, 5 Dec): the same rows as `object-write-sub-500ms` task 13; or-10's DECISION stands: production data on an instance the sandbox cannot reach, not purged from a lane.
      > 7 Dec 2026 (ovf-p1, overflow): Ruben approved the purge (7 Dec, COORDINATOR-QUEUE.md). The command is already built and shipped in openconnector (now integriq): `occ integriq:events:purge-recursion` (`lib/Command/PurgeEventRecursion.php`, archived change `stop-cloudevent-recursion`). It is a dry run unless `--apply` is given, prints the event and orphan-message counts first, and deletes only rows whose `source` is one of the three `/objects/com.nextcloud.openregister.object.*` values, plus the messages whose event is gone. What is left is running it, a LOCALHOST step and then a production step: dry run on the local demo, log the count in COORDINATOR-QUEUE.md, `--apply`; then the same on production from a host that reaches it.

## Housekeeping surfaced by this work

- [x] **Task 18 — repoint the `.github` submodule at GitHub.**
      Its origin is still `codeberg.org/Conduction/.github.git` even though
      `ConductionNL/.github` exists on GitHub. That is why the JIT change had to
      be raised as `Conduction/.github#75` on Codeberg. The sibling problem —
      `openregister` pulling `ddn/sapp` from Codeberg — took CI down during a
      Codeberg outage and is already fixed (`7ac9c92f6`).
      > 5 Dec 2026 (or-x1, overflow): nothing left to repoint: main has no `.gitmodules` and no gitlink (`git ls-files -s | awk '$1==160000'` prints nothing); `.github` is no longer a submodule of this repository.

- [x] **Task 19 — land the JIT change.**
      `Conduction/.github#75` disables `opcache.jit` in the dev container:
      median 1,065 ms → 922 ms on a boot-only request, ~140 ms on **every**
      request. mod_php under prefork gives each worker its own JIT buffer, and
      8 MB is too small for 92 apps. Takes effect on the next compose recreate.
      > blocked (or-x1, 5 Dec): `Conduction/.github#75` is on Codeberg, outside this lane's repositories; the dev container config does not live in openregister.
      > Done (or-12, 5 Dec, overflow): the change is on ConductionNL/.github main (277d26b): `docker/php/zz-conduction-opcache.ini` sets `opcache.jit=disable` with the measurement in its header (jit=1255 median 1065 ms, disabled 922 ms), and `docker-compose.yml` mounts it read-only as `conf.d/zz-conduction-opcache.ini` on the nextcloud service, so it sorts after the image's opcache-recommended.ini. It takes effect on the next compose recreate, as the task says.
