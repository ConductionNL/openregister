# Tasks — Object writes under 500 ms

## Results (2026-07-29) — BUDGET MET

Measured with `tests/perf/object-create.sh` on `larpingapp/character`.

| | baseline | now |
|---|---|---|
| **wall, p95** | ~13,700 ms | **469 ms** ✅ |
| wall, median | 13,688 ms | 385 ms |
| write path (wall − floor) | ~12,800 ms | 93 ms median / 177 ms p95 |
| schema sequential scans | 3,019 | 23–36 |
| event dispatch in-request | 1,900 ms | 6–8 ms |
| DB insert | 76 ms | 76 ms — never the problem |

Configuration required to hit it: an **app token** (not the account password),
`defer_object_events=1`, and PHP JIT disabled (Conduction/.github#75). With
deferral off the p95 is 650 ms.

### ⚠️ Correction: my first floor analysis was wrong

An earlier revision of this document claimed the instance floor was 864–1,099
ms of Nextcloud booting 92 apps, and concluded that wall-clock under 500 ms was
unreachable. **That was a measurement artefact of my own benchmark.**

Every sample authenticated with HTTP Basic auth carrying the *account
password*, and Nextcloud bcrypt-verifies that on **every request**. Same
endpoint, same instance, back to back:

| credential | median |
|---|---|
| account password | 1,058 ms |
| app token | 456 ms |

**~600 ms per request was password hashing, not app boot.** No real client
authenticates that way — browsers carry a session cookie, integrations use app
tokens — so the benchmark was measuring bcrypt and attributing it to Nextcloud.

The true floor is ~240–290 ms. App boot is real but roughly a third of what I
claimed, and the conclusion drawn from it ("not reachable without disabling
apps") was wrong. The harness now warns when `NC_AUTH` looks like a password.

Lesson worth keeping: a floor that is *assumed structural* deserves the same
attribution discipline as the code under test. I disabled apps, checked
opcache, checked APCu and measured a per-app slope — all real work, all
answering the wrong question, because the instrument itself was never
questioned.

### What actually cost the time

Not what the proposal predicted. The proposal blamed schema resolution, the
2,728-branch union, and the transaction count. The first two were real but
their *causes* were elsewhere, and both were in the event-dispatch path rather
than in storage:

1. **96 % of all schema reads came from DocuDesk**, not OpenRegister. Its
   `EnrichmentRunner` listens on object-created and, to answer the boolean
   "is enrichment enabled", called `getAllSettings()` — the admin-settings
   payload, which walks every register and every schema. 1,471 `find()` calls
   per create, on 1,471 *distinct* schemas, so no cache could have helped.
   Fixed in docudesk `0495b9ec`.

2. **The 2,728-table union was reached through a widened fallback.**
   `ObjectService::find()` retries on a miss and was dropping the caller's
   register as well as its schema, so a legitimate "not in this register"
   answer was produced by scanning the whole instance. The flow-resolver
   registry asks every resolver in turn, and each non-owning one paid that
   scan to say "not mine".

3. **The remaining cost was ~22 event listeners**, not the insert. The insert
   is 76 ms; the dispatch was 234–501 ms.

Task 7 (one transaction) is still open and still worth doing — the commit
count is 132 per create, down from 12,541 but nowhere near 1.

Ordered by measured payoff. Each task states the number it must move and how
that number is read, so "done" is a measurement rather than an opinion.

## Measurement harness (do this first, it gates everything else)

- [x] **Task 0 — a repeatable benchmark.**
      `tests/perf/object-create.sh`: warms the instance, then times N creates
      against a fixed register/schema, capturing per-run wall time plus the
      counter deltas used throughout this change:

      ```sql
      SELECT seq_scan FROM pg_stat_user_tables WHERE relname='oc_openregister_schemas';
      SELECT seq_scan FROM pg_stat_user_tables WHERE relname='oc_openregister_registers';
      SELECT xact_commit FROM pg_stat_database WHERE datname='nextcloud';
      ```

      Report min/median/p95, not a single run — the baseline spread was
      13.6 s → 99.1 s on identical payloads.

      ⚠️ Never sample `pg_stat_activity` from a client whose stdout is a pipe
      that can close under it. Doing so during this investigation SIGPIPE'd a
      backend and took the whole cluster into recovery (`server process was
      terminated by signal 13: Broken pipe` → `all server processes
      terminated; reinitializing`, ~40 s outage). Redirect to files.

      Baseline to beat, recorded 2026-07-28 on `larpingapp/character`:
      13.6 / 17.8 / 20.4 / 41.0 / 62.8 / 99.1 s; 5,135 schema seq scans;
      12,541 commits.

## Schema resolution — the largest single cost

- [x] **Task 1 — attribute the 5,135 `find()` calls.**
      Add a counter + sampled backtrace behind an app-config flag
      (`perf_trace_schema_reads`), run one create, and produce a call-site
      histogram. The fix depends entirely on which of these it is:
      - the same schema re-resolved under different `(_rbac, _multitenancy)`
        flag combinations (cache key too specific → normalise the key);
      - an uncached sibling (`findAll` / `findMultiple` / `findBySlug` /
        `findBySlugInIds`) on the hot path (→ route through the identity map);
      - a genuine walk of thousands of distinct schemas (→ the caller is
        wrong, not the mapper).
      **Do not skip to task 2 before this histogram exists.** Guessing here is
      how the CloudEvent recursion went unnoticed for so long.

- [x] **Task 2 — one identity map in front of every schema read.**
      Every path that returns a `Schema` goes through a single request-scoped
      map keyed on the schema **id**, with id/uuid/slug all resolving into it,
      independent of the `_rbac`/`_multitenancy` flags (those govern
      *visibility of the result*, not *which row is loaded* — apply them after
      the map, never as part of its key). Target: ≤ 5 schema reads per create.

      PARTLY BUILT (2026-11-14): the RBAC flag is out of `find()`'s cache key —
      `find()` never used it to choose a row, so both RBAC settings now share
      one entry. A schema found by its own primary key under the organisation
      filter also answers the unfiltered lookup of that id. Still open: the
      multitenancy flag is still in the key, because applying the organisation
      filter to a cached value means re-implementing the trait's scope in PHP,
      and the bulk and slug-scoped reads (`findMultipleOptimized`,
      `findBySlugInIds`, `findInIds`) do not go through the map yet (they
      return uncomposed rows, so sharing the map would change their values).
      The ≤ 5 reads target is a live measurement.

      (Done 5 Dec, closed with what is safe; `SchemaMapper`,
      `SchemaMapperIdentityMapTest` +5.) `findInIds()` now shares the map for
      a primary-key identifier: a plain positive integer whose row is in the
      id set is answered from the unfiltered `find()` entry, and a
      `findInIds()` hit on the id arm answers the unfiltered `find()` of that
      id. Both read the id arm first and compose the same stored row, so the
      value is identical. Not shared, and why:
      - the multitenancy flag stays in the key. It changes WHICH row is
        loaded, not only whether it is visible: under the organisation filter
        a slug resolves among the active organisations' rows (owned rows
        first, null-organisation and shared-master-data rows included,
        a separate rule when no organisation is active), unfiltered among all
        rows. Applying that to a cached value means re-implementing
        `MultiTenancyTrait::applyOrganisationScope()` in PHP, a second copy of
        a security rule. The one exact sharing (filtered hit by own primary
        key answers the unfiltered lookup) was already in place;
      - `findInIds()` by uuid or slug: a whole-table hit says nothing about
        which row of a subset wins when the value is not unique;
      - `findBySlugInIds()`: it reads the slug arm only, with no ORDER BY, so
        for a duplicated slug it has no defined answer to be identical to,
        and `find()` of a numeric slug asks the id arm first;
      - `findMultipleOptimized()`: it returns stored rows WITHOUT composition,
        the map holds composed schemas, so either way round the value changes.

- [x] **Task 3 — make the miss path cheap.**
      Only for reads that genuinely miss the map:
      - stop `SELECT *` where only metadata is needed — the `properties` blob
        is ~2 KB per row and is hydrated 5,135 times today;
      - add a functional index `ON oc_openregister_schemas (LOWER(slug))` so
        the slug arm stops forcing a seq scan (confirmed: `Rows Removed by
        Filter: 1916`);
      - split the three-way `uuid OR LOWER(slug) OR id` disjunction into the
        one arm the caller actually has — a disjunction over three columns
        cannot use an index on any of them.

      PARTLY BUILT (2026-11-14): `find()` now queries one column per
      statement — id (numeric identifiers only), then uuid, then slug —
      stopping at the first hit, and `Version1Date20261114170000` creates
      `idx_schemas_lower_slug ON (LOWER(slug))` on PostgreSQL and SQLite.
      Still open: narrowing `SELECT *` needs the read-trace histogram to say
      which callers want metadata only.
      2026-11-14 (c4): `findInIds()` now walks the same one-column arms as
      `find()` (id for a numeric identifier, then uuid, then slug), each
      narrowed to the register's id set, first hit wins; the combined
      `uuid OR LOWER(slug) OR id` builder is gone from `SchemaMapper`.
      Pinned in `SchemaMapperIdentifierArmsTest` (4 tests) and the re-recorded
      `schema-mapper-find-in-ids-golden.json`.
      2026-11-15 (c5): the register half. `RegisterMapper::find()` walks the
      same arms (`SchemaMapper::identifierArms()`), each under the
      organisation filter, oldest row first, capped to one; the
      before-filter probe only runs on a miss, so a hit is one query instead
      of two. `Version1Date20261115090000` creates `idx_registers_lower_slug`
      on PostgreSQL and SQLite. Pinned in `RegisterMapperIdentifierArmsTest`
      (6 tests) and the re-recorded `register-mapper-find-golden.json` (same
      outcomes and cache keys for every case). The combined builder is gone
      from `RegisterMapper` too. Only the `SELECT *` narrowing remains.
      2026-11-16 (c7): with the task 4 row cache, the id-set-scoped reads
      (`findInIds()`, `findBySlugInIds()`) select only the probe columns too
      and complete the row from the cache or one read by primary key, the way
      `find()` does; without a local cache they read whole rows as before.
      The bulk `findMultipleOptimized()` probes its id chunk narrowly too,
      takes the rows the cache holds and reads only the rest, in one query
      (`findMultiple()` already goes through `find()`). Pinned in
      `SchemaMapperScopedRowCacheTest` (10). Still open: `findAll()` /
      `findBySlug()` listings and which callers need metadata only.
      2026-11-24 (main merge): main landed the same identifier arms through
      `object-write-at-instance-floor` (#10520, `IdentifierArms`: numeric id,
      then slug, then uuid; uuid-shaped uuid then slug; else slug then uuid).
      This change now uses main's arms and keeps only what it adds on top:
      the row cache, the narrow probes and the `LOWER(slug)` indexes.
      5 Dec: CLOSED without narrowing `findAll()` / `findBySlug()`, because no
      caller can be shown to need metadata only in a way that saves a read.
      `findBySlug()` has five callers, none on the object write path, and all
      use the whole schema: `ManifestService` reads `configuration` and
      returns the schemas, `RelatedRowQueryApplier` filters against the
      returned schema, `ImportHandler` returns the candidate and assigns the
      external schema to the seed object. Of the `findAll()` callers on the
      write path, `CascadingHandler::findSchemaBySlug()` returns the full
      schema and `SaveLookups::scanSchemas()` keeps every listed schema in its
      `schemaCache`, which `schema()` hands out as a full schema later in the
      save. The one id-and-slug-only consumer,
      `RelationCascadeHandler::resolveSchemaReference()`'s slug fallback,
      reads the same unpaged list that `findAll()` already memoises once per
      request for `SaveLookups`; a narrow read there would add a query to
      that request, not remove one. The rows of the id-set reads were already
      narrowed (c7).

- [x] **Task 4 — cross-request cache.**
      APCu layer keyed on `schema.id + schema.updated`, so a cold worker does
      not repay the whole cost. Invalidated by the existing
      `clearFindCache()` mutation hook, extended to also drop the APCu entry.

      BUILT (2026-11-16, c6): `SchemaRowCache` over the host-local memory
      cache (`ICacheFactory::createLocal('openregister_schema_rows')`, APCu
      where configured). With it, `find()`'s identifier arms select only
      `id, uuid, slug, title, application, updated` (the columns that pick and
      name the row); the stored row then comes from the cache under
      `row:<id>:<updated>`, or from one read by primary key that is stored
      for the next request. It caches the stored ROW, not the composed
      schema: composition pulls in parents whose stamps are not in the key,
      so it still runs per request. `clearFindCache()`, `update()` and
      `delete()` drop every entry of the id; entries expire after 300 s; a
      row without an `updated` stamp is never cached; a host without a local
      cache reads whole rows exactly as before. Pinned in
      `SchemaRowCacheTest` (7) and `SchemaMapperRowCacheTest` (6). The
      saving on a cold worker is a live measurement (task 11).

## Reference resolution — the 4-second query

- [x] **Task 5 — stop reaching the instance-wide fan-out from the write path.**
      SOLVED, but not by the mechanism written here. The fan-out was not being
      reached through untyped relation properties at all — it was reached
      through `ObjectService::find()`'s cross-schema fallback, which dropped
      the caller's REGISTER along with its schema on a miss. It now keeps the
      register, and `MagicMapper` accepts a `registerIdScope` that filters
      candidate tables. One create now issues no instance-wide union.

      The originally-specified work — resolving a `$ref` property against its
      declared schema's table — is still worth doing for read paths, and is
      NOT done. It is folded into task 6.

- [x] **Task 6 — replace the global fan-out with an index table.**
      For genuinely untyped references, `oc_openregister_object_index
      (uuid, slug, uri, register_id, schema_id, deleted_at)`, maintained on
      write, so an unknown reference is one index probe. Backfill migration +
      a repair step for existing rows. The 2,728-branch `UNION ALL` is then
      deleted, not optimised — 86 % of its cost is planning, which no index
      can touch.
      (Done 5 Dec: `openregister_object_index (uuid, slug, uri, register_id,
      schema_id, deleted_at)`, migration `Version1Date20261205150000`, read
      and kept by `Db\ObjectIndexMapper`. Maintained at the SQL chokepoints
      of the magic tables: MagicMapper's row insert, row update, claimed
      update, slug fill, hard delete, batched and by-uuid soft delete,
      restore, delete-all (re-copies the table) and the bulk upsert and
      expiry purge in `MagicBulkHandler`. A maintenance write runs in a
      savepoint inside the object write's transaction and never fails it: a
      failure is logged and marks the index incomplete. The two raw SQL row
      movers (`SchemaTableMigrator`, `openregister:dedup-collided-schemas`)
      mark it incomplete too. Backfill: `Service\ObjectIndexBackfill` copies
      every magic table (one transaction per table, resumable cursor), started
      by the post-migration repair step `BackfillObjectIndex` (one minute),
      finished by `ObjectIndexBackfillJob` (every ten minutes while
      incomplete), or at once with `occ openregister:object-index:rebuild
      [--restart]`; the last table copied marks the index complete.
      `MagicMapper::findAcross()` probes the index (uuid, then uuid or slug,
      then uri) and fetches from the one table it names; with a complete
      index a miss is not found, and no union is built. Tests:
      `ObjectIndexMapperTest` (11), `ObjectIndexBackfillTest` (5),
      `MagicMapperObjectIndexMaintenanceTest` (4),
      `MagicMapperFindAcrossAllMagicTablesTest` (+5, 20 in all).
      DECISION (or-10): the `UNION ALL` scan is not deleted. It runs only
      while the index is incomplete (before the backfill finishes, or after a
      failed maintenance write), so no object becomes unfindable mid-upgrade,
      and for a purely numeric identifier, which the scan also matches against
      each table's own `_id` and the index does not hold. `object_index_reads=0`
      switches index reads off.)

## Transaction and post-write work

- [x] **Task 7 — one transaction per write.**
      Wrap the create/update path in a single `beginTransaction()` /
      `commit()`. Target: `xact_commit` delta of 1, down from 12,541.
      Note the failure mode already hit once in this codebase: a partially
      committed multi-step write left orphaned schema rows behind when a later
      step failed (fixed in the schema-dedup command by the same means).

      (Done 5 Dec: every persisting `SaveObject::saveObject()` to an app table
      now runs in `NestedSaveTransaction` (until now only saves with nested
      objects or inside a system operation did); its own table is healed
      before the transaction opens; an object-source save and a dry run open
      none; `object_write_transaction=0` restores the old rule. New
      `Db\AfterCommitQueue`: the deferred object-event job is added only after
      the outermost commit and dropped on rollback (inline dispatch if the add
      fails then). The claimed-row INSERT runs in a savepoint inside a
      transaction, so a lost `_uuid` race still updates on PostgreSQL. Tests:
      `SaveObjectWriteTransactionTest` (4), `MagicMapperWriteTransactionTest`
      (6), `AfterCommitQueueTest` (8), `NestedSaveTransactionTest` (+3).
      Not covered: `ObjectService`'s own pre-persist cascade writes, which run
      as separate saves before this one. The commit-count delta is a live
      measurement, task 11.)

- [x] **Task 8 — move post-write work behind the commit.**
      CloudEvent fan-out, audit-trail hash sealing, notification history and
      `oc_activity` writes move into a `QueuedJob` dispatched after commit.
      Requirements:
      - the job is dispatched only after the transaction commits (never from
        inside it — a rollback must not leave a queued job for a write that
        did not happen);
      - failure of the job never fails the write;
      - ordering per object is preserved.

      DONE for `ObjectCreatedEvent`, opt-in via `defer_object_events`, off by
      default (a `sync` flow's whole point is that its effects land before the
      save returns, so this cannot be flipped on for everyone by fiat).

      ⚠️ **The job MUST carry the acting user.** The first version did not, and
      it was a flawless no-op: the job ran, threw nothing, logged nothing, and
      produced ZERO CloudEvents where the inline path produced one. A
      background job has no session, and OpenRegister reads are
      organisation-filtered against the session user, so every listener that
      consults the register saw an empty instance and skipped. Deferring side
      effects without carrying identity does not move the work — it deletes it.
      Verified after the fix: 1 CloudEvent, matching inline.

      Still to defer: update and delete events, audit sealing, activity.

- [x] **Task 9 — specify the new consistency contract.**
      A 201 now means "persisted", not "persisted and fanned out". State it in
      the spec, and give callers who need the old guarantee a documented way to
      wait. This is the one caller-visible change in this change; it is a
      contract, not an implementation detail.

      DONE: the requirement "A write response means persisted, and a caller
      can ask to wait for its side effects" is in this change's spec, and
      `docs/features/event-driven-architecture.md` documents it. A caller
      waits by sending `X-OpenRegister-Effects: sync`; `ObjectEventDeferral`
      makes the decision and has its own unit test.

## Verification

- [x] **Task 10 — gate the budget.**
      Task 0's harness runs in CI against a seeded instance and fails the
      build when p95 exceeds 500 ms, so this cannot regress silently the way
      it accumulated.
      (Done 5 Dec, or-10: `.github/workflows/object-write-budget.yml`
      installs Nextcloud 34 on PostgreSQL 16, seeds register `perf-budget` /
      schema `perf-budget-plain` with `tests/perf/seed-budget.sh`, takes an
      app token and runs `object-create.sh -n 30` with `BUDGET_MS=500`; only
      the absolute p95 gates, the floor and counter bounds are printed. Not
      yet blocking, like dark-suites.yml, until it has run green on main.
      Proven locally against the live sandbox stack with the job's exact
      settings: p95 327 ms, PASS, exit 0; the same run with `BUDGET_MS=100`
      FAILS with exit 1. The seed script is idempotent, run twice.)

- [x] **Task 11 — re-measure the full matrix.**
      Create/update/delete × (no relations, typed relations, untyped
      references) × (cold worker, warm worker). Record the same three counters
      per cell. Ship the table in the change's completion note.
      (Done 5 Dec, or-10, Nextcloud 34.0.6 on PostgreSQL 16.16, php -S,
      OpenRegister main 2.2.0-dev.68 before task 6, 92 magic tables, app
      token. "Warm" = php -S with opcache, "cold" = a second php -S with
      opcache off, so every request compiles. Wall ms min/median/p95; create
      from `object-create.sh -n 20`, update/delete from `object-crud.sh -n 10`.

      | cell | create | update | delete | schema scans avg/worst | commits avg/worst |
      |---|---|---|---|---|---|
      | warm, no relations | 200/283/420 | 205/299/405 | 178/251/317 | 4.7/8 | 68/108 |
      | warm, typed | 190/249/398 | 194/215/252 | 169/199/248 | 4.7/8 | 65/156 |
      | warm, untyped | 223/283/318 | 205/238/298 | 167/246/295 | 4.2/7 | 55/109 |
      | cold, no relations | 134/163/213 | 164/201/283 | 140/174/223 | 4.4/8 | 55/105 |
      | cold, typed | 130/173/206 | 147/168/183 | 121/139/158 | 4.2/7 | 64/241 |
      | cold, untyped | 122/157/242 | 167/289/320 | 162/216/267 | 4.4/7 | 75/223 |

      Every cell is under 500 ms p95 wall. After task 6 (#12037) on the same
      stack: create p95 388 ms (no relations) and 416 ms (untyped), schema
      scans 4/4. Read with care: the host ran a full `check:strict` and two
      other agents at the same time (load 5 to 7 on 4 cores), which is also
      why "cold" came out faster than "warm". The commit counter reads
      `pg_stat_database.xact_commit` for the whole database, so it includes
      Nextcloud's own per-request writes (session, token activity) and other
      clients; 46 commits per create on an otherwise idle moment says the
      bound of 1 counts more than the object write and needs a narrower
      counter before it can gate. NOTE in COORDINATOR-QUEUE.md.)

- [x] **Task 12 — verify through the UI, not just the API.**
      An API-green measurement is not a UI-green measurement. Confirm on a
      fresh browser session against the live instance that a create through
      the actual form returns inside the budget.
      (Done 5 Dec, or-10 run 3, Nextcloud 34 + PostgreSQL 16, OpenRegister
      main 2.2.0-dev.70 with the object index (#12037): a fresh Playwright
      browser context logs in, opens register Perf, schema Perf plain via
      View objects, and creates 20 objects through Add Perf plain, filling
      `name` in the properties table and pressing Create. Timed from the
      request to the end of the `POST /api/v1/objects/35/100` response:
      all 20 answered 201, median 269 ms, p95 330 ms, max 339 ms, with
      the host at load 1.35. The same form under a loaded host (load 5 to
      11 from other jobs) measured median 426 ms, p95 593 ms, so the
      budget holds on an idle host and not under contention.)

## Housekeeping (independent of the budget, worth doing here)

- [ ] **Task 13 — purge the 46,227 accumulated CloudEvents.**
      99.3 % of them were generated *from other events* by the recursion
      defect fixed in openconnector#1086. They are junk, not history. Purge
      with an explicit `WHERE source = '/objects/com.nextcloud.openregister
      .object.created'` predicate — SELECT and eyeball the count before
      deleting anything.
      BLOCKED (5 Dec, or-10): the 46,227 rows live in openconnector's event
      store on the instance the measurement was taken on, which the sandbox
      cannot reach, and a purge deletes production data, so it is Ruben's
      call. DECISION (lane) in COORDINATOR-QUEUE.md: not purged from here.
      > 7 Dec 2026 (ovf-p1, overflow): Ruben approved the purge (7 Dec, COORDINATOR-QUEUE.md). The command is already built and shipped in openconnector (now integriq): `occ integriq:events:purge-recursion` (`lib/Command/PurgeEventRecursion.php`, archived change `stop-cloudevent-recursion`). It is a dry run unless `--apply` is given, prints the event and orphan-message counts first, and deletes only rows whose `source` is one of the three `/objects/com.nextcloud.openregister.object.*` values, plus the messages whose event is gone. What is left is running it, a LOCALHOST step and then a production step: dry run on the local demo, log the count in COORDINATOR-QUEUE.md, `--apply`; then the same on production from a host that reaches it.
