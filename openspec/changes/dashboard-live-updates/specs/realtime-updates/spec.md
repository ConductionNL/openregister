## ADDED Requirements

### Requirement: The dashboard MUST consume live update events for its sidebar-scoped register+schema

The dashboard page MUST, while scoped to a register+schema via the sidebar
filter, hold a live collection subscription
(`or-collection-{register-slug}-{schema-slug}`) through the shared
`@conduction/nextcloud-vue` live-updates layer, and MUST treat received
events as refetch hints for its object-CRUD-derived widgets — refetching
through the existing dashboard store actions and NEVER applying event
payloads as data.

- The subscription MUST re-scope when the sidebar filter changes and MUST be
  released on unmount; an in-flight subscribe MUST be deduplicated per scope
  and a resolution landing after a release MUST be unsubscribed instead of
  leaked (same guard set as the object list view).
- Refetches MUST be coalesced with a trailing debounce so a bulk-import event
  burst results in a single refetch after the burst settles.
- Widgets whose data is NOT signalled by the push event dialect
  (register/schema CRUD counts, search-trail activity) and the unscoped
  ("all registers") dashboard MUST keep their existing manual/one-shot
  refresh behaviour — no wildcard or register-level event key exists.
- A failed subscription attempt MUST NOT break the dashboard — it degrades to
  the pre-existing manual-refresh behaviour with a console warning.

#### Scenario: Scoped dashboard refreshes when another session changes the collection
- **WHEN** the dashboard is scoped to register `zaken` / schema `meldingen` and another session creates or deletes a `meldingen` object
- **THEN** the client receives the `or-collection-zaken-meldingen` event and, after the trailing debounce, refetches the register totals, the objects-by-* chart data, and the audit-trail statistics, so the Objects KPI, Events KPI, charts, and sidebar totals reflect the change without a manual refresh

#### Scenario: Bulk import burst coalesces into one refetch
- **WHEN** a bulk import flushes a burst of collection events for the subscribed scope
- **THEN** the dashboard performs a single refetch of its widget data after the burst settles instead of one refetch per event

#### Scenario: Subscription follows the sidebar scope
- **WHEN** the user switches the sidebar filter to a different register/schema, clears it, or leaves the dashboard
- **THEN** the previous subscription is released (and any pending debounced refetch cancelled) before a new one is established for the new scope, and no subscription is held while the dashboard is unscoped

#### Scenario: Unscoped dashboard keeps one-shot behaviour
- **WHEN** the dashboard shows the default "all registers" view (no register+schema selected)
- **THEN** no live subscription is held and the widgets refresh only via mount fetches or the manual refresh action

@e2e exclude Live-updates transport requires a notify_push-enabled instance and a second mutating session; covered by nc-vue unit tests on the shared plugin and manual verification.

### Requirement: A collection hint without reader groups MUST reach the users who can be connected

An object whose schema names no reader groups (no read rule, or a read set that
admits every user) resolves an empty reader list. On a create or a delete of
such an object the system MUST send the `or-collection-{register-slug}-{schema-slug}`
hint to each recently active user (a session token used within the last day, at
most 2000 users), one `notify_custom` message per user, because notify_push
refuses a message without a `user`. The hint body MUST be exactly
`{action, register, schema}`: it names the collection, never the object, so a
client that may not read the object learns nothing it could not list itself. The
per-object channel MUST NOT be sent for such an object. An empty reader list
that is not open (the schema cannot be found, or its authorization cannot be
resolved) MUST stay silent (fail-closed).

#### Scenario: An open schema's create reaches the active users as a hint
- **GIVEN** schema `meldingen` in register `zaken` has no read rule
- **AND** users `alice` and `bob` used a session within the last day
- **WHEN** another session creates a melding
- **THEN** `alice` and `bob` each receive `or-collection-zaken-meldingen` with body `{action: "create", register: "zaken", schema: "meldingen"}`
- **AND** no `or-object-{uuid}` message is sent

#### Scenario: An unresolvable authorization stays silent
- **GIVEN** the schema's authorization cannot be resolved
- **WHEN** an object is created
- **THEN** no push is sent

### Requirement: A soft delete MUST push as a delete

A soft delete is stored as an update that sets `deleted`. The system MUST push it
as a `delete` on the object and the collection channel, and a restore (an update
that clears `deleted`) as a `create`, so a list or a scoped dashboard follows the
default delete.

#### Scenario: A soft delete leaves the collection
- **GIVEN** a scoped dashboard holds the `or-collection-zaken-meldingen` subscription
- **WHEN** another session deletes a melding (soft delete)
- **THEN** the subscribers receive the collection hint with action `delete`
- **AND** the dashboard's Objects card drops by one without a reload

## MODIFIED Requirements

### Requirement: The system MUST support a batch-mode flag to suppress per-object pushes during bulk import

Callers running bulk import operations MUST suppress per-object push delivery by
setting batch mode. On import completion — including the failure path, since
partial saves may already have happened — the import caller MUST flush the
accumulated collection events: a single `or-collection-{register-slug}-{schema-slug}`
event per affected `(register, schema)` pair, deduplicated across all saved objects.

The batch flush is a collection hint: its payload contains only the register
slug, the schema slug, and the action `batch`, never object data. notify_push
refuses a custom message without a `user`, so the hint is sent once to each
recently active user (a session token used within the last day, at most 2000
users), each message carrying that user's id. Authorization is enforced at
refetch time: clients receiving the event re-query the RBAC-filtered REST API,
so subscribers without access simply get an empty page.

The flush MUST soft-fail when notify_push is not installed: no events are
accumulated in that case (the listener never reaches its accumulator), so the
flush is a silent no-op without touching the container; a queue-resolution
failure with pending events logs at most one DEBUG entry and MUST NOT interrupt
the import.

#### Scenario: Bulk import with batch mode

- **GIVEN** batch mode is enabled via `NotifyPushListener::setBatchMode(true)`
- **WHEN** 500 objects in schema `meldingen` (register `zaken`) are saved in a loop
- **THEN** `IQueue::push()` MUST NOT be called during the loop
- **WHEN** `NotifyPushListener::flushBatch($queue)` is called
- **AND** users `alice` and `bob` used a session within the last day
- **THEN** `IQueue::push('notify_custom', ...)` MUST be called once for `alice`
  and once for `bob` with message `or-collection-zaken-meldingen`
- **AND** each push payload MUST carry that user's id as `user`
- **AND** the payload body MUST be exactly `{action: "batch", register: "zaken", schema: "meldingen"}`
- **AND** per-object `or-object-{uuid}` events MUST NOT be emitted for any of the 500 objects

#### Scenario: Import service flushes on completion

- **GIVEN** `ImportService` runs a bulk save (`processSpreadsheetBatch` or `processCsvSheet`)
- **WHEN** the save completes (normally or by throwing)
- **THEN** the `finally` block MUST call the flush BEFORE `setBatchMode(false)`
  (disabling batch mode clears the accumulator)
- **AND** one collection event per affected `(register, schema)` pair MUST be pushed
- **AND** subsequent single-object saves in the same request MUST emit per-object
  events again (batch mode is off)

#### Scenario: Collection hint derived from the save result, not from lifecycle events

- **GIVEN** a default import (`events=false` throughout the import call chain,
  as sent by the UI and `RegistersController`), so `NotifyPushListener::handle()`
  never fires during the bulk save
- **WHEN** the bulk save returns with a non-empty `saved` or `updated` set
- **THEN** the import MUST queue the `(register-slug, schema-slug)` pair
  directly from its own register/schema entities
  (`NotifyPushListener::addBatchedCollection()`), independent of event dispatch
- **AND** when the bulk save throws (partial saves may have landed), the pair
  MUST be queued conservatively
- **AND** when every row is `unchanged` (smart dedup skipped all writes), NO
  collection event MUST be emitted
- **AND** when lifecycle events ARE enabled, listener accumulation and the
  result-derived hint MUST collapse onto the same accumulator key (no double
  emit)

#### Scenario: Flush soft-fails without notify_push

- **GIVEN** notify_push is not installed (`IQueue` not resolvable)
- **WHEN** a bulk import completes
- **THEN** the flush MUST be a silent no-op (nothing was accumulated, so the
  container is not even queried)
- **AND** a queue-resolution failure with pending events MUST log at most one
  DEBUG entry (never WARNING or ERROR)
- **AND** the import result MUST be unaffected

#### Scenario: Import without batch mode causes write amplification (anti-pattern)

- **GIVEN** batch mode is NOT enabled
- **WHEN** 500 objects in schema `meldingen` are saved in a loop
- **THEN** `IQueue::push()` MUST be called up to `500 × N_readers` times
- **AND** this MUST be documented as the rationale for batch mode
