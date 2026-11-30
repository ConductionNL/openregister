# integration-time-tracker

## ADDED Requirements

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

#### Scenario: A task is created under the client's project
- **GIVEN** an object named `Zaak 12` with a linked client of `anna` and no linked task
- **WHEN** `anna` posts a capture
- **THEN** a task `Zaak 12` is created under `anna`'s project `Pipelinq` of that client, created first when missing
- **AND** that task is linked to the object and carries the entry

#### Scenario: Nowhere to book
- **GIVEN** an object with no linked task or client of the caller
- **WHEN** the caller posts a capture
- **THEN** the answer is 409 and nothing is written

#### Scenario: A resend is answered once
- **GIVEN** a capture was posted with `Idempotency-Key: offline-7`
- **WHEN** the same capture is posted again with the same key
- **THEN** the answer is the first link with `Idempotent-Replayed: true` and no second entry exists
