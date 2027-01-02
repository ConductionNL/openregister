# Design: temporal values without a sweep

Read at openregister `main` on 30 Dec 2026.

## What the sweep does today

`TemporalCalculationSweepJob` (`lib/BackgroundJob/TemporalCalculationSweepJob.php`, hourly, `temporal_calculation_sweep_interval`) calls `TemporalCalculationSweepService::runSweep()`. `TemporalSweep/TemporalCalculations::materialised()` takes every `x-openregister-calculations` entry with `materialise: true`; `anyTemporal()` says a schema is swept when one of them has `now` anywhere in its expression (the `{"now": …}` operator or the `"now"` string). `TemporalSchemaSweeper` reads each such schema in pages of 200 (50-page budget per run, cursor in `temporal_calculation_sweep_cursor`), skips terminal lifecycle states (`LifecycleTerminals`), and `TemporalObjectRefresher` / `CalculationRecomputer` rebuild the payload with `CalculationPayloadBuilder`, which resolves every `@ref` through `ReferenceResolver::resolveRelatedObject()` → `ObjectService::find()`. That `find()` runs with the default `audit: true` of `ObjectFindOptions`, so every reference of every swept object writes a `read` row (`GetObjectReadAudit::withReadRegistered()`). A changed value is saved through the write path, which fires `calculatedChange` notification rules (`NotificationTriggerMatcher`).

Non-materialised calculations are already evaluated at read time by `VirtualCalculations`, but only when the caller asks for `_extend=calculations` (`RenderObject::applyRequestedCalculations()`), and only against the object itself (no `@ref`).

## D-1: three kinds of calculation

| Kind | Test on the declaration | Example | Stored? |
|---|---|---|---|
| stamp | the expression returns its own stored value when that is set: `coalesce(prop <self>, …)`, possibly inside `if` | `closedAt`, `breachedAt`, `receivedAt`, `startDate` | yes, once |
| temporal | reads `now`, or reads a temporal calculation of the same schema; a stamp does not count | `daysRemaining`, `isOverdue`, `escalationTier` | see D-2 |
| plain | neither | `deadline` (reads the `startDate` stamp) | as declared |

Temporal calculations have a shape. **Continuous** values change every day (a count of days, weeks or months, an accruing amount). **Step** values change a few times in an object's life (a boolean, an enum, a label). The shape is read from the declared property type: `boolean`, `string` with `enum`, or a string calculation whose branches are literals is a step; a number or a date is continuous. The classification lives in one class (`TemporalCalculations`, moved out of `TemporalSweep/`), shared by render, query and moments.

## D-2: read time is the truth

`RenderObject` evaluates every temporal calculation on every render, not only with `_extend=calculations`, with a payload of the object's own data. The result replaces the stored value. This is the same `VirtualCalculations` path, given the temporal subset in dependency order (a step that reads a continuous value, like `ragStatus` reading `daysRemaining`, sees the fresh value).

A temporal calculation whose inputs include `@ref` or `@aggregate` (only DSAR `escalationTier`, which reads `@ref.pack.escalationTiers`) is not evaluated at read time: resolving references per rendered object is exactly the cost being removed. Its stored value stays correct because a moment timer re-saves the object when it changes (D-4). The DSAR register gets materialised plain dates for the tier boundaries (`reminderAt`, `escalationAt`, `breachAt`, computed at save from the pack), after which `escalationTier` reads local values only.

Exports, reports and flows read objects through `ObjectService` and the same render, so they get the same value. A PHP caller that reads a raw entity (`getObject()`) gets the stored value; the inventory names the app code that does this, and those call sites move to the rendered value or evaluate at use.

Cost: evaluation is in memory, a handful of operators per calculation; the existing read-time scenario already budgets 200 ms for 50 objects.

## D-3: filter and sort in the query

A temporal calculation is not a column, so `?isOverdue=true` and `_order[daysRemaining]=asc` must be rewritten before the query is built. The translator accepts these expression shapes, which cover the filter-sort rows of the inventory:

| Expression shape | Filter becomes | Sort becomes |
|---|---|---|
| `lt/lte/gt/gte(prop d, now)` (either side, `formatDate` allowed) | `d < :now` and so on; `false` negates | `d` |
| `dateDiff(from now, to prop d, unit)` / `diffDays(prop d, now)` compared with a literal n | `d <op> :now ± n unit` | `d` (reversed for `from d, to now`) |
| `and(…)` of the above with equality on plain properties | conjunction | n/a |
| `coalesce(prop a, prop b)` as the date | `COALESCE(a, b)` | `COALESCE(a, b)` |

`:now` is bound once per request. Anything else: a calculation that has a stored value (a materialised step kept exact by moments, D-4) is filtered on the column as today; one without is refused with HTTP 400 naming the calculation, never silently ignored. Facet counts use the same predicates.

## D-4: moment timers

Amended 2 Jan 2027 after Ruben's decision of 31 Dec 2026 on ConductionNL/openregister#22330: moment timers use the existing `FlowTimer`, not a table of their own, so one timer mechanism serves both flows and temporal crossings. The separate `openregister_calculation_moments` table of the first version is dropped.

**Storage.** A moment is a row in `openregister_flow_timers` with a new purpose, `FlowTimer::PURPOSE_MOMENT = 'moment'`, next to `due` and `expiry`. Its fields:

| Field | Value |
|---|---|
| `purpose` | `moment` |
| `subject_type`, `subject_uuid` | `object` and the object's uuid |
| `node_id` | the subject of the moment: `calc:<name>` or `rule:<key>` |
| `app_id` | `openregister` |
| `fire_at` | the instant the value crosses (UTC) |
| `anchor_at`, `running_since` | the save that armed it |
| `state` | `armed`, then `fired` when a worker claims it |
| `legal_effect` | `none` |
| `calendar_slug`, `ladder_slug`, `escalation_rules`, `roll_to_working_day` | null |
| `metadata` | `{"registerId": …, "schemaId": …}` |

At most one armed moment exists per (`subject_uuid`, `node_id`): re-arming deletes the armed row for that pair and inserts the new one in one transaction. FlowTimer has no unique index on that pair, and none is added: the legal timers legitimately hold several rows per subject.

**Kept apart from the legal timers.** A moment is not a deadline, so it must not reach anything that gives a timer legal or calendar meaning:

- No ledger. Moments are written and claimed through `FlowTimerMapper` directly (`insert`, `claimFired`, `delete`), never through `FlowTimerService`, whose `arm`, `fireExpiry`, `cancel*` and `supersede` each write a `FlowTimerEvent` row. No `FlowTimerEvent` or `FlowTimerFire` row is ever written for a moment.
- No calendar. `calendar_slug` stays null and `FlowTimerFactory` is not used, so the record-type calendar fallback never applies; the crossing instant comes from the calculation search below, in plain UTC seconds. A calculation that itself counts working days does so through its own operators, not through the timer.
- No projection and no task. `FlowTimerProjection` is not called for a moment.
- Not read by the legal sweep. `FlowTimerMapper::findDueExpiries()` already filters `purpose = expiry`, and `findDueRungs()` reads `next_rung_at`, which a moment never sets. The other reads `FlowTimerService` makes (`findBySubject`, `findOpenByRun`, `findByStatePaged`, `findOpenByCalendarSlug`, `countOpenByCalendarSlug`) get `purpose <> 'moment'`, so completing or moving an object never cancels, supersedes or recalendars a moment with a ledger row. Moments are read only by two new mapper methods: `findDueMoments(now, limit)` (`purpose = moment AND state = armed AND fire_at <= now`, ordered by `fire_at`, on the existing `fire_at` index) and `findMomentsOf(subjectUuid)`.

**Arming.** After a save (the existing `CalculationOnSaveListener` pass, which already has the payload), for each materialised step temporal calculation and each `calculatedChange` rule whose `field` is temporal, find the first instant `t` in (now, now + 400 days] where the value (or the rule's `condition` and `previously` pair) differs from its value at now. The search is in memory with the evaluator's clock moved (`CalculationEvaluator` gets an injectable `EvaluationClock`; today it calls `new DateTimeImmutable('now')` in three places): step one day at a time until the value changes, then bisect inside that day to the second. That is at most about 420 evaluations, no I/O. No change within the horizon arms a re-check at the horizon. An object in a terminal lifecycle state (`LifecycleTerminals`, reused) arms nothing and its moments are deleted. Deleting an object deletes its moments. This part is unchanged from the first version: only where the instant is stored changes.

**Firing.** `CalculationMomentWorker` (`TimedJob`, 300 s, like `FlowTimerWorker`) reads `findDueMoments()` in batches of 200 and claims each row with `FlowTimerMapper::claimFired()` (the same `UPDATE … WHERE state = 'armed'` guard the legal sweep uses), so two cron runners never fire one row twice. For `calc:` it re-saves the object as the system under the `scheduled` write cause; the save re-materialises, fires `calculatedChange` rules through the normal update events and re-arms. For `rule:` on a field that is not stored, it builds the matcher context with the field's value one second before `fire_at` as the old value and at `fire_at` as the new value, dispatches through `AnnotationNotificationDispatcher`, and re-arms. The fired row is then deleted: a moment keeps no history, and the audit trail of the re-save records what changed. It raises no `FlowTimerFiredEvent`, so flow listeners never see a moment.

**Volume.** One armed row per object per temporal subject, replaced on every save and deleted on firing, so the table grows with open objects, not with time. Legal timers are unaffected apart from the `purpose <> 'moment'` predicate on their reads.

**Existing objects.** A one-off `QueuedJob` scheduled by the repair step pages through the schemas with temporal calculations or rules (the old sweep's page reader, kept for this) and arms each non-terminal object. It reads raw rows, resolves no references, and runs once.

## D-5: stamps

A stamp is evaluated only on the save that makes its transition and is never touched afterwards (already true: `coalesce(<self>, now)` returns the stored value). It is excluded from the temporal class so it is not overridden at read time. `breachedAt` is a stamp whose transition is the clock: the moment timer on `escalationTier` re-saves the case at the breach, and that save stamps it, exactly once.

## D-6: no audit rows for system reads

`ReferenceResolver::resolveRelatedObject()` and the lookup branch pass `ObjectFindOptions(audit: false)`; `AggregateReferenceResolver` likewise. Rematerialising and moment firing read their subject unaudited. This is the existing per-call opt-out that `audit-trail-immutable` already allows ("a caller that loads an object as part of another operation MUST be able to skip the entry"); the change makes it a requirement for calculations. User-facing reads are unchanged.

## D-7: removal

Order: D-6 first (it removes the audit volume even while the sweep still runs), then D-1/D-2/D-3, then D-4 with the app conversions, then removal. Removal deletes the job class, the sweep service and `TemporalSweep/*` except the page reader and `LifecycleTerminals`, drops the job from `appinfo/info.xml`, and adds a repair step that calls `IJobList::remove(TemporalCalculationSweepJob::class)`, deletes the three app config keys and queues the arming job. Stored values are not dropped: dropping a column is a schema change per app, and the read-time value already wins.

## Risks

- A PHP caller that reads a stored continuous value gets yesterday's number once the sweep is gone. Mitigation: the inventory names every such caller; each moves in its app story before the sweep is removed.
- A filter on a temporal calculation the translator cannot express now fails loudly (400) instead of quietly filtering a stale column. Only the 8 filter-sort rows are affected, and all 8 have a translatable shape or a moment-kept column.
- Moment search assumes a calculation's value changes at most a few times a day; a step calculation that flips more often than that is still correct at read time, and its stored value lags at most one worker interval.
