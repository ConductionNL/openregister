---
status: done
---

# integration-time-tracker Specification

## Purpose
Links time-tracking entries to OpenRegister objects via a configurable Nextcloud backend app (default `timemanager`), storing a denormalized per-object hour total that dashboards read in a single row instead of aggregating entries at render time. Renders across the standard widget surfaces (with a per-user/week breakdown on the detail page) and an hours chip for `time-tracker` reference properties, with an `occ openregister:time:reconcile` command to recalculate totals from source entries. The backend app's ACLs govern visibility.
## Requirements
### Requirement: Time Provider Registration

The system SHALL register `TimeProvider` with id='time-tracker', group='workflow', requiredApp=(configurable), storage='link-table'.

#### Scenario: Provider registered

- **WHEN** the integration registry is built
- **THEN** the system MUST register `TimeProvider` with id='time-tracker', group='workflow', requiredApp=(configurable), storage='link-table'
- @e2e exclude integration registry wiring with no screen of its own; asserted by IntegrationWiringTest (TimeProvider built last) and IntegrationRegistrarTest; group asserted in LeafProvidersMetadataTest

### Requirement: Configurable Backend

Admin setting `time-tracker.backend` SHALL select which NC time-tracking app provides the underlying storage (default `timemanager`).

#### Scenario: Backend selected by admin setting

- **WHEN** the admin setting `time-tracker.backend` is set
- **THEN** the system MUST use the selected NC time-tracking app for underlying storage (default `timemanager`)
- @e2e exclude an app-config key read by the provider, no screen; asserted by TimeProviderHealthTest::testAnInstalledBackendIsOk and TimeProviderHealthTest::testAMissingBackendIsUnavailableAndNamed

### Requirement: Denormalized Object Total

Link table SHALL store per-object hour total updated on entry write. Dashboard rendering SHALL use this total rather than aggregating entries.

#### Scenario: Dashboard total fetched as single row

- **GIVEN** an object with 120 time entries totalling 47h 30m
- **WHEN** `CnTimeCard` renders with `surface='user-dashboard'`
- **THEN** the card MUST fetch ONE row with the total
- **AND** MUST NOT aggregate individual entries at render time
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); the denormalised total is asserted by TimeTrackerLinkMapperFindByEntryGoldenTest and TimeTrackerLinkAndSyncRecordQueriesTest; gap: no test renders CnTimeCard on the dashboard

### Requirement: Reconcile Command

`occ openregister:time:reconcile` SHALL recalculate totals from source entries.

#### Scenario: Reconcile recalculates totals

- **WHEN** `occ openregister:time:reconcile` is run
- **THEN** the system MUST recalculate per-object totals from source entries
- @e2e exclude an occ command with no screen; asserted by TimeReconcileCommandTest::testAllLinkRowsAreReconciled and TimeReconcileCommandTest::testOneObjectAsADryRun

### Requirement: Widget Surfaces

The system SHALL render the standard four surfaces; the detail-page SHALL show a per-user/week breakdown.

#### Scenario: Surfaces rendered

- **WHEN** the Time Tracker integration renders
- **THEN** the system MUST provide the standard four surfaces, with the detail-page showing a per-user/week breakdown
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); gap: no test renders the four surfaces or the per-user/week breakdown

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'time-tracker'` SHALL render hours chip.

#### Scenario: Reference property renders hours chip

- **WHEN** a property with `referenceType: 'time-tracker'` is rendered
- **THEN** the system MUST render the hours chip
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); gap: no test renders the hours chip

### Requirement: Permission Inheritance

The system SHALL expose `requiresPermission() === null`; backend app ACLs govern.

#### Scenario: Permission inherited from backend

- **WHEN** `requiresPermission()` is evaluated for the Time Tracker provider
- **THEN** it MUST return `null` so that the backend app ACLs govern
- @e2e exclude a provider method with no screen; asserted by LeafProvidersMetadataTest (requiresPermission() null for the leaf providers)

### Requirement: Captured time is booked onto the object's task

OpenRegister SHALL answer `POST /api/objects/{register}/{schema}/{id}/time-tracker/time` with body
`{start, durationMinutes, note?, project?, idempotencyKey?}` by writing one TimeManager time entry for
the caller and linking it to the object. `start` MUST be an ISO 8601 date-time and is stored in UTC.
`durationMinutes` MUST be a whole number from 1 to 1440. The entry's end MUST be the start plus the
duration. Anything else MUST answer 400 and write nothing.

The entry MUST be booked on the first task linked to the object that belongs to the caller and is not
deleted. When there is none, OpenRegister MUST create a task named after the object (its name, else its
uuid) under the caller's project named `project` (default `Pipelinq`) of the first client linked to the
object that belongs to the caller. It MUST create that project when it does not exist, and it MUST link
the new task to the object. An object with neither such a task nor such a client MUST answer 409 and
write nothing. All writes of one capture MUST commit together or not at all.

Every row MUST be written the way TimeManager writes its own: the caller as `user_id`, a new uuid,
`created` and `changed` as `Y-m-d H:i:s` in UTC, the uuid of a new commit row, and `status` ''
(TimeManager lists rows by `status != 'deleted'`, which a NULL status never passes). A new project or task
MUST be `billable`, as TimeManager's own inserts are. An idempotency lock MUST fit Nextcloud's database
locking column (64 characters), so a key works on an instance without a locking cache. The time entry's link
MUST carry the duration in minutes and the start, and MUST NOT carry the task id, so unlinking the task
leaves it.

An idempotency key MAY come as the `Idempotency-Key` header or as `idempotencyKey`. A repeated key with
the same capture MUST answer 201 with the first link and `Idempotent-Replayed: true` and write nothing. A
repeated key with another capture MUST answer 409.

Without TimeManager the route MUST answer 501. Without a session it MUST answer 401. For an object the
caller cannot read it MUST answer 404.

#### Scenario: Time lands on the object's task
- **GIVEN** an object with a linked TimeManager task of user `anna`
- **WHEN** `anna` posts `{"start": "2026-11-29T10:15:00+01:00", "durationMinutes": 45, "note": "Intake call"}`
- **THEN** a time entry from `2026-11-29 09:15:00` to `2026-11-29 10:00:00` UTC with note `Intake call` is written on that task
- **AND** the answer is 201 with a `time` link to the object carrying duration 45
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); REST capture (POST .../time-tracker/time) asserted by TimeEntryCaptureServiceTest::testTimeIsBookedOnTheObjectsLiveTaskAndLinked, CapturedTimeTest::testFieldsBecomeAUtcStartADurationAndANote and newman openregister-time-capture

#### Scenario: A task is created under the client's project
- **GIVEN** an object named `Zaak 12` with a linked client of `anna` and no linked task
- **WHEN** `anna` posts a capture
- **THEN** a task `Zaak 12` is created under `anna`'s project `Pipelinq` of that client, created first when missing
- **AND** that task is linked to the object and carries the entry
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); asserted by TimeEntryCaptureServiceTest::testWithoutATaskOneIsCreatedUnderTheClientsExistingProjectAndLinked, TimeEntryCaptureServiceTest::testAMissingProjectIsCreatedUnderTheClient and newman openregister-time-capture 'capture: task created and linked'

#### Scenario: Nowhere to book
- **GIVEN** an object with no linked task or client of the caller
- **WHEN** the caller posts a capture
- **THEN** the answer is 409 and nothing is written
- @e2e exclude a REST refusal with no screen; asserted by TimeEntryCaptureServiceTest::testAnObjectWithNoUsableTaskOrClientIsRefusedAndNothingIsKept and newman openregister-time-capture 'no task or client: 409'

#### Scenario: A resend is answered once
- **GIVEN** a capture was posted with `Idempotency-Key: offline-7`
- **WHEN** the same capture is posted again with the same key
- **THEN** the answer is the first link with `Idempotent-Replayed: true` and no second entry exists
- @e2e exclude needs the TimeManager app, which the test stack does not install (the time-capture Newman collection checks 'TimeManager present?' first); REST idempotency asserted by newman openregister-time-capture 'same key and body: replayed' and 'same key, other body: 409'; gap: no PHPUnit test of the replay
