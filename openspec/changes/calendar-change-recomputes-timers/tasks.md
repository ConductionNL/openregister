# Tasks: calendar-change-recomputes-timers

## 1. Data

- [x] 1.1a 🔑 **MEASURED, NOT BUILT: the column is already there.**
      `FlowTimer` carries `organisation` and `calendarSlug` today, both filled
      at arm time, so the migration this task asks for is half unnecessary.
      Worth stating rather than silently skipping.
- [x] 1.1b The index the two reads need.
  - 🔑 THE TASK ASKED FOR TWO; THE SOURCE NEEDS ONE, AND SAYING SO IS THE POINT.
    `FlowTimerMapper` has exactly two calendar reads,
    `findOpenByCalendarSlug()` and `countOpenByCalendarSlug()`, and BOTH filter
    on the same pair, `calendar_slug` and `state`. One composite index serves
    both. The second index was to be on `organisation`, and NO query filters on
    it: `grep -n "eq('organisation'" lib/Db/FlowTimerMapper.php` returns
    nothing. That index would have cost a write on every timer armed and been
    read by nobody.
  - `calendar_slug` LEADS, because it is the selective half: one calendar out of
    many, against a `state` that is two values. The existing
    `or_flowtimer_due_idx` on `(state, fire_at)` does not serve these reads for
    exactly that reason.
  - 🔴 IT CHANGES THE COST, NOT THE ANSWER. Without it the job paged the open
    timers by id, which is an index read with a resumable cursor over a small
    set, not a scan of every timer ever armed. A speed-up on a correct job, and
    it must not be written up as a fix for a wrong one.
  - VERIFIED AGAINST THE LIVE POSTGRES, not just `php -l`: the table carries the
    five existing indexes and no calendar one, and the index statement was
    created and dropped on the real table, which is what proves the column names
    (`calendar_slug`, not `calendarSlug`). NOT measured as a speed-up: that
    instance holds two timers, where any plan test would be theatre.
- [x] 1.2a `supersede()` already takes a free-text reason and already writes
      it to the ledger event, so `CalendarRecompute::REASON` is the constant
      and no engine change was needed. The actor is a named machine identity,
      not the administrator who pressed Save: the edit and the supersession are
      different acts, and attributing thousands of them to one person reads as
      though they moved each deadline by hand.
- [x] 1.2b The calendar VERSION inside the ledger event. The reason string
      carries `calendar-changed`; threading the version through
      `FlowTimerService::record()` means widening that signature, which touches
      every other supersession reason.
      > 2026-11-24: built WITHOUT widening `record()`. `CalendarBatch::reason()`
      > is `calendar-changed: <slug> version <version>`, `CalendarRecompute`
      > hands it to the supersede action, and the job passes it to
      > `FlowTimerService::supersede()` as the `TimerChange` reason, so the
      > ledger row names the calendar version. The reason still starts with
      > `calendar-changed` (ledger column is 1024 long).
      > (`CalendarRecomputeTest::testTheSupersedeReasonCarriesTheCalendarVersion`,
      > `testTheBatchReasonDiffersPerVersion`,
      > `RecomputeTimersForCalendarJobTest::testTheOpenTimersAreSupersededAndTheVersionMarked`)

## 2. Observation and job

- [x] 2.1 On `ObjectUpdatedEvent`, not `ObjectUpdatingEvent`: nothing should
      be recomputed against a calendar whose save might still be refused. A
      calendar with no slug, or no version, queues NOTHING and says so — a job
      that cannot be deduplicated would walk every open timer on every save of
      an unchanged calendar, which is the shape of a job somebody switches off
      six months later.
- [x] 2.2 The three dependency sets are ASKED, not re-derived:
      `CalendarDependency` puts the question to
      `WorkingCalendarService::resolve()`, the same method that armed the
      timers, because two implementations of "which calendar does this timer
      use" is how a recompute silently skips the timers it exists for. Batches
      of 500 through a generator with an id cursor, so a hundred thousand
      timers never exist in memory at once. Idempotency on (slug, version) —
      keyed on the slug alone, a second edit of the day would be a no-op.
      Counts logged: examined, moved, unchanged, deferred, unresolvable.
- [x] 2.3 Registered.

## 3. Tests

- [x] 3.1a 11 tests: both spec scenarios against the SHIPPED `nl-national`
      descriptor plus one exception, the unchanged-calendar control, a timer on
      another calendar, the inherited default, idempotency, a LATER version
      still running, the suspended timer deferred rather than superseded, the
      unresolvable calendar counted rather than skipped, one failing timer not
      abandoning the batch, and the projection being the engine's own formula.
      Two mutation checks.
- [x] 3.1b Fired rungs not repeated, and resume after a killed pass: both are (live pass, decision 139)
      properties of `FlowTimerService::supersede()` and of the job's cursor
      against a real database, so they want the live-DB suite rather than a
      double.
  - or-12, 5 Dec: `tests/Integration/Flow/CalendarRecomputeLiveTest.php`, run on Nextcloud 34 + PostgreSQL 16.16 against the real timer tables: 2 tests, 27 assertions, OK (twice; it removes its timers, fires, ledger rows and the done mark). (1) A timer on `nl-national` whose `nl-termijn-default` rungs already fired, with its stored moment one day off the projection (what an older calendar leaves behind): the job supersedes it once, the successor carries the projected moment and the fired rungs as inherited rows, `fireRungs()` on the successor fires nothing now or an hour later, the ledger reason is `calendar-changed: nl-national version <v>` and the pass is marked done. (2) Three such timers; the job's recompute reaches the first and stops without the mark (the killed pass); the job then runs: every original has exactly one successor, none superseded twice, mark written.
  - mutation checks: dropping the fire inheritance in `reanchor()` fails (1); making `CalendarRecompute` supersede a timer whose moment already matches fails (2).
- [x] 3.2 `tests/e2e/ci/calendar-recompute.spec.ts`: add an exception on the admin page, run the job, read the superseded timer's history. (live pass, decision 139)
  - or-12, 5 Dec: written and run on Nextcloud 34 + PostgreSQL 16.16 (OpenRegister main + this branch, built frontend): 1 passed, three runs. A flow task with a 10-working-day term runs on a per-run calendar; the administrator adds a closure day inside the term on Administration > OpenRegister > Flows and saves; the spec runs the queued RecomputeTimersForCalendarJob through occ and the task's due date moves exactly one working day (2026-12-19 to 2026-12-22 in the probe). No API reads a timer's ledger, so the spec reads the task's due date (the successor's projection); the ledger and the superseded timer are asserted in 3.1b's live test.
  - 🔴 FOUND AND FIXED ON THE WAY: no calendar edit ever queued the recompute. `WorkingCalendarChangedListener` matched the stored schema reference against the slug `working-calendar`, but a stored object names its schema by id, so the match never held and the job only ever ran as the argument-less instance `info.xml` registers ("queued without a slug and a version"). The listener now asks `WorkingCalendarWriteGuard::isWorkingCalendar()`, which resolves the schema and compares its slug. With the fix reverted the spec fails at "saving the calendar queued a recompute naming it"; with it, it passes. Unit: `WorkingCalendarChangedListenerGoldenTest` now feeds a schema id (8 tests OK).
