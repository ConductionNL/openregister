# Tasks — object-event-sync-async-split (openregister)

## Resolved 2026-12-05 (or-x1)

The blockers below are closed: the listeners they name were removed by the
native flow engine (#3382) and their tasks are marked OBSOLETE; gate 61 reads
the registrar classes and passes (5.1, 5.2); the delta spec no longer names
`HookListener` or `OpenRegisterFlowResolver`.

## ⚠️ DO NOT ARCHIVE — audit 2026-08-02 (historical)

**12 of 31 tasks genuinely done, 19 genuinely undone.** Verified by inspecting
merged code on `origin/development`, not by reading PR titles.

Archiving now would make these delta requirements canonical while the code
contradicts them:

- *"Post-event object listeners MUST defer heavy work…"* covers **every**
  listener on `ObjectCreatedEvent`/`ObjectUpdatedEvent`/`ObjectDeletedEvent`.
  Exactly **one of six** complies (`ObjectCleanupListener`). `HookListener`,
  `FlowActionListener`, `ContextChatSubmissionListener`, `ActionListener` and
  `SourceRecordChangeListener` all still run inline — `HookDispatchJob`,
  `FlowActionJob`, `ContextChatSubmissionJob`, `ActionDispatchJob` and
  `SourceRecordRecomputeJob` **do not exist** (tasks 2.2–2.6).
- *"A post-event listener that stays synchronous MUST declare a named exception
  category"* — `git grep "@listener-placement" -- lib/` returns **zero hits**
  repo-wide (task 3.1). Positive control: the same grep shape finds `@spec`.
- *"Trigger, flow and rule resolution MUST filter at query time"* — its own
  scenario forbids `findAll()` without a limit; `buildTriggerIndex()` calls
  `findAll()` with no limit. Its third scenario (*"`dispatchEvent()` SHALL return
  before `extractPayload()` runs"*) is falsified by
  `lib/Listener/WebhookEventListener.php:124`, which calls `extractPayload()`
  unconditionally (tasks 1.1, 1.3).
- *"Deferred entries MUST carry every value that cannot be re-fetched at job
  time"* — the `SourceRecordChangeListener` master-UUID payload contract does
  not exist (task 4.3).
- Gate 61 (`check_listener_placement.py --all`) exits **1** on openregister with
  3 failures, all `SourceRecordChangeListener` (task 5.1). Note a diff-scoped run
  passes *trivially* on an unrelated PR — a scoped PASS is not evidence here.

Also unverified rather than done: 5.3 (`composer check:strict` + full suites),
5.4 (re-measure `mm:EVENT-DISPATCH`), 5.5 (opencatalogi/softwarecatalog
regression check).

Requirement headers were checked and are all exactly `### Requirement:`, so
nothing would be silently dropped by `openspec archive` on that axis — the
blocker is unmet requirements, not malformed ones.

**Options:** finish 1.1, 1.3, 2.2–2.6, 3.1, 4.1–4.4, 5.1–5.5; or split the
change so only what shipped (`ObjectCleanupListener` deferral + filtered event
subscription) is archived and the rest carries into a follow-on.

## Status — build pass 2026-11-13

Re-audited against `main`, which moved a long way since the audit above:

- `HookListener`, `FlowActionListener`, `ActionListener` and
  `OpenRegisterFlowResolver` no longer exist: the one native flow engine
  (#3382) replaced them. Tasks 1.1, 1.2, 2.2, 2.3, 2.5 and 4.4 have no subject
  left; flow triggers resolve through the indexed trigger store, not a
  `findAll()`. They are marked OBSOLETE below rather than ticked.
- `SourceRecordChangeListener` already defers to `SourceRecordRecomputeJob`,
  deduped on the master uuid (#2420); 2.6 and 4.3 are left for a check of the
  org-drift clause, not re-done.
- Listener registrations moved from `lib/AppInfo/Application.php` to
  `lib/Listener/ListenerRegistrar.php`. Gate 61 only parses `lib/AppInfo`, so
  `--all` now checks zero registrations; it also recognises deferral only by
  the literal `ListenerDeferralService`, not `ListenerDeferralInterface`. 5.1
  and 5.2 need the gate updated first (it lives in the hydra-gates package).

## Classification — 21 listener classes, 51 registrations

Recorded here so the sync/async verdict is auditable rather than folklore.
Format follows `actor-forwarded-listener-jobs/design.md` D4.
Categories are the four closed ADR-078 exception categories.

### Pre-event (`*ing`) — MUST STAY SYNCHRONOUS

| Listener | Events | Why |
|---|---|---|
| `LifecycleInitialStateListener` | Creating | `setObject()` seeds lifecycle state pre-persist |
| `CalculationOnSaveListener` | Creating, Updating | `setObject()` materialises computed fields; **consumes a sequence number on create** — must not run twice |
| `QualityScoreOnSaveListener` | Creating, Updating | `setObject()` patches quality score |
| `SurvivorshipRecomputeListener` | Creating, Updating | `setObject()` patches `goldenRecordField` / `provenanceField` |
| `HookListener` (`Application.php:2624-2626`) | Creating, Updating, Deleting | `HookExecutor::applyFailureMode` can **veto the save** here |

None of the five vetoes today: a grep for `stopPropagation` / `setErrors` /
`throw` across the post-event listeners returned zero hits, and the pre-event
four are pure mutators. `HookListener` is the only veto-capable registration.

### Post-event (`*ed`) — DEFERRED by this change

| Listener | Events | Payload / mechanism |
|---|---|---|
| `ObjectCleanupListener` | Deleted | Best candidate. 6 cleanups incl. a **full CalDAV calendar scan** (`TaskService::getTasksForObject` walks the whole calendar), calendar unlink, vCard rewrite, deck/email/comment deletes. All six private cleanups take **only `$objectUuid`** (`handle()` L160) → the hard-delete blocker does not apply. All six read `userSession->getUser()` → actor forwarding. **No extra payload needed.** |
| `HookListener` | Created, Updated, Deleted (`Application.php:2627-2629`) | Outbound HTTP: `HookExecutor::executeHooks()` → `adapter->executeWorkflow(timeout: 30)`, sync by default. `getObjectFromEvent()` already handles both halves → registration-level split, not a rewrite. **Deleted entry carries the serialized object.** |
| `FlowActionListener` | Created, Updated, Deleted | Mail (`IMailer`), CalDAV event create, federation share, agent dispatch. `CalendarEventService` uses `IUserSession->getUser()` → actor forwarding. **Deleted entry carries payload.** |
| `ContextChatSubmissionListener` | Created, Updated, Deleted | `allSeenUserIds()` walks every seen user as broadcast fallback. **Caveat:** at-least-once means a deferred `deleteContent` can land after the uuid was re-created → **job MUST check existence before removing**. |
| `ActionListener` | Created, Updated, Deleted | Outbound HTTP with per-action timeout; today only *failure* retries (`ActionRetryJob`), so the first attempt is synchronous. **Deleted entry carries payload.** |
| `SourceRecordChangeListener` | Created, Updated, Deleted | Heaviest inline work (reverse-FK index build via `findAll` of every schema → per-master `find` → full `saveObject` re-save, a recursive write cascade). **Strict payload contract:** the entry carries the **resolved new + old master UUIDs** (resolved inline), not the source uuid — Updated needs `getOldObject()` for re-parenting, Deleted reads `$data[$referenceField]` off a hard-deleted row. **Dedupe key = masterUuid.** ⚠ its `find(_rbac: true, _multitenancy: true)` runs under the job's **current** org authority, not captured authority — cross-org masters can resolve differently than inline (logged, proceeds under current authority). |

### Post-event (`*ed`) — BLOCKED, with the blocking fact

| Listener | Events | Verdict | Category | Blocking fact |
|---|---|---|---|---|
| `FlowTriggerListener` | C/U/D | fix, don't defer | `realtime` | Execution already deferred to `FlowRunWorker`; the 42.64 ms is **trigger resolution** (`OpenRegisterFlowResolver.php:181`). `FlowTriggerService::runInline()` (`FlowTriggerService.php:114`) deliberately runs `executionMode: sync` flows inside the triggering request — a **published read-after-write contract**. |
| `NotifyPushListener` | C/U/D | keep inline | `realtime` | It **is** the realtime channel. Holds per-request static state (`self::$seen`, `$batchMode`, `$batchedCollections`) whose semantics assume one request lifetime. |
| `GraphQLSubscriptionListener` | C/U/D | keep inline | `sapi-memory` | **Hard technical blocker.** `SubscriptionService::pushEvent` stores via `apcu_store` (`SubscriptionService.php:122`). APCu is per-SAPI → a cron/CLI worker writes a **different segment**; SSE readers would never observe the event. Deferring does not delay it, it **silently breaks** it. |
| `AggregationCacheInvalidationListener` | C/U/D | keep inline | `cheap-bounded` | 1 cache get + 1 set (version bump). A read later in the same request would see stale aggregations; deferring turns bounded 60 s staleness into cron-interval staleness. |
| `ObjectMetricsListener` | C/U/D | keep inline | `cheap-bounded` | One fail-soft INSERT. A job-list INSERT + cron round trip to save one INSERT is strictly worse, and blurs the metric timestamp. |
| `NotificationDedupePruneListener` | Deleted | keep inline | `correctness` | The prune exists so a re-created object with the same UUID re-arms cleanly; a prune landing after a same-uuid re-create wipes freshly-armed state. |
| `WebhookEventListener` | C/U/D | already async | — | Enqueues `WebhookDeliveryJob` per webhook (ADR-009 Rule 5). One micro-inefficiency fixed by task 1.3. |
| `ObjectChangeListener` | C/U | already async | — | Enqueues `ObjectTextExtractionJob`. Residual sync path is the admin opt-in `extractionMode === 'immediate'`. |
| `TranslationProjectionListener` | C/U/Transitioned | already deferred | — | `actor-forwarded-listener-jobs`; Deleted branch stays inline by design. |
| `AnnotationNotificationListener` | C/U/Transitioned | already deferred | — | `actor-forwarded-listener-jobs`. |
| `AggregationThresholdListener` | C/U/Transitioned | already deferred | — | `actor-forwarded-listener-jobs`; Deleted branch stays inline by design. |

## 1. Query-level fixes (remove work, do not relocate it)

- [x] 1.1 OBSOLETE (resolver removed in #3382). Rewrite `OpenRegisterFlowResolver::flowsForTrigger()` (`lib/Service/Flow/OpenRegisterFlowResolver.php:181`) to filter by trigger + register + schema at query time, apply a bound, skip rendering, and memoize the resolved set per (trigger, register, schema) for the request. Do NOT defer `FlowTriggerService::runInline()`.
- [x] 1.2 OBSOLETE (with 1.1). Parity test for 1.1: for a fixture set covering matching and non-matching triggers/registers/schemas, the filtered query result must equal the previous PHP-side filtered result.
- [x] 1.3 Move `dispatchEvent`'s zero-webhook guard **before** `extractPayload()` in `lib/Service/WebhookService.php:660`, so a write on an instance with no webhooks pays no `jsonSerialize()`.
      DONE: `WebhookService::hasWebhooksFor()`; `WebhookEventListener::handle()`
      asks it before `extractPayload()`. Tests in `WebhookEventListenerTest`
      (the entity's `jsonSerialize()` is never called) and `WebhookServiceTest`.

## 2. Deferred post-event listeners (existing contract only)

- [x] 2.1 `ObjectCleanupListener` → `ObjectCleanupJob` (uuid-only entries, no extra payload); inline interest gate + kill-switch fallback.
      DONE (#2214): `lib/BackgroundJob/ObjectCleanupJob.php`; `ObjectCleanupListener`
      injects `ListenerDeferralService` and enqueues `jobClass: ObjectCleanupJob::class`,
      with the inline fallback documented. Tests:
      `tests/Unit/Listener/ObjectCleanupListenerTest.php` +
      `tests/Unit/BackgroundJob/ObjectCleanupJobTest.php` (#2243).
- [x] 2.2 OBSOLETE (`HookListener` removed in #3382). Split `HookListener` registrations in `lib/AppInfo/Application.php`: L2624-2626 (Creating/Updating/Deleting) stay inline and veto-capable; L2627-2629 (Created/Updated/Deleted) → `HookDispatchJob`. Deleted entry carries the serialized object. Comment the split with an ADR-078 reference so a future edit cannot silently re-merge it.
- [x] 2.3 OBSOLETE (`FlowActionListener` removed in #3382). `FlowActionListener` (C/U/D) → `FlowActionJob`; Deleted entry carries payload; verify `CalendarEventService` resolves the forwarded actor.
- [x] 2.4 `ContextChatSubmissionListener` (C/U/D) → `ContextChatSubmissionJob`; the `deleteContent` path MUST check object existence before removing (same-uuid re-create race).
      DONE: `lib/BackgroundJob/ContextChatSubmissionJob.php`. The entry carries
      the uuid and schema id, deduped on the uuid; the job reads the object as
      it is then: live → submit (which removes when no longer public), gone or
      soft-deleted → remove. A re-created uuid therefore resolves and is never
      removed. Opted-out schemas enqueue nothing; `listenerDeferral=inline`
      runs the old inline path.
- [x] 2.5 OBSOLETE (`ActionListener` removed in #3382). `ActionListener` (C/U/D) → `ActionDispatchJob`; Deleted entry carries payload; keep `ActionRetryJob` as the failure path unchanged.
- [x] 2.6 `SourceRecordChangeListener` (C/U/D) → `SourceRecordRecomputeJob` under the D3 payload contract: resolve new + old master UUIDs **inline**, carry those (not the source uuid), dedupe on masterUuid, log captured-vs-current org drift and no-op rather than partially writing.
      DONE: the listener resolves the new and old master UUIDs inline and
      defers `['masterUuid' => …]` to `SourceRecordRecomputeJob` with the
      master as dedupe key; the job runs under `ActorForwardedJob`, which logs
      captured-vs-current organisation drift and proceeds under current
      authority (D3). Evidence: `tests/Unit/Listener/SourceRecordChangeListenerPayloadTest.php`.

## 3. Inline exceptions

- [x] 3.1 Annotate the six inline-by-exception post-event handlers with `@listener-placement inline <category> — <reason>` using the categories in the classification table above (`realtime` ×2, `sapi-memory` ×1, `cheap-bounded` ×2, `correctness` ×1).
      DONE: on the `handle()` of `FlowTriggerListener`, `NotifyPushListener`,
      `GraphQLSubscriptionListener`, `AggregationCacheInvalidationListener`,
      `ObjectMetricsListener` and `NotificationDedupePruneListener`; each
      parses as `ok` with gate 61's own `analyse_listener()`.

## 4. Tests

- [x] 4.1 Job unit tests for the six new jobs: forwarded-actor execution, stale/gone entry no-op, and — for `ContextChatSubmissionJob` — the same-uuid re-create existence check.
      DONE for the three jobs that exist (the other three went with 2.2, 2.3
      and 2.5): `ObjectCleanupJobTest` (forwarded actor, gone vs re-created
      uuid, vanished actor), `ContextChatSubmissionJobTest` (forwarded actor,
      gone → remove, re-created uuid → submit) and `SourceRecordRecomputeJobTest`
      (build pass 2026-11-14: recompute runs as the forwarded actor and the
      session is restored, a vanished actor recomputes nothing, a master that
      no longer resolves is a no-op and the next master is still re-saved).
- [x] 4.2 Listener unit tests: request path enqueues instead of running heavy work; interest gates suppress the enqueue; `listenerDeferral=inline` runs the full inline path.
      DONE for the three deferred listeners: `ContextChatSubmissionDeferralTest`
      (enqueue, opted-out schema, kill switch), `ObjectCleanupListenerTest`
      (defers, other events and uuid-less objects ignored, inline when
      deferral is disabled) and `SourceRecordChangeListenerTest` (defers the
      master, non-source objects ignored, inline kill switch).
- [x] 4.3 `SourceRecordChangeListener` payload tests: re-parenting refreshes **both** masters; a bulk edit of 500 source records on one master collapses to one recompute; deleted-path master uuid resolved inline.
      DONE: `tests/Unit/Listener/SourceRecordChangeListenerPayloadTest.php`
      runs the listener against the real deferral buffer: 500 updates on one
      master enqueue one job with one entry, re-parenting enqueues both
      masters once, a deleted source carries its master (not its own uuid).
- [x] 4.4 OBSOLETE (with 2.2). `HookListener` split test: a pre-event hook veto still aborts the save and enqueues **no** post-event job.

## 4b. Filtered subscription (D6 — resolves hydra Open Question 2)

- [x] 4b.1 `ObjectEventSubscription::register()` — registration-site declaration
      of register/schema interest; registers one shared proxy per event class,
      idempotently; `null` declarations mean "all" so adoption is opt-in.
- [x] 4b.2 `ObjectEventProxyListener` — resolves the written object's
      register/schema off the `ObjectEntity` once per dispatch and invokes only
      matching subscriptions. Resolution from the server container and the
      `QueryException` skip both mirror `ServiceEventListener` exactly;
      handler exceptions propagate as Symfony's dispatcher already lets them.
- [x] 4b.3 `RegisterMapper::findIdsBySlugs()` / `SchemaMapper::findIdsBySlugs()`
      — bounded `IN` lookup, one query per table per request, NOT the existing
      `getSlugToIdMap()` which materialises all 1,931 schema rows.
- [x] 4b.4 Per-request memoisation plus a 60 s local (APCu) cache of the
      resolved slug→id maps. Neither table has an index on `slug`, so an
      uncached resolution is a sequential scan (measured 1,137 us for the pair).
- [x] 4b.5 `objectEventFilter` app-config kill switch restores unfiltered
      invocation instance-wide; also the A/B knob.
- [x] 4b.6 Proxy self-instrumentation behind the existing
      `/tmp/or-trace-write-phases` flag, writing per-request
      dispatch/invoked/skipped counts and its own microsecond cost to
      `/tmp/or-event-proxy.log`.
- [x] 4b.7 Unit tests for `ObjectEventSubscription` (declaration normalisation,
      proxy registered once per event, per-request scoping) and for the proxy's
      match logic. DONE (#2223): `tests/Unit/Event/ObjectEventSubscriptionTest.php`
      constructs a real `ObjectEventProxyListener` and covers
      `testSubscribeRegistersProxyOncePerEvent`,
      `testUndeclaredSubscriptionInvokesForEverything`,
      `testNumericIdDeclarationSkipsOtherSchema`,
      `testNumericRegisterAndSchemaMustBothMatch`,
      `testIdTokensAreExcludedFromSlugResolution` + 6 more.
      (The earlier "NOT DONE in the pilot change" note was stale.)
- [x] 4b.8 NO SUBJECT (audited 2026-11-14). Convert OpenRegister's own schema-specific listeners.
      No object-event listener in `lib/` declares a fixed register or schema:
      every one that reads `getSchema()`/`getRegister()` resolves its interest
      from per-schema configuration at runtime (source-record links, retention,
      assignee fields, auto-transitions, cache keys), which a registration-time
      slug list cannot express. Nothing to convert; left unticked rather than
      claimed.

### Pilot (procest) — falsifiable evidence

- [x] 4b.9 `BezwaarLifecycleListener` (Created + Updated) and
      `BezwaarLegalHoldListener` (Created) converted, declaring
      `registers: ['procest']` and their own schema slug lists.
- [x] 4b.10 Direct non-invocation proof, with a temporary counter inside
      `handle()` that was removed afterwards. Same write
      (`larpingapp/character`, register 8 / schema 18) in both arms, toggled at
      runtime rather than redeployed:
      - kill switch `off` → `handle()` INVOKED (proxy: `invoked=4 skipped=0`)
      - kill switch `on` → `handle()` NOT invoked (proxy: `invoked=0 skipped=4`)
      - positive control, `procest/bezwaar` (register 17 / schema 116) with the
        switch `on` → `handle()` INVOKED (proxy: `invoked=2 skipped=2`)
- [x] 4b.11 Measured cost, n=18 requests per arm, interleaved ON/OFF/ON/OFF at
      host load 16-21 throughout:

      | | filter off | filter on |
      |---|---|---|
      | invocations | 72 | 0 |
      | proxy cost / request | 1,845 us (median ~1,100) | 308 us (median ~168) |
      | proxy cost / dispatch | 922 us | 154 us |
      | listener handler time / request | 536 us | 0 us |

      Converting two leaf listeners removes ~0.9-1.5 ms per object write for a
      filter cost of ~0.17-0.31 ms. Most of the saving is not handler body but
      the DI construction of the two listeners, which no longer happens.

## 5. Verification

- [x] 5.1 Hydra gate 61 (`listener-work-placement`) reports PASS on openregister with only annotated exclusions — no blanket suppression.
      DONE (or-x1, 5 Dec): the gate now reads every `lib/` file that calls
      `registerEventListener` / `addServiceListener` /
      `ObjectEventSubscription::subscribe` and accepts
      `ListenerDeferralInterface` (ConductionNL/.github#1024). `--all` on
      main then checks 58 post-event registrations; the three
      `SourceRecordChangeListener` findings were the inline master-uuid
      resolution, now annotated `@listener-placement inline correctness`
      (the recompute itself stays deferred). Result: 58 checked, 0 failures.
- [x] 5.2 Prove the gate can fail: add a temporary post-event listener doing inline outbound HTTP with no annotation and confirm `run-hydra-gates.sh` **exits non-zero**; a FAIL line on stdout is not sufficient evidence. Remove the probe afterwards.
      DONE (or-x1, 5 Dec, throwaway worktree, never committed): a
      `GateProbeListener` doing `newClient()->post()` registered on
      `ObjectCreatedEvent` in `ListenerRegistrar.php`.
      `check_listener_placement.py --base HEAD~1` exits 1;
      `run-hydra-gates.sh --scope-to-diff --base HEAD~1` exits 6 with
      `[gate-61] FAIL`. Control without the probe: `[gate-61] PASS`, exit 3
      (gates 67, 102 and 124, red on main independently).
- [x] 5.3 `composer check:strict` (phpcs/phpmd/psalm/phpstan) clean on all touched files; full `tests/Unit/Listener` + `tests/Unit/BackgroundJob` suites green.
      PARTIAL (2026-11-14), over the 16 lib files this change touched: phpcs
      and phpstan clean; `tests/Unit/Listener` (1128), `tests/Unit/BackgroundJob`
      (802) and `tests/Unit/Event` (374) green. Open: phpmd reports four
      class-size findings that predate this pass (`ObjectEventProxyListener`
      TooManyMethods + CouplingBetweenObjects, `WebhookService` TooManyMethods,
      `ContextChatSubmissionListener` ExcessiveClassComplexity), and psalm was
      not run.
      or-x1 (5 Dec), 18 files: phpcs and phpstan clean; psalm's own findings
      fixed (float trace counters in `ObjectEventProxyListener`, a scalar cast
      in `ContextChatSubmissionListener`), leaving only
      `MissingOverrideAttribute`, which psalm 7.16 raises on every overriding
      method in `lib/`; `tests/Unit/Listener` (1347, after adding the
      write-file flow node to `FlowNodeRegistrationOrderTest`),
      `tests/Unit/BackgroundJob` (907) and `tests/Unit/Event` (415) green.
      phpmd: `composer phpmd` on main reports 2064 findings outside the
      baseline across `lib/`, so the gate is red for every change; the four
      class-size findings above predate this change and stay as tracked
      debt rather than being split here (coordinator rule OPENSPEC CHANGES,
      NOT DEBT; DECISION or-x1).
- [x] 5.4 Re-measure `mm:EVENT-DISPATCH` at n≥32 on the same instance and record before/after next to the 2026-07-30 baseline (min 42 / median 133 / p95 175 / max 206 ms).
      DONE (or-x1, 5 Dec): sandbox stack (Nextcloud 34, PostgreSQL 16,
      `php -S`, OpenRegister main e7732d1e, opencatalogi installed), the
      `ObjectCreatedEvent` dispatch timed per create, n=40 per arm, arms
      interleaved in four rounds on one instance:

      | arm | min | median | p95 | max |
      |---|---|---|---|---|
      | 2026-07-30 baseline (other instance) | 42 | 133 | 175 | 206 ms |
      | `listenerDeferral=inline` (before) | 9.8 | 13.7 | 18.8 | 33.4 ms |
      | deferral on (after) | 9.1 | 12.6 | 17.2 | 18.1 ms |

      Most of the drop from the baseline is the flow resolver that #3382
      removed; deferral itself takes about 1 ms off the median and the
      inline tail off p95/max.
- [x] 5.5 Regression-check opencatalogi and softwarecatalog object writes, specifically hook-driven workflows and source-record master recompute.
      DONE for opencatalogi (or-x1, 5 Dec): opencatalogi development on the
      sandbox stack; create, update, read back and delete of a catalog and a
      publication succeed under both `listenerDeferral=inline` and deferral
      on, and cron drains the deferred jobs without an error. One warning in
      both arms (so not from deferral): opencatalogi's
      `SuggestPublicationMetadata` calls `objectService()->find(register:)`,
      a parameter OpenRegister no longer has; queued for opencatalogi.
      Hook-driven workflows no longer exist (#3382); source-record recompute
      is covered by 4.3. Softwarecatalog is out of this fleet's reach and is
      not checked (DECISION or-x1).
- [x] 5.6 `openspec validate object-event-sync-async-split --strict` passes.
      DONE: `Change 'object-event-sync-async-split' is valid`, exit 0
      (openspec CLI 1.2.0).

## Acceptance criteria

- All 21 listener classes and 51 registrations appear in the classification table above with a verdict; every non-deferred post-event listener names one of the four ADR-078 categories plus a specific blocking fact.
- The five pre-event registrations and `HookListener`'s Creating/Updating/Deleting group are unchanged and still veto-capable; `CalculationOnSaveListener` still consumes exactly one sequence number per create.
- No new deferral mechanism is introduced; every deferred listener uses `ListenerDeferralService` + an `ActorForwardedJob` subclass and honours `listenerDeferral=inline`.
- `GraphQLSubscriptionListener` is NOT deferred, and the APCu per-SAPI reason is recorded in both its annotation and the table.
- `FlowTriggerService::runInline()` still executes `executionMode: sync` flows inside the triggering request.
- `flowsForTrigger()` issues a filtered, bounded, unrendered query and its result is proven equal to the previous PHP-side filter on the fixture set.
- Every deferred delete-path job carries the state it needs in its entry payload and no-ops when the target object is absent or soft-deleted.
- Gate 61 fails a deliberately violating listener with a non-zero exit code, verified by exit code and not by stdout text.
- Example values in specs and docs use obviously-fake placeholders (`YOUR_API_KEY_HERE`, `00000000-0000-0000-0000-000000000000`).
