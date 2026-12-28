---
status: done
---

# Object Interactions

## Purpose


OpenRegister objects require rich interaction capabilities — notes, tasks, file attachments, tags, and audit trails — that allow users to collaborate on and track the lifecycle of register data. Rather than building custom interaction systems, this spec defines a convenience API layer that wraps Nextcloud's native subsystems (CalDAV for tasks, ICommentsManager for notes, IRootFolder for files, Nextcloud tags) and links them to OpenRegister objects via standardized properties. Any consuming app (Procest, Pipelinq, OpenCatalogi, ZaakAfhandelApp) can use these unified sub-resource endpoints without knowledge of the underlying Nextcloud internals.

**Standards**: RFC 5545 (iCalendar/VTODO), RFC 9253 (iCalendar LINK property), Nextcloud Comments API, Nextcloud Activity API, CloudEvents v1.0
**Cross-references**: [audit-trail-immutable](../audit-trail-immutable/spec.md), [event-driven-architecture](../event-driven-architecture/spec.md), [notificatie-engine](../notificatie-engine/spec.md)

**OpenSpec changes**
- `fix-object-files-listing-lock-and-limit` (active) — makes the object files listing endpoint resilient to Nextcloud file locks, raises the `_limit` ceiling from 100 to 1000, replaces the `getContent()` ownership probe with `isReadable()`, and adds `locked`/`lock` metadata to each file entry.

## Requirements

### Requirement: Notes on Objects via ICommentsManager

The system SHALL provide a `NoteService` that wraps Nextcloud's `OCP\Comments\ICommentsManager` for creating, listing, and deleting notes (comments) on OpenRegister objects. Notes MUST be stored using `objectType: "openregister"` and `objectId: {uuid}`. The service MUST resolve actor display names via `OCP\IUserManager` and indicate whether the current user authored each note.

#### Scenario: Create a note on an object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an authenticated user `behandelaar-1` and an OpenRegister object with UUID `abc-123`
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/notes` with body `{"message": "Applicant called, will send documents tomorrow"}`
- **THEN** a comment MUST be created via `ICommentsManager::create()` with `actorType: "users"`, `actorId: "behandelaar-1"`, `objectType: "openregister"`, `objectId: "abc-123"`
- **AND** the response MUST return HTTP 201 with the note as JSON including `id`, `message`, `actorId`, `actorDisplayName`, `createdAt`, and `isCurrentUser: true`

#### Scenario: List notes with pagination
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** 15 notes exist on object `abc-123`
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/notes?limit=10&offset=0`
- **THEN** the response MUST return a JSON object with `results` (array of 10 note objects) and `total` (10, the count of returned results)
- **AND** each note MUST include: `id`, `message`, `actorType`, `actorId`, `actorDisplayName`, `createdAt`, `isCurrentUser`
- **AND** notes MUST be ordered newest-first (as returned by `ICommentsManager::getForObject()`)

#### Scenario: Delete a note
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a note with ID 42 exists on object `abc-123`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/abc-123/notes/42`
- **THEN** the note MUST be removed via `ICommentsManager::delete()`
- **AND** the response MUST return HTTP 200 with `{"success": true}`

#### Scenario: Create note on non-existent object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** no object exists with the specified register/schema/id
- **WHEN** a POST request is sent to create a note
- **THEN** the API MUST return HTTP 404 with `{"error": "Object not found"}`

#### Scenario: Create note with empty message
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an authenticated user and a valid object
- **WHEN** a POST request is sent with `{"message": ""}`
- **THEN** the API MUST return HTTP 400 with `{"error": "Note message is required"}`

### Requirement: Register OpenRegister as Comments Entity Type

The system SHALL register `"openregister"` as a valid entity type with Nextcloud's Comments system via a `CommentsEntityListener` that handles `OCP\Comments\CommentsEntityEvent`. The validation closure MUST verify that the given object UUID exists in the database using `MagicMapper::find()`.

#### Scenario: Entity type registration on app load
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the OpenRegister app is loaded and Nextcloud dispatches `CommentsEntityEvent`
- **WHEN** the `CommentsEntityListener` handles the event
- **THEN** it MUST call `$event->addEntityCollection('openregister', $validationClosure)`
- **AND** the validation closure MUST return `true` for existing object UUIDs and `false` for non-existent ones

#### Scenario: Comment on non-existent object rejected by Nextcloud
@e2e exclude Nextcloud's comments validation closure on a crafted comment for a nonexistent object; no page creates one
- **GIVEN** a direct attempt to create a comment with `objectType: "openregister"` and `objectId: "nonexistent-uuid"`
- **WHEN** Nextcloud's comment system validates the entity
- **THEN** the validation closure MUST return `false`
- **AND** the comment creation MUST be rejected by Nextcloud

#### Scenario: Listener registered in Application.php
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the OpenRegister `Application` class
- **THEN** `CommentsEntityListener` MUST be registered as a listener for `CommentsEntityEvent` in `ListenerRegistrar::register()`

### Requirement: Tasks on Objects via CalDAV VTODO

The system SHALL provide a `TaskService` that creates, reads, updates, and deletes CalDAV VTODO items linked to OpenRegister objects. Each VTODO MUST include `X-OPENREGISTER-REGISTER`, `X-OPENREGISTER-SCHEMA`, and `X-OPENREGISTER-OBJECT` custom properties, plus an RFC 9253 LINK property pointing back to the object API endpoint. Tasks MUST be stored in a VTODO-supporting calendar via `OCA\DAV\CalDAV\CalDavBackend`.

VTODOs SHALL fall into two classes, distinguished by whether they carry an
ENGINE TASK identity property:

- **Standalone VTODOs** carry no engine task identity. They are user-created
  tasks on an object, the VTODO is their store, and every behaviour in this
  requirement applies to them unchanged.
- **Projected VTODOs** carry an engine task identity. For these the VTODO is
  NOT the store: the engine task record is, and `TaskService` acts as the
  PROJECTION WRITER. Their lifecycle, assignee and outcome are governed by
  `flow-task-projections`, not by this capability.

`TaskService` SHALL refuse to create a projected VTODO through the
object sub-resource endpoints. A projected VTODO is created only by the
projection, so that a VTODO carrying an engine task identity always
corresponds to a task the engine authorized into existence.

Deleting a projected VTODO through this capability's endpoints SHALL NOT
delete the engine task. The projection SHALL be restored on the next
reconciliation, because a task is not cancelled by removing the reminder of
it.

The assignee of a task SHALL NOT be encoded in, or recovered from, the
VTODO `DESCRIPTION`. Any assignee carried on a VTODO SHALL be a
machine-readable identity resolvable to a Nextcloud account.

#### Scenario: Create a task linked to an object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an OpenRegister object with UUID `abc-123` in register 5, schema 12
- **WHEN** a POST request is sent to `/api/objects/5/12/abc-123/tasks` with body `{"summary": "Review documents", "due": "2026-03-01T17:00:00Z", "priority": 1}`
- **THEN** a VTODO MUST be created in a VTODO-supporting calendar with:
  - `X-OPENREGISTER-REGISTER:5`
  - `X-OPENREGISTER-SCHEMA:12`
  - `X-OPENREGISTER-OBJECT:abc-123`
  - `LINK;LINKREL="related";VALUE=URI:/apps/openregister/api/objects/5/12/abc-123`
  - `STATUS:NEEDS-ACTION`, `PRIORITY:1`, `SUMMARY:Review documents`, `DUE:20260301T170000Z`
- **AND** the VTODO MUST carry no engine task identity property
- **AND** the response MUST return HTTP 201 with the task as JSON including `id`, `uid`, `calendarId`, `summary`, `description`, `status`, `priority`, `due`, `completed`, `created`, `objectUuid`, `registerId`, `schemaId`

#### Scenario: List tasks for an object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** 3 VTODOs exist with `X-OPENREGISTER-OBJECT:abc-123`
- **WHEN** a GET request is sent to `/api/objects/5/12/abc-123/tasks`
- **THEN** the response MUST return `{"results": [...], "total": 3}` with all 3 tasks
- **AND** each task MUST include: `id` (URI), `uid`, `calendarId`, `summary`, `description`, `status`, `priority`, `due`, `completed`, `created`, `objectUuid`, `registerId`, `schemaId`

#### Scenario: Update task status to completed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a standalone VTODO linked to object `abc-123` with status `NEEDS-ACTION`
- **WHEN** a PUT request is sent with `{"status": "completed"}`
- **THEN** the VTODO STATUS MUST be set to `COMPLETED`
- **AND** the `COMPLETED` timestamp MUST be set to the current UTC time
- **AND** the `X-OPENREGISTER-*` properties MUST remain unchanged
- **AND** the response MUST return the updated task as JSON

#### Scenario: Delete a task
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a standalone VTODO linked to object `abc-123`
- **WHEN** a DELETE request is sent to `/api/objects/5/12/abc-123/tasks/{taskId}`
- **THEN** the VTODO MUST be removed from the calendar via `CalDavBackend::deleteCalendarObject()`
- **AND** the response MUST return `{"success": true}`

#### Scenario: Task summary is required
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a POST request to create a task with empty summary
- **WHEN** the controller validates the request
- **THEN** the API MUST return HTTP 400 with `{"error": "Task summary is required"}`

#### Scenario: An engine task cannot be forged through this endpoint
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a POST request to `/api/objects/5/12/abc-123/tasks` whose payload attempts to set an engine task identity
- **WHEN** the request is processed
- **THEN** it MUST be refused
- **AND** no VTODO carrying an engine task identity MUST be created

#### Scenario: Deleting a projected VTODO does not cancel the task
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a projected VTODO for an engine task in a non-terminal state
- **WHEN** it is deleted through this capability's endpoint
- **THEN** the engine task MUST remain in its current state
- **AND** the projection MUST be restored on the next reconciliation

### Requirement: The session user updates one of their own tasks by uid

The `nc-task` virtual schema is a read-only projection of the session user's CalDAV VTODOs (ADR-103), so a
generic object PATCH on it is refused. A widget that lets the user tick a task off (or undo the tick) writes on
`PATCH /api/tasks/{uid}` instead. The system MUST look the uid up only in the VTODO calendars of the session user's
calendar home, MUST write only to a calendar the user owns or holds a read-write share on (the CalDAV backend write
passes no Sabre ACL, so a read-only share MUST be refused, not written), MUST accept only the task fields `summary`, `description`, `priority`, `due` and `status`, and MUST apply the change
through the same task update as the object-linked endpoint, so a projected engine task is still handed to the
write-back gate. Completing sets `COMPLETED`; reopening removes it.

#### Scenario: Tick a task off from the dashboard
@e2e exclude an HTTP contract with no screen of its own here; the dashboard row that calls it is covered by Launchpad's widget tests
- **GIVEN** the session user has a VTODO with uid `abc` and STATUS NEEDS-ACTION
- **WHEN** they send `PATCH /api/tasks/abc` with `{"status": "completed"}`
- **THEN** the VTODO MUST be stored with STATUS COMPLETED and a COMPLETED timestamp
- **AND** the response MUST be the updated task

#### Scenario: Undo the tick
@e2e exclude an HTTP contract with no screen of its own here
- **GIVEN** the session user's VTODO `abc` is COMPLETED
- **WHEN** they send `PATCH /api/tasks/abc` with `{"status": "needs-action"}`
- **THEN** the VTODO MUST be stored with STATUS NEEDS-ACTION and without COMPLETED

#### Scenario: Another user's task is not found
@e2e exclude an HTTP contract with no screen of its own here
- **GIVEN** uid `xyz` belongs to a VTODO in another user's calendar
- **WHEN** the session user sends `PATCH /api/tasks/xyz`
- **THEN** the system MUST answer 404 and write nothing

#### Scenario: A task in a read-write share is written
@e2e exclude an HTTP contract with no screen of its own here
- **GIVEN** a colleague shared a task list with the session user with write access, holding VTODO `abc`
- **WHEN** the session user sends `PATCH /api/tasks/abc` with `{"status": "completed"}`
- **THEN** the VTODO MUST be stored with STATUS COMPLETED

#### Scenario: A task only in a read-only share answers 403
@e2e exclude an HTTP contract with no screen of its own here
- **GIVEN** a colleague shared a task list with the session user read-only, holding VTODO `abc`, and the user has no
  writable copy of `abc`
- **WHEN** the session user sends `PATCH /api/tasks/abc` with `{"status": "completed"}`
- **THEN** the system MUST answer 403 and write nothing

#### Scenario: A refused engine task answers 403
@e2e exclude an HTTP contract with no screen of its own here
- **GIVEN** the VTODO is a projection of an engine task the user may not complete
- **WHEN** they send `PATCH /api/tasks/{uid}` with `{"status": "completed"}`
- **THEN** the system MUST answer 403 with the write-back gate's reason

### Requirement: Task Status Mapping

The system SHALL map CalDAV VTODO STATUS values to lowercase JSON strings for consistent API responses. The mapping MUST be bidirectional: incoming status values from the API MUST be converted to uppercase for CalDAV storage.

For a PROJECTED VTODO the wire mapping above still applies, but the VTODO
status is not the task's state. The system SHALL publish one mapping between
the engine task's lifecycle states and the four VTODO status values, and
SHALL apply that mapping in both directions: rendering the projection, and
interpreting a write-back.

The engine lifecycle has more states than the VTODO vocabulary can express,
so the mapping SHALL be lossy in the render direction and SHALL NOT be lossy
in the interpret direction: a VTODO status SHALL map to a REQUESTED
TRANSITION rather than to a state, and a status that names no legal
transition from the task's current state SHALL be refused rather than
applied.

#### Scenario: Status normalization on read
@e2e exclude CalDAV STATUS to API value mapping; the Tasks tab lists flow tasks, not VTODO status strings
- **GIVEN** a VTODO with `STATUS:NEEDS-ACTION`
- **WHEN** the task is returned via the API
- **THEN** the `status` field MUST be `"needs-action"`

#### Scenario: Status normalization on write
@e2e exclude API value to CalDAV STATUS mapping; the Tasks tab lists flow tasks, not VTODO status strings
- **GIVEN** an API request with `{"status": "in-process"}`
- **WHEN** the task is updated
- **THEN** the VTODO STATUS MUST be set to `IN-PROCESS`

#### Scenario: Complete status mapping table
@e2e exclude CalDAV STATUS mapping table; the Tasks tab lists flow tasks, not VTODO status strings
- **GIVEN** the following CalDAV STATUS values
- **THEN** the mapping MUST be:
  - `NEEDS-ACTION` to/from `"needs-action"`
  - `IN-PROCESS` to/from `"in-process"`
  - `COMPLETED` to/from `"completed"`
  - `CANCELLED` to/from `"cancelled"`

#### Scenario: A VTODO status maps to a transition, not to a state
@e2e exclude the status change is made in a CalDAV client, outside OpenRegister's pages
- **GIVEN** a projected VTODO whose engine task is in a state from which the requested transition is not legal
- **WHEN** its status is changed in a calendar client
- **THEN** the change MUST be refused
- **AND** the engine task's state MUST NOT be set directly from the VTODO status

### Requirement: Calendar Selection for Tasks

The system SHALL determine which CalDAV calendar to use by finding a calendar that supports VTODO components, checking the `supported-calendar-component-set` property on each calendar and handling object, string, and iterable component sets.

The OWNER of the calendar SHALL depend on the class of task:

- For a **standalone** task created through the object sub-resource
  endpoints, the calendar SHALL be the SESSION USER's first VTODO-supporting
  calendar.
- For a **projected** task, the calendar SHALL be the ASSIGNEE's first
  VTODO-supporting calendar. A projection SHALL NOT be written into the
  calendar of whoever happened to trigger the transition — the assignee owes
  the work, and it is their calendar the reminder belongs in.

A task with no resolved individual assignee SHALL NOT be projected into any
calendar.

Absence of a VTODO-supporting calendar SHALL be an error for a standalone
task and SHALL NOT be an error for a projection: the projection SHALL be
skipped and logged, and the task SHALL remain fully usable through every
other surface.

#### Scenario: Use first VTODO-supporting calendar
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the user has calendars `personal` (VEVENT+VTODO) and `birthdays` (VEVENT only)
- **WHEN** a standalone task is created or listed
- **THEN** the service MUST use the `personal` calendar

#### Scenario: No VTODO-supporting calendar available
@e2e exclude the 500 and exception text of the standalone task API; the Tasks tab's no-calendar state is its own scenario (#977)
- **GIVEN** the user has no calendars that support VTODO
- **WHEN** a standalone task operation is attempted
- **THEN** the service MUST throw an Exception with message `"No VTODO-supporting calendar found for user {uid}"`
- **AND** the controller MUST return HTTP 500

#### Scenario: The Tasks tab says there is no task list and offers one (#977)
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the session user has no calendar that supports VTODO
- **WHEN** the object's tasks are listed (`GET /api/objects/{register}/{schema}/{id}/tasks`)
- **THEN** the response MUST be HTTP 200 with `{results: [], total: 0, calendarMissing: true}`
- **AND** the Tasks tab MUST show that there is no task list yet, with a button to create one

#### Scenario: Create a task list for the session user (#977)
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the session user has no calendar that supports VTODO
- **WHEN** `POST /api/integrations/tasks/lists` is called (optional `name`, default the translated "Tasks")
- **THEN** a calendar that takes tasks only MUST be created in the session user's calendar home under uri `tasks` (or `tasks-2`, ... when taken)
- **AND** the response MUST be HTTP 201 with `{id, uri, created: true}`
- **AND** a user who already has a task list MUST get it back with HTTP 200 and `created: false`, and nothing is created

#### Scenario: No user logged in
@e2e exclude requires a request without a session; every OpenRegister page needs a signed-in user
- **GIVEN** no user session is active
- **WHEN** a standalone task operation is attempted
- **THEN** the service MUST throw an Exception with message `"No user logged in"`

#### Scenario: A projection targets the assignee's calendar
- **GIVEN** an engine task assigned to a user, transitioned by a different user
- **WHEN** the projection runs
- **THEN** the VTODO MUST be written to the ASSIGNEE's calendar
- **AND** the transitioning user's calendar MUST NOT receive it
- @e2e exclude covered by tests/Unit/Service/Task/TaskCalendarProjectorTest.php::testATaskLandsInTheAssigneesCalendarNotTheActors (phpunit)

#### Scenario: A missing calendar skips the projection, not the task
@e2e exclude the skipped projection is only written to the server log
- **GIVEN** an assignee with no VTODO-supporting calendar
- **WHEN** a task is assigned to them
- **THEN** the assignment MUST succeed
- **AND** the skipped projection MUST be logged naming the task

### Requirement: File Attachments on Objects

The system SHALL provide file attachment operations as sub-resource endpoints under objects. Files MUST be stored in Nextcloud's filesystem via `OCP\Files\IRootFolder` and linked to OpenRegister objects. The system MUST support upload, download, listing, deletion, and publish/depublish operations. The listing operation MUST honour any positive user-supplied `_limit` parameter without imposing an upper cap (default 30, floor 1), MUST NOT fail when individual files are held under a Nextcloud file lock, and MUST include `locked` and optional `lock` metadata on every entry when the caller is authenticated. For unauthenticated callers the listing MUST NOT include `locked` or `lock` in any file entry.

#### Scenario: Upload a file to an object
- **GIVEN** an OpenRegister object with UUID `abc-123`
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files` with a file payload
- **THEN** the file MUST be stored in the Nextcloud filesystem
- **AND** the file MUST be linked to the object
- **AND** the response MUST return HTTP 201 with the file metadata
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'upload: a text file on the object' (stored; title, type and size answered) and 'list: the object's files hold it' (linked to the object)}

#### Scenario: List files for an object (authenticated caller)
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an authenticated user and object `abc-123` with 3 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return all 3 files with metadata including `fileId`, `name`, `mimeType`, `size`, and `locked`

#### Scenario: List files for an object (anonymous caller)
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** no authenticated session (`IUserSession::getUser()` returns `null`) and a publicly accessible object `abc-123` with 3 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return all 3 files with metadata including `fileId`, `name`, `mimeType`, `size`
- **AND** NO file entry MUST include a `locked` field
- **AND** NO file entry MUST include a `lock` sub-object
- **AND** no call to `ILockManager::getLocks()` MUST be attempted for this request

#### Scenario: List files honours user-supplied `_limit` without a ceiling
- **GIVEN** object `abc-123` has 500 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files?_limit=500&_page=1`
- **THEN** the response MUST return 500 file entries (not silently clamped to 100)
- **AND** the pagination envelope MUST report `limit: 500`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitHonoursLargeValueWithoutCeiling (_limit=500 is reported as limit 500, not clamped)}

#### Scenario: Large `_limit` values are honoured as-is
- **GIVEN** object `abc-123` has 2500 attached files
- **WHEN** a GET request is sent with `?_limit=5000`
- **THEN** the response MUST return all 2500 entries
- **AND** the pagination envelope MUST report `limit: 5000`
- **AND** the system MUST NOT apply any upper ceiling to the `_limit` value
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitHonoursLargeValueWithoutCeiling (_limit=5000 is reported as limit 5000; no upper ceiling)}

#### Scenario: `_limit=0` or negative is clamped to 1
- **WHEN** a GET request is sent with `?_limit=0` or `?_limit=-10`
- **THEN** the response MUST return at least 1 entry (or 0 if no files exist) and the pagination envelope MUST report `limit: 1`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitZeroAndNegativeValuesClampToFloorOfOne (_limit=0 and _limit=-1 are reported as limit 1)}

#### Scenario: Missing `_limit` uses the default
- **WHEN** a GET request is sent with no `_limit` query parameter
- **THEN** the pagination envelope MUST report `limit: 30`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitDefaultsToThirtyWhenMissing (no _limit reports limit 30)}

#### Scenario: Listing is resilient to Nextcloud-locked files (authenticated caller)
- **GIVEN** an authenticated user and object `abc-123` with 5 attached files, one of which is held under a Nextcloud file lock by another user
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return HTTP 200 with all 5 file entries
- **AND** the locked file's entry MUST have `locked: true` and a `lock` sub-object with `type`, `scope`, `owner`, `createdAt`, and optional `expiresAt`
- **AND** each unlocked file entry MUST have `locked: false` and no `lock` sub-object
- **AND** one structured log line at `info` level MUST be emitted per locked file, including `fileId`, `name`, and lock owner
- @e2e exclude {listing JSON for a server-set Nextcloud lock, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFilesResilientToLockedExceptionAuthenticated (a LockedException on one file keeps every entry, marks it locked: true and logs at info) and testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope / testFormatFileAuthenticatedNoLocksReturnsLockedFalse (the lock sub-object, and locked: false without one)}

#### Scenario: Listing is resilient to Nextcloud-locked files (anonymous caller)
- **GIVEN** no authenticated session and a publicly accessible object `abc-123` with 5 attached files, one of which is held under a Nextcloud file lock
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return HTTP 200 with all 5 file entries
- **AND** NO file entry MUST include `locked` or `lock`
- **AND** the locked file's entry MUST still be present in the result set (not silently elided)
- **AND** one structured log line at `info` level MUST still be emitted server-side per locked file, so operators retain traceability even when the field is hidden from the caller
- @e2e exclude {listing JSON for a server-set Nextcloud lock, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFilesResilientToLockedExceptionAnonymousOmitsLockFields (the locked file stays in the result without locked or lock fields, and an info line is still logged)}

#### Scenario: `lock.type` maps Nextcloud lock constants to string aliases
- **GIVEN** a file is locked with `ILock::TYPE_USER`
- **WHEN** the file is formatted in a listing response
- **THEN** `lock.type` MUST equal `"user"`
- **AND** `TYPE_APP` maps to `"app"`, `TYPE_TOKEN` maps to `"token"`
- **AND** `lock.scope` MUST be `"exclusive"` for `ILock::LOCK_EXCLUSIVE` and `"shared"` for `ILock::LOCK_SHARED`
- @e2e exclude {lock sub-object fields of the listing JSON, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope (user, exclusive), testFormatFileAuthenticatedAppLockWithTimeoutComputesExpiresAt (app, shared) and testAFileLockedByATokenReportsTheTokenType (token)}

#### Scenario: `lock.expiresAt` is null when the lock has no timeout
- **GIVEN** a lock with `getTimeout()` returning `0` (no timeout)
- **WHEN** the file is formatted in a listing response
- **THEN** `lock.expiresAt` MUST be `null`
- **AND** `lock.createdAt` MUST still be an ISO 8601 string
- @e2e exclude {lock sub-object fields of the listing JSON, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope (timeout 0 gives expiresAt null and createdAt as an ISO 8601 string)}

#### Scenario: Lock provider is not available
- **GIVEN** the `files_lock` app is disabled, `ILockManager::isLockProviderAvailable()` returns `false`, and the caller is authenticated
- **WHEN** any file is formatted in a listing response
- **THEN** each file entry MUST have `locked: false`
- **AND** no file entry MUST include a `lock` sub-object
- **AND** no call to `ILockManager::getLocks()` MUST be attempted
- @e2e exclude {listing JSON with files_lock disabled, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedLockProviderUnavailableReturnsLockedFalse (locked: false, no lock sub-object, getLocks() never called)}

#### Scenario: Listing does not read file contents to probe ownership
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has attached files of varying sizes (including a 2 GB file)
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the ownership probe MUST use `$file->isReadable()` (a pure permission-bitmask check)
- **AND** the listing MUST NOT call `$file->getContent()` or otherwise read file bytes during formatting
- **AND** the listing MUST NOT acquire a shared lock on any file during formatting

#### Scenario: Ownership repair still runs when the current user can read the file
@e2e exclude a direct DB ownership repair inside the files listing; nothing on a page shows it
- **GIVEN** the current user can read file 42 (bitmask allows `PERMISSION_READ`) but is not recorded as its OpenRegister owner
- **WHEN** the file is encountered during listing
- **THEN** the ownership record MUST be repaired via `FileMapper::setFileOwnership($fileId, $userId)` (a direct DB write)
- **AND** no file bytes MUST be read as part of the repair

#### Scenario: Download all files as archive
- **GIVEN** object `abc-123` has multiple attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files/download`
- **THEN** all files MUST be returned as a downloadable archive
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), request 'download: the object's files as one archive' (200, application/zip, PK signature)}

#### Scenario: Publish a file for public access
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a file with ID 42 is attached to object `abc-123`
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/publish`
- **THEN** the file MUST be made publicly accessible via a share link

#### Scenario: Delete a file from an object
- **GIVEN** a file with ID 42 is attached to object `abc-123`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/abc-123/files/42`
- **THEN** the file MUST be removed from the object and the filesystem
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'delete: the file', 'list: the object holds no files any more' (gone from the object) and 'download: a deleted file is 404' (gone from storage)}

### Requirement: Tags for Object Categorization

The system SHALL provide tag management for categorizing objects and files. Tags MUST be retrievable via a dedicated API endpoint and usable for filtering objects across registers and schemas.

#### Scenario: List all tags
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** objects across multiple schemas use tags `urgent`, `pending`, `approved`
- **WHEN** a GET request is sent to `/api/tags`
- **THEN** the response MUST return all distinct tags used in the system

#### Scenario: Tags used for object filtering
@e2e exclude no screen filters objects by tag; only the REST query takes a tag filter
- **GIVEN** 5 objects are tagged with `urgent`
- **WHEN** objects are queried with a tag filter
- **THEN** only objects matching the specified tag MUST be returned

#### Scenario: Tags on files
@e2e exclude no screen filters an object's files by tag; only the REST query takes a tag filter
- **GIVEN** a file attached to an object has tag `contract`
- **WHEN** files are queried with a tag filter
- **THEN** only files matching the specified tag MUST be returned

### Requirement: Audit Trail Integration for Interactions

All interaction mutations (note created, note deleted, task created, task completed, task deleted, file uploaded, file deleted) SHALL be reflected in the object's audit trail as defined by the [audit-trail-immutable](../audit-trail-immutable/spec.md) spec. The audit trail entries for interactions MUST be distinguishable from data mutation entries.

#### Scenario: Note creation generates audit entry
@e2e exclude the audit row has no screen of its own; asserted by tests/Unit/Files/Service/NoteVersionServiceCreateAuditTest.php (action, id and text; a lost entry is logged) and tests/Unit/Controller/NotesControllerRepliesTest.php testACreatedNoteIsAuditedOnItsObject / testARefusedNoteIsNotAudited (phpunit)
- **GIVEN** user `behandelaar-1` creates a note on object `abc-123`
- **WHEN** the note is persisted
- **THEN** an audit trail entry SHOULD be created with `action: "note.created"` and the note id and content under `changed` (`noteId`, `message`)

#### Scenario: Task completion generates audit entry
@e2e exclude standalone CalDAV task completion has no OpenRegister screen; the Tasks tab drives flow tasks
- **GIVEN** user `coordinator-1` completes task `Review documents` on object `abc-123`
- **WHEN** the task status is updated to `completed`
- **THEN** an audit trail entry SHOULD be created with `action: "task.completed"` and the task summary in `data`

#### Scenario: File upload generates audit entry
@e2e exclude the audit row has no screen of its own; asserted by tests/Unit/Controller/FilesControllerFileUploadedAuditTest.php testAPostedFileIsAuditedAsUploaded / testEveryMultipartFileIsAuditedAsUploaded (phpunit)
- **GIVEN** user `behandelaar-1` uploads file `contract.pdf` to object `abc-123`
- **WHEN** the file is persisted
- **THEN** an audit trail entry SHOULD be created with `action: "file.uploaded"`, the file id and the file name, size and MIME type under `changed.data`

#### Scenario: Audit entries are hash-chained
@e2e exclude hash-chain verification is an auditor/API operation; no screen verifies the chain
- **GIVEN** interaction audit entries exist for object `abc-123`
- **WHEN** an auditor verifies the hash chain
- **THEN** interaction entries MUST participate in the same hash chain as data mutation entries per [audit-trail-immutable](../audit-trail-immutable/spec.md)

### Requirement: Event-Driven Interaction Notifications

The system SHALL fire typed events via `OCP\EventDispatcher\IEventDispatcher` when interactions occur on objects. These events MUST follow the CloudEvents format defined in [event-driven-architecture](../event-driven-architecture/spec.md) and be consumable by the [notificatie-engine](../notificatie-engine/spec.md) for notification delivery.

#### Scenario: Note creation fires event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a note is created on object `abc-123`
- **WHEN** `NoteService::createNote()` succeeds
- **THEN** an event of type `nl.openregister.object.note.created` SHOULD be dispatched via `IEventDispatcher`
- **AND** the event payload MUST include the object UUID, note ID, actor ID, and message preview

#### Scenario: Task completion fires event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a task on object `abc-123` is marked as completed
- **WHEN** `TaskService::updateTask()` detects a status change to `COMPLETED`
- **THEN** an event of type `nl.openregister.object.task.completed` SHOULD be dispatched
- **AND** consuming apps (Procest, Pipelinq) MAY react to update case status or trigger workflows

#### Scenario: File upload fires event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a file is uploaded to object `abc-123`
- **WHEN** the file is persisted via `FileService`
- **THEN** an event of type `nl.openregister.object.file.uploaded` SHOULD be dispatched
- **AND** the event payload MUST include the object UUID, file ID, filename, and MIME type

#### Scenario: Webhook delivery for interaction events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an external system has subscribed to `nl.openregister.object.note.created` via webhook
- **WHEN** a note is created
- **THEN** the event MUST be delivered to the webhook URL as a CloudEvent per [event-driven-architecture](../event-driven-architecture/spec.md)

### Requirement: Object Deletion Cleanup

The system SHALL cascade-delete all linked interactions when an OpenRegister object is deleted. The `ObjectCleanupListener` MUST listen for `ObjectDeletedEvent` and clean up notes via `ICommentsManager::deleteCommentsAtObject()` and tasks via `TaskService::getTasksForObject()` followed by `TaskService::deleteTask()` for each task. Failures on individual cleanup operations MUST be logged as warnings but MUST NOT block the object deletion.

#### Scenario: Delete object with notes
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** object `abc-123` has 5 notes
- **WHEN** the object is deleted (triggering `ObjectDeletedEvent`)
- **THEN** all 5 comments with `objectType: "openregister"` and `objectId: "abc-123"` MUST be deleted via `ICommentsManager::deleteCommentsAtObject()`

#### Scenario: Delete object with tasks
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** object `abc-123` has 2 linked VTODOs
- **WHEN** the object is deleted
- **THEN** the `ObjectCleanupListener` MUST query tasks via `TaskService::getTasksForObject()`
- **AND** delete each task via `TaskService::deleteTask(calendarId, taskUri)`
- **AND** log the number of deleted tasks

#### Scenario: Partial cleanup failure does not block deletion
@e2e exclude needs a task deletion to fail mid-cleanup; cannot be induced from the browser
- **GIVEN** object `abc-123` has 3 tasks and the second task deletion fails
- **WHEN** the object is deleted
- **THEN** the first and third tasks MUST still be deleted
- **AND** the failure MUST be logged as a warning
- **AND** the object deletion MUST proceed

#### Scenario: Delete object with files
@e2e exclude file cleanup happens in the Nextcloud filesystem after the object is gone; no OpenRegister page shows it
- **GIVEN** object `abc-123` has 2 attached files
- **WHEN** the object is deleted
- **THEN** the linked files SHOULD be cleaned up from the Nextcloud filesystem

### Requirement: RBAC for Interaction Operations

All interaction endpoints (notes, tasks, files, tags) SHALL enforce the same role-based access controls as the parent object. Users MUST have read access to the object to list its interactions, and write access to create or modify interactions. The system MUST use the existing `ObjectService` validation to verify access before performing any interaction operation.

#### Scenario: Unauthorized user cannot create notes
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** user `viewer-1` has read-only access to object `abc-123`
- **WHEN** a POST request is sent to create a note
- **THEN** the API MUST return HTTP 403 or deny the operation per the object's access controls

#### Scenario: Object access validation before interaction
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** any interaction endpoint (notes, tasks, files)
- **WHEN** a request is received
- **THEN** the controller MUST first validate the object exists and the user has access via `ObjectService::setRegister()`, `setSchema()`, `setObject()`, and `getObject()`

#### Scenario: Note deletion authorization gap (known limitation)
- **GIVEN** the current `NoteService::deleteNote()` implementation
- **WHEN** any authenticated user with object access calls DELETE on a note
- **THEN** the note is deleted regardless of whether the user authored it
- **AND** this is a documented known limitation — future versions SHOULD enforce author-or-admin authorization
- @e2e exclude covered by tests/Unit/Service/NoteServiceLockTest.php::testAnotherUsersUnlockedNoteIsDeletedRegardlessOfItsAuthor (phpunit)

#### Scenario: Admin can delete any interaction
@e2e exclude covered by tests/Unit/Service/NoteServiceLockTest.php::testAnotherUsersUnlockedNoteIsDeletedRegardlessOfItsAuthor (a note), tests/Unit/Controller/AdminDeletesAnyInteractionTest.php::testAdministratorDeletesATaskAnotherUserCreated (a task) and ::testAdministratorDeletesAFileAnotherUserUploaded (a file), all phpunit
- **GIVEN** an admin user
- **WHEN** the admin deletes a note, task, or file on any object
- **THEN** the operation MUST succeed regardless of who created the interaction
- @e2e exclude an admin API delete with no screen of its own; asserted by phpunit:Service\NoteServiceLockTest::testAnotherUsersUnlockedNoteIsDeletedRegardlessOfItsAuthor (note), phpunit:Controller\FilesControllerFileVerbsTest::testAnAdministratorDeletesAFileTheyDidNotUpload (file) and phpunit:Controller\TasksControllerA24GoldenTest::testLookupFindsCalendar (task: the delete looks at the object and the task, never at who created it)

### Requirement: Unified Interaction Timeline API

The system SHALL provide an endpoint that returns a combined, chronologically ordered timeline of all interactions (notes, tasks, files, audit trail entries) for a given object. This enables consuming apps to render a single activity feed per object.

#### Scenario: Retrieve combined timeline
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has 3 notes, 2 tasks, and 1 file attachment created at different times
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/timeline`
- **THEN** the response SHOULD return all 6 interactions merged in reverse chronological order
- **AND** each entry MUST include a `type` field (`note`, `task`, `file`, `audit`) and a `createdAt` timestamp

#### Scenario: Timeline pagination
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has 50 interactions
- **WHEN** a GET request is sent with `?limit=20&offset=0`
- **THEN** only the 20 most recent interactions SHOULD be returned

#### Scenario: Timeline filtered by type
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has interactions of mixed types
- **WHEN** a GET request is sent with `?type=note`
- **THEN** only note interactions SHOULD be returned

### Requirement: Task Compatibility with Nextcloud Tasks App

Tasks created through OpenRegister MUST be fully compatible with Nextcloud's Tasks app. The `X-OPENREGISTER-*` custom properties MUST NOT break standard CalDAV clients, which ignore unknown X- properties per RFC 5545. Users MUST be able to view OpenRegister-linked tasks in the Nextcloud Tasks app.

For a **standalone** VTODO, editing it in the Tasks app SHALL change the
task, because the VTODO is the store.

For a **projected** VTODO, editing it in the Tasks app SHALL be treated as a
REQUEST against the engine task. Completing it SHALL request the
corresponding lifecycle verb; any edit that names no lifecycle verb SHALL
leave the engine task unchanged and SHALL be overwritten by the next
projection render. An edit that is refused SHALL NOT be left standing in the
calendar.

A projected VTODO SHALL carry a `URL` property deep-linking to the engine
task's own form, so that a person who opens it in a task client can reach
the surface that can actually answer it.

#### Scenario: Task visible in Nextcloud Tasks app
- **GIVEN** a task created via OpenRegister's API on object `abc-123`
- **WHEN** the user opens the Nextcloud Tasks app
- **THEN** the task MUST appear in the user's calendar with its summary, due date, priority, and status

#### Scenario: Task edited in Nextcloud Tasks app
@e2e exclude standalone tasks have no OpenRegister screen; the THEN is read from the API after an edit in the Tasks app
- **GIVEN** a STANDALONE task linked to object `abc-123` is edited in the Nextcloud Tasks app (e.g., status changed to completed)
- **WHEN** the task is queried via OpenRegister's API
- **THEN** the updated status MUST be reflected in the API response
- **AND** the `X-OPENREGISTER-*` linking properties MUST remain intact

#### Scenario: X-properties ignored by third-party CalDAV clients
@e2e exclude behaviour of third-party CalDAV clients, an external system
- **GIVEN** a third-party CalDAV client syncs the user's calendar
- **WHEN** it encounters `X-OPENREGISTER-REGISTER`, `X-OPENREGISTER-SCHEMA`, `X-OPENREGISTER-OBJECT`
- **THEN** the client MUST ignore these properties per RFC 5545 section 3.8.8.2 (non-standard properties)

#### Scenario: Projected task edited in Nextcloud Tasks app
- **GIVEN** a projected VTODO for an engine task assigned to the acting user
- **WHEN** the user marks it completed in the Tasks app
- **THEN** the engine task MUST be completed through its authorized lifecycle verb
- **AND** the projection MUST be re-rendered to match the resulting state
- @e2e completing the projected VTODO completes the engine task

#### Scenario: A projected task links to its form
- **GIVEN** a projected VTODO opened in a task client
- **WHEN** its `URL` property is followed
- **THEN** it MUST resolve to the engine task's form
- @e2e an assigned task appears in the assignee's calendar and links back

### Requirement: Task Query Performance

The system SHALL use in-memory filtering for task queries. `TaskService::getTasksForObject()` MUST load calendar objects via `CalDavBackend::getCalendarObjects()`, perform a fast `strpos()` pre-filter for the object UUID, and only parse matching objects with `Sabre\VObject\Reader`. This approach MUST complete within 2 seconds for objects with up to 50 tasks.

#### Scenario: Pre-filter reduces parsing overhead
@e2e exclude which calendar objects get parsed is internal performance behaviour
- **GIVEN** a user's calendar has 500 VTODOs but only 3 are linked to object `abc-123`
- **WHEN** tasks are queried for `abc-123`
- **THEN** only calendar objects containing the string `abc-123` MUST be parsed with `Sabre\VObject\Reader`
- **AND** the remaining ~497 objects MUST be skipped via `strpos()` check

#### Scenario: Non-VTODO objects are skipped
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the calendar contains VEVENT objects alongside VTODOs
- **WHEN** tasks are queried
- **THEN** objects not containing `VTODO` in their data MUST be skipped before parsing

#### Scenario: Performance degradation warning
@e2e exclude a performance limitation on 10,000+ object calendars; not a page outcome
- **GIVEN** a user with a very large calendar (10,000+ objects)
- **WHEN** tasks are queried
- **THEN** the query MAY take longer than 2 seconds
- **AND** this is a known limitation of the PHP-based post-filter approach (not a CalDAV REPORT query)

### Requirement: Sub-Resource API Endpoint Pattern

All interaction endpoints SHALL follow a consistent sub-resource pattern under the objects URL. This pattern MUST align with the existing files sub-resource endpoints and enable consuming apps to discover all available interactions for an object.

#### Scenario: Consistent URL structure
@e2e exclude REST URL structure of the interaction endpoints; no screen shows it
- **GIVEN** the base object URL `/api/objects/{register}/{schema}/{id}`
- **THEN** interaction endpoints MUST follow this pattern:
  - Notes: `GET|POST .../notes`, `DELETE .../notes/{noteId}`
  - Tasks: `GET|POST .../tasks`, `PUT|DELETE .../tasks/{taskId}`
  - Files: `GET|POST .../files`, `GET|PUT|DELETE .../files/{fileId}`

#### Scenario: CORS headers on all interaction endpoints
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a cross-origin request to any interaction endpoint
- **WHEN** the request is processed
- **THEN** the response MUST include appropriate CORS headers following existing OpenRegister CORS patterns

#### Scenario: Content-Type for all responses
@e2e exclude Content-Type and list envelope of the REST responses; no screen shows them
- **GIVEN** any interaction endpoint
- **WHEN** a response is returned
- **THEN** the Content-Type MUST be `application/json`
- **AND** list responses MUST use the format `{"results": [...], "total": N}`

---

### Requirement: User-Wide Task Aggregate Endpoint

The system MUST expose a user-wide task aggregate endpoint that returns the
tasks the current session user owes, independent of any single object.

The aggregate SHALL be answered from the engine task inbox, not by walking
the user's calendars. It MUST resolve the caller from the session
(`IUserSession`), never from a request parameter, so the endpoint cannot be
used to read another user's tasks. Visibility MUST be enforced in the query:
the response MUST contain only tasks the caller may see, and the reported
total MUST NOT reveal the existence of tasks it excludes.

Filtering, sorting, pagination and the total MUST be performed by the query.
Filtering the aggregate in the application layer after retrieval is
forbidden: it silently drops rows outside the retrieved page and reports a
total that does not match the filter.

It MUST accept optional state, derived-overdue and pagination
(`_limit`/`limit` capped at 200, `_offset`/`offset`) filters. `assignee`
SHALL NO LONGER be accepted as a free-text filter over description prose; a
task's assignee is a resolved identity, and the aggregate is already scoped
to the caller. On error it MUST return HTTP 500 with an `error` message.

#### Scenario: List all of the current user's tasks
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an authenticated user with engine tasks assigned to them and pooled to their groups
- **WHEN** a GET request is sent to `/api/tasks`
- **THEN** the response MUST list those tasks, resolved from `IUserSession::getUser()->getUID()`
- **AND** the response MUST NOT depend on any object register/schema/id
- **AND** no CalDAV calendar MUST be enumerated to produce it
- @e2e the user-wide task aggregate lists engine tasks

#### Scenario: Filter the aggregate by status and assignee
@e2e exclude status/assignee query handling of /api/tasks; no screen sends these parameters
- **GIVEN** a GET request to `/api/tasks?status=active&assignee=jan`
- **WHEN** the controller reads the parameters
- **THEN** the lifecycle state filter MUST be applied by the inbox query
- **AND** the reported total MUST be the total matching the filter, not the number of rows returned
- **AND** `assignee` MUST NOT be honoured as a filter: the aggregate is already scoped to the caller, and a free-text assignee filter over description prose no longer exists

#### Scenario: Aggregate pagination caps the limit
@e2e exclude the 200 _limit cap of /api/tasks; no screen requests more than a page
- **GIVEN** a GET request to `/api/tasks?_limit=500`
- **WHEN** the controller computes the limit
- **THEN** the effective limit MUST be capped at 200

#### Scenario: The aggregate does not leak another user's tasks
- **GIVEN** a GET request to `/api/tasks` carrying a parameter naming another user
- **WHEN** the request is processed
- **THEN** the response MUST contain only the session user's visible tasks
- **AND** the reported total MUST NOT include tasks the caller may not see
- @e2e exclude covered by tests/Unit/Controller/TasksControllerTest.php::testAllUserTasksIgnoresTheAssigneeParameterAndNormalisesStatus and tests/Unit/Controller/TasksControllerTest.php::testAllUserTasksAnswersFromTheInboxForTheSessionUser (phpunit)

### Requirement: Deck Card Linkage on Objects

The system MUST provide object-scoped Nextcloud Deck card linkage as a
sub-resource of objects. `DeckController` MUST support listing the Deck cards
linked to an object, creating or linking a card to an object, and a reverse
lookup of every object linked to cards on a given board. When the Nextcloud Deck
app is not installed, every endpoint MUST return HTTP 501 with
`{"error": "Nextcloud Deck app is not installed", "code": "APP_NOT_AVAILABLE"}`.
Object-scoped operations MUST validate the object exists (HTTP 404 otherwise) via
`ObjectService` before delegating to `DeckCardService`.

#### Scenario: List Deck cards for an object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the Deck app is installed and object `abc-123` exists
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/deck`
- **THEN** the controller MUST validate the object and return `DeckCardService::getCardsForObject()` results

#### Scenario: Create or link a Deck card to an object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the Deck app is installed and object `abc-123` exists
- **WHEN** a POST request supplies card link/create data
- **THEN** `DeckCardService::linkOrCreateCard()` MUST be invoked and the link returned with HTTP 201
- **AND** a duplicate link MUST return HTTP 409, a missing target MUST return HTTP 404

#### Scenario: Reverse lookup objects on a board
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the Deck app is installed
- **WHEN** a GET request is sent for objects linked to a board id
- **THEN** the response MUST return `{"results": [...], "total": N}` from `DeckCardService::getObjectsForBoard()`

#### Scenario: Deck app not installed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the Nextcloud Deck app is not installed
- **WHEN** any `DeckController` endpoint is called
- **THEN** the response MUST be HTTP 501 with `code: "APP_NOT_AVAILABLE"`

### Requirement: The endpoint dispatcher MUST route execution by target type

`EndpointService` MUST act as the runtime dispatcher behind the dynamic endpoint surface, routing an endpoint to a target-type-specific handler (`view`, `agent`, `webhook`, `register`, `schema`) and returning a uniform result shape `{success, statusCode, response, error?}`. A test entry point MUST allow executing an endpoint with supplied test data without a real inbound request.

#### Scenario: Route by target type
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an `Endpoint` with a `targetType`
- **WHEN** `executeEndpoint()` runs
- **THEN** it MUST dispatch to the matching handler for `view`, `agent`, `webhook`, `register`, or `schema`
- **AND** an unknown target type MUST return `{success: false, statusCode: 400, error: "Unknown target type: ..."}`

#### Scenario: A target type without a dispatcher answers 501 and cannot be stored (#1851)
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** the target types `view`, `webhook`, `register` and `schema`, which have no dispatcher yet
- **WHEN** an endpoint of one of them runs
- **THEN** it MUST return `{success: false, statusCode: 501, error: "<Type> endpoint type is not implemented"}`, never a success that did nothing
- **AND** creating an endpoint with one of them MUST answer 422 and store nothing
- **AND** an endpoint that already has one of them MAY still be edited

#### Scenario: Test an endpoint with supplied data
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an endpoint and an optional `testData` array
- **WHEN** `testEndpoint()` runs
- **THEN** it MUST first check access via `canExecuteEndpoint()` and return `statusCode: 403` when denied
- **AND** on success it MUST build a request from the endpoint method/path plus test data, dispatch via `executeEndpoint()`, log the call, and return the handler result
- **AND** any thrown exception MUST be caught, logged, and surfaced as `{success: false, statusCode: 500, error: <message>}`

#### Scenario: Agent endpoint executes an AI agent
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** an endpoint with `targetType: agent` and a `targetId` resolving to an agent
- **WHEN** `executeAgentEndpoint()` runs
- **THEN** a missing agent MUST return `statusCode: 404` and an empty message MUST return `statusCode: 400`
- **AND** on success it MUST resolve the agent's configured tools through `ToolRegistry` and execute the agent with the request message

### Requirement: Endpoint execution MUST enforce group access and log every call

Endpoint execution MUST be gated by group-based access control and MUST persist an execution log entry for audit and debugging.

#### Scenario: Group-based access control
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** an endpoint with a configured `groups` list
- **WHEN** `canExecuteEndpoint()` evaluates the current user
- **THEN** an unauthenticated request MUST be allowed only when the endpoint declares no groups (public)
- **AND** a member of the `admin` group MUST always be allowed
- **AND** an authenticated user MUST be allowed when the endpoint declares no groups, or when the user belongs to at least one of the endpoint's groups; otherwise access MUST be denied

#### Scenario: Execution call is logged with a TTL
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** any endpoint execution
- **WHEN** `logEndpointCall()` runs
- **THEN** it MUST persist an `EndpointLog` with a generated uuid, the endpoint id, the acting user (when present), the request and response payloads, the status code and message, a creation timestamp, and an expiry one week out
- **AND** the entry size MUST be computed before insert

### Requirement: A user can star an object without changing it

The star is retired: starring is following with notifications off. For one release the system SHALL keep the favourite surface as a deprecated alias of following. `PUT .../favourite` SHALL follow the object for the current user with notifications off when they do not follow it yet, and SHALL leave an existing follow and its notification setting unchanged. `DELETE .../favourite` SHALL unfollow. Both SHALL answer with a `Deprecation: true` header and a `Link` header naming `.../watch` as `successor-version`. Object reads and lists SHALL carry `@self.favourite` with the same value as `@self.watching`. Neither route SHALL write an audit entry or a version on the object.

#### Scenario: starring leaves the object untouched

- **GIVEN** an object with three audit entries
- **WHEN** a user stars it and reads it back
- **THEN** `@self.favourite` and `@self.watching` are true, `@self.watchNotify` is false, and the object still has three audit entries
- @e2e tests/e2e/ci/favourites-and-recent.spec.ts

#### Scenario: starring an object you follow keeps your notifications

- **GIVEN** a user who follows an object with notifications on
- **WHEN** the user calls `PUT .../favourite`
- **THEN** `@self.watchNotify` is still true and the response carries a `Deprecation` header
- @e2e exclude {the alias is removed next release; asserted by WatcherServiceTest::testStarringAFollowedObjectKeepsItsNotifySetting}

### Requirement: Favourites and recent are lenses on the object query

The object query SHALL accept `_recent=true`, returning the current user's viewed objects ordered by last view descending, composing with every other filter. For one release it SHALL also accept `_favourite=true` as a deprecated alias that returns exactly what `_watching=true` returns.

#### Scenario: a favourites chip on an index page

- **GIVEN** a user who follows two of five cases, one of them through a former favourite
- **WHEN** the index page queries with `_favourite=true` and `status=open`
- **THEN** the result equals the one for `_watching=true` and `status=open`
- @e2e tests/e2e/ci/favourites-and-recent.spec.ts

#### Scenario: a recent chip composes with a filter

- **GIVEN** a user who opened three cases, one of them with status `open`
- **WHEN** the index page queries with `_recent=true` and `status=open`
- **THEN** only that open case is returned

### Requirement: An edited note keeps what it said before and who changed it

The system SHALL let a note's author, or a user with `manage` on the object,
edit the note's message, SHALL store the previous message with the previous
editor and time as a version before overwriting, SHALL mark the note with
`editedAt`, `editedBy` and `versionCount`, and SHALL list a note's versions
newest first to anyone who may read the note. A locked note SHALL refuse the
edit with HTTP 423.

#### Scenario: the previous text survives an edit

- **GIVEN** a note reading "Applicant called" by user A
- **WHEN** user A edits it to "Applicant called, will send documents"
- **THEN** the versions list holds "Applicant called" by A, and the note carries `editedBy` A and `versionCount` 1
- @e2e tests/e2e/ci/note-edit-history.spec.ts

#### Scenario: a locked note cannot be edited

- **GIVEN** a locked note
- **WHEN** its author tries to edit it
- **THEN** the response is 423 and no version is written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\NoteServiceLockTest::testALockedNoteCannotBeEditedEvenByItsAuthor

#### Scenario: a colleague with update cannot rewrite another's note

- **GIVEN** a note by user A and user B with `update` but not `manage` on the object
- **WHEN** user B tries to edit it
- **THEN** the response is 403
- @e2e tests/e2e/ci/note-edit-history.spec.ts

### Requirement: A note edit is audited on the object and versions die with the note

Every note edit SHALL write an audit entry on the object naming the note and
the editor. Deleting a note SHALL delete its versions.

#### Scenario: the trail records the edit, not the text
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an edited note
- **WHEN** the object's audit trail is read
- **THEN** it holds a `note.edited` entry with the note id and editor and no note text
- @e2e tests/e2e/ci/note-edit-history.spec.ts

### Requirement: A user can watch an object they may read

The system SHALL let a user who may read an object follow it and unfollow it, storing the follow per user outside the object so that following writes no audit entry and no version on the object. Every follow SHALL carry a notification switch. `PUT .../watch` SHALL accept an optional body `{"notify": true|false}`: given, it sets the switch; absent, a new follow notifies and an existing follow keeps its setting. Object reads and lists SHALL carry `@self.watching` and, when the caller follows the object, `@self.watchNotify` for the current user only.

#### Scenario: following leaves the object untouched

- **GIVEN** an object with three audit entries
- **WHEN** a user watches it and reads it back
- **THEN** `@self.watching` and `@self.watchNotify` are true and the object still has three audit entries
- `@e2e tests/e2e/ci/object-watchers.spec.ts`

#### Scenario: a user without read cannot watch
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an object the user may not read
- **WHEN** the user calls the watch endpoint
- **THEN** the response is 404 and no row is written
- `@e2e tests/e2e/ci/object-watchers.spec.ts` and WatcherService unit tests

#### Scenario: a user turns notifications off and keeps following

- **GIVEN** a user who follows an object with notifications on
- **WHEN** the user sends `PUT .../watch` with `{"notify": false}`
- **THEN** `@self.watching` is true, `@self.watchNotify` is false, and a rule addressed to watchers no longer reaches them
- @e2e exclude {notification delivery runs through a background job; asserted by WatcherServiceTest::testWatchWithNotifyFalseKeepsTheFollowQuiet and NotificationRecipientResolverWatchersTest}

### Requirement: Watchers are a lens and a list

The object query SHALL accept `_watching=true` returning the current user's followed objects, resolved inside the query as an `EXISTS` on the follow table so the page, the total and the facets see one restriction. An anonymous caller SHALL get an empty page. `GET .../watchers` SHALL list an object's followers, whatever their notification setting, for a user with `update`, without anybody's notification setting; a user with `manage` SHALL be able to add or remove another user, and any follower SHALL be able to remove themselves.

#### Scenario: a team lead lists who follows a case
@e2e exclude no screen lists an object's watchers

- **GIVEN** a case followed by two users, one of them with notifications off, and a team lead with `update`
- **WHEN** the team lead lists the watchers
- **THEN** both users are returned with the time they subscribed and no notification setting
- `@e2e tests/e2e/ci/object-watchers.spec.ts` and tests/integration/openregister-object-watchers.postman_collection.json

#### Scenario: the lens is resolved in the query
@e2e exclude internal query rewrite (_watchingFor instead of _ids); the page sees only the filtered list

- **GIVEN** a signed-in user
- **WHEN** a query asks `_watching=true`
- **THEN** the query carries the caller's uid as `_watchingFor` and no uuid list on `_ids`

### Requirement: Deleting an object removes its watchers

Deleting an object SHALL delete its watcher rows.

#### Scenario: no orphan subscriptions

- **GIVEN** an object with four watchers
- **WHEN** it is deleted permanently
- **THEN** the watcher table holds no row for it
- @e2e exclude {deletion cleanup has no HTTP surface to read; asserted by WatcherServiceTest::testDeletingAnObjectRemovesItsWatchers and wired by WatcherPruneListener}

### Requirement: Recently opened is read from the audit trail

The system SHALL answer `_recent=true` from the audit trail's `read` rows of the current user: distinct objects, ordered by the latest read, capped at 100 objects before RBAC. It SHALL NOT keep a separate table of views and SHALL NOT throttle audit rows: repeated reads collapse at query time. Every object on a `_recent=true` page SHALL carry `@self.viewedAt`, the ISO 8601 moment of the current user's latest read of that object. The key `viewedAt` is a contract with consuming apps (dossiq's recent tile) and SHALL NOT be renamed. Reads SHALL be registered through `ReadHistoryService`, the one read registration for the audit trail and the AVG processing log.

#### Scenario: a dashboard tile shows when each object was opened

- **GIVEN** audit trails are enabled and a user opened cases A, B and C, in that order
- **WHEN** the dashboard queries `_recent=true`
- **THEN** the page holds C, B and A in that order
- **AND** each object carries `@self.viewedAt` as an ISO 8601 moment
- **AND** the response carries `@self.lenses.recent.available` = `true`
- @e2e tests/e2e/ci/favourites-and-recent.spec.ts

#### Scenario: opening an object twice lists it once

- **GIVEN** a user who opened case A at 09:00 and again at 10:00
- **WHEN** the user queries `_recent=true`
- **THEN** case A is listed once with `@self.viewedAt` at 10:00
- **AND** the audit trail still holds both `read` rows
- @e2e exclude {the collapse is a GROUP BY in SQL; covered by AuditTrailMapperReadHistoryTest against the migrated table}

#### Scenario: one user's history is never another's

- **GIVEN** two users who opened different cases
- **WHEN** each queries `_recent=true`
- **THEN** each sees only the cases they opened themselves
- **AND** a request carrying `_recentViews`, `_recentFor` or `_recentLens` cannot change that
- @e2e exclude the lens contract of the list API; the recent chip is its own scenario; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchQueryHandlerPersonalLensesTest::testRecentLensReadsTheCallersHistory and phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchQueryHandlerPersonalLensesTest::testAForgedHistoryIsStripped

### Requirement: The recent lens says why it is empty

Whenever `_recent=true` is asked, the list response SHALL carry `@self.lenses.recent` as `{"available": bool, "reason": string|null}`. When the lens cannot answer, `available` SHALL be `false`, the page SHALL be empty, and `reason` SHALL be one of `audit-trail-disabled` (the setting `retention.auditTrailsEnabled` is off), `anonymous` (no logged-in user) or `read-history-unavailable` (the history could not be read). With the audit trail off, the system SHALL NOT keep or read a shadow log.

#### Scenario: the audit trail is switched off

- **GIVEN** `retention.auditTrailsEnabled` is `false`
- **WHEN** a user queries `_recent=true`
- **THEN** the page is empty
- **AND** `@self.lenses.recent` is `{"available": false, "reason": "audit-trail-disabled"}`
- @e2e exclude the lens contract of the list API; the recent chip is its own scenario; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchQueryHandlerPersonalLensesTest::testRecentLensWithAuditOffIsEmptyAndSaysWhy and phpunit:OCA\OpenRegister\Tests\Unit\Service\Interaction\ReadHistoryServiceTest::testAuditOffIsAnEmptyLensWithAReason

#### Scenario: an anonymous caller

- **GIVEN** no logged-in user
- **WHEN** the caller queries `_recent=true`
- **THEN** the page is empty, never the whole register
- **AND** `@self.lenses.recent.reason` is `anonymous`
- @e2e exclude the lens contract of the list API; the recent chip is its own scenario; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SearchQueryHandlerPersonalLensesTest::testAnonymousRecentGetsAnEmptyPage and phpunit:OCA\OpenRegister\Tests\Unit\Service\Interaction\ReadHistoryServiceTest::testAnonymousIsAnEmptyLens

### Requirement: Only a person opening an object counts as recently opened

The `_recent` lens SHALL count an audit `read` row only when its cause is `person`, or empty for a row written before causes were recorded. A read the code makes on a person's behalf (a permission guard, a relation or reference lookup, a sub-resource of a page already opened, an agent tool, a data-management operation) SHALL be written with cause `lookup` and SHALL NOT appear in the person's recent list. A read inside an import, a rule, a migration or a scheduled job keeps its own cause and SHALL NOT appear either. The audit trail SHALL keep every one of these rows: excluding a read from the recent list SHALL NOT remove it from the audit trail.

#### Scenario: opening a case that resolves its client

- **GIVEN** audit trails are enabled and a user who has opened nothing
- **WHEN** the user opens case A, and rendering case A looks up its client B through `ObjectService::find()`
- **THEN** the user's `_recent=true` page holds case A and not client B
- **AND** the audit trail holds a `read` row for A with cause `person` and a `read` row for B with cause `lookup`
- @e2e exclude {which internal reads a page triggers depends on the schema's relations; the cause stamping is covered by WriteCauseTest and the call-site tests, the history filter by AuditTrailMapperReadHistoryTest against the migrated table}

#### Scenario: a guard before an action is not an open

- **GIVEN** a user who uploads a file to object A without opening it
- **WHEN** the file controller checks the user may read A
- **THEN** A is not on the user's `_recent=true` page
- **AND** the audit trail holds the guard's `read` row for A with cause `lookup`

#### Scenario: a read inside an import keeps its cause
@e2e exclude the read cause stamped inside an import is an internal audit column

- **GIVEN** an import running with cause `import`
- **WHEN** code inside it reads an object through a lookup site
- **THEN** the `read` row carries cause `import`, not `lookup`

### Requirement: Cross-table searches honour the recent lens like one schema

A `_recent=true` search over several schemas or registers, and one over no register or schema at all, SHALL return only the objects in the caller's read history, ordered by the latest read descending unless the caller gives `_order`, paged after that ordering, with `@self.viewedAt` on every object, exactly as a single-schema search does. The cross-table list response SHALL carry `@self.lenses.recent`.

#### Scenario: a dashboard tile over two schemas

- **GIVEN** a user who opened case A in schema `zaak`, then task B in schema `taak`, then case C in schema `zaak`
- **WHEN** the dashboard queries both schemas with `_recent=true`
- **THEN** the page holds C, B and A in that order, and no object the user did not open
- **AND** each carries `@self.viewedAt`
- **AND** the response carries `@self.lenses.recent.available` = `true`
- @e2e exclude {the cross-table paths are covered by MagicMapperRecentLensTest (UNION order keys, sequential merge, global `_ids` page) and MagicSearchHandlerIdsSqlTest; the e2e instance has no second schema with read history to spare}

#### Scenario: an explicit order wins

- **GIVEN** the same user and history
- **WHEN** the dashboard queries both schemas with `_recent=true` and `_order[@self.name]=asc`
- **THEN** the page holds the three objects ordered by name
- **AND** each still carries `@self.viewedAt`
- @e2e exclude {precedence rule; covered by MagicMapperRecentLensTest}

#### Scenario: the second page continues the history

- **GIVEN** a user whose history across two schemas holds five objects
- **WHEN** the user asks `_recent=true` with `_limit=2` and `_offset=2`
- **THEN** the page holds the third and fourth most recently read objects
- @e2e exclude {paging after ordering; covered by MagicMapperRecentLensTest}

### Requirement: Favourites became follows with notifications off

The upgrade that ships this change SHALL move every favourite into the follow table with notifications off and SHALL then drop the favourites table. When a user had both starred and followed an object, the follow SHALL keep notifications on.

#### Scenario: a favourite survives the upgrade as a quiet follow
@e2e exclude a database migration on upgrade

- **GIVEN** a user who starred case A and both starred and followed case B
- **WHEN** the instance upgrades
- **THEN** the user follows A with notifications off and B with notifications on, and `openregister_favourites` no longer exists

### Requirement: Being assigned an object follows it with notifications on

When a create or update sets the property a schema marks `x-openregister-role: assignee` to a Nextcloud user who may read the object, the system SHALL make that user follow the object with notifications on, switching an existing quiet follow on. A value that is not a Nextcloud user SHALL be skipped. A reassignment SHALL NOT unfollow the previous assignee. `WatcherService::followAssigned()` SHALL offer the same act to apps whose assignment is not an object property.

#### Scenario: a handler is assigned a case

- **GIVEN** a case schema whose `assignee` property carries `x-openregister-role: assignee`
- **WHEN** a case is saved with `assignee` set to `jan`, who may read it
- **THEN** `jan` follows the case with notifications on
- @e2e exclude {an event listener; asserted by AssigneeFollowListenerTest::testANewAssigneeFollowsWithNotificationsOn}

#### Scenario: a group in the assignee property is not a follower
@e2e exclude asserts the absence of a follow row for a group principal; no screen lists follows per principal

- **GIVEN** the same schema
- **WHEN** a case is saved with `assignee` set to the group id `behandelaars`
- **THEN** no follow is written

### Requirement: A list renders each extended object once

When a list read extends a reference (`_extend[]=caseType`), the system SHALL
render an extended object that has nothing further to extend once per list
answer and give every row that rendering, so a list of N rows pointing at one
object does not render that object N times. The answer SHALL be the same as
when each row rendered it. An extend that reaches further into the extended
object (`caseType.status`, `all`) SHALL still render per row.

#### Scenario: 100 cases of one case type
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** 100 cases that all reference the same case type
- **WHEN** a client reads `GET /api/objects/{register}/case?_limit=100&_extend[]=caseType`
- **THEN** every case carries the full case type
- **AND** the case type was rendered once for that answer

#### Scenario: A further extend still follows each row
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** cases whose status references a next status
- **WHEN** a client reads the list with `_extend[]=status&_extend[]=status.next`
- **THEN** each row's status is rendered for that row

### Requirement: A note can reply to another note on the same record

`POST /api/objects/{register}/{schema}/{id}/notes` SHALL accept an optional
`parentId` naming a note on the same object that the caller may see, and SHALL
store the reply as a Nextcloud comment with that parent. A parent on another
object, a missing parent, or a parent the caller may not see SHALL be refused
with 422. Every note returned SHALL carry `parentId`, null for a top-level
note, and `replyCount`.

#### Scenario: a colleague answers a question on a case
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a case handler who can read case `Z-2026-014`, with a note "Is the permit attached?" from a colleague
- **WHEN** the handler calls `POST /api/objects/zaken/zaak/{id}/notes` with `message: "Yes, see the files tab"` and the note's id as `parentId`
- **THEN** the answer carries the new note with that `parentId`
- **AND** `GET .../notes` returns the question with `replyCount` 1 and the reply with the question's id as `parentId`

#### Scenario: a reply cannot point at another record's note
@e2e exclude only a crafted request can name another record's note as parentId; the Reply action always targets this record

- **GIVEN** a note on case `Z-2026-015`
- **WHEN** the handler posts a reply on case `Z-2026-014` with that note's id as `parentId`
- **THEN** the answer is 422 with "The note you reply to is not on this record."

#### Scenario: replies outlive a deleted question

- **GIVEN** the question and its reply from the first scenario
- **WHEN** the colleague deletes the question
- **THEN** the reply is still listed, with `parentDeleted` true

### Requirement: A timeline entry may be for named groups only

A note or timeline entry SHALL accept `audienceGroups`, a list of Nextcloud
group ids. An entry with a non-empty list SHALL be internal, and a request
that also sets `visibility` to `public` SHALL be refused with 400. Only a
user with `update` on the object SHALL set or change the list, and a change
SHALL write an audit entry on the object with both lists. Every read path,
meaning the notes list, a single note, the merged activity feed, exports,
search and notifications about the entry, SHALL serve the entry only to a
reader who is a member of one of the groups. Instance admin SHALL NOT count
as membership. An entry served to nobody SHALL NOT be counted in a badge or
a total.

#### Scenario: a custodian reads an entry for the custodian group
@e2e exclude no screen sets audienceGroups, and a group-member reader needs a second user

- **GIVEN** an entry on a case with `audienceGroups: ["vertrouwenspersonen"]`
- **WHEN** a member of `vertrouwenspersonen` with read on the case opens its timeline
- **THEN** the entry is listed

#### Scenario: a handler does not see it, nor count it

- **GIVEN** the same entry and a handler with read on the case who is not in `vertrouwenspersonen`
- **WHEN** the handler opens the timeline, the notes list, the feed export or the tab badge
- **THEN** the entry is in none of them and no count includes it

#### Scenario: an entry for named groups cannot be public
@e2e exclude no screen writes audienceGroups or visibility; only a crafted request reaches the 400

- **GIVEN** a request that writes a note with `audienceGroups` and `visibility: public`
- **WHEN** it is sent
- **THEN** the response is 400 and nothing is written

### Requirement: A timeline entry has a kind that declares its own fields and follow-up (REQ-TER-001)

A timeline entry MAY carry a declared kind. A kind SHALL declare its own
properties, validated the way object properties are validated, and MAY
declare that entries of that kind carry a follow-up state of open or done
with who closed it and when. An entry with no kind SHALL behave as a plain
note.

#### Scenario: a contact moment carries a channel and a direction
@e2e exclude no screen writes or shows timeline entry kinds

- **GIVEN** a kind `contactmoment` declaring `channel` and `direction`
- **WHEN** an entry of that kind is written with both values
- **THEN** reading the entry returns them, validated

#### Scenario: a callback is open until somebody closes it
@e2e exclude no screen writes or closes entry-kind follow-ups

- **GIVEN** a kind declaring a follow-up state
- **WHEN** an entry of that kind is created and later closed
- **THEN** the entry reads done, with the closer and the time

#### Scenario: an entry with no kind is unchanged
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a note written with no kind
- **WHEN** it is read
- **THEN** it behaves exactly as before this change

### Requirement: An entry is pinned, and the inbound source is kept (REQ-TER-002)

An authorised user SHALL be able to pin an entry, which SHALL sort first
on the timeline and SHALL name who pinned it. For an entry created from an
inbound message, the raw source and its headers SHALL be stored beside the
rendered entry and SHALL be readable by anyone who may read the entry. The
detected language of an inbound message SHALL be recorded on the entry.

#### Scenario: four entries out of three hundred are found first
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a timeline of three hundred entries with four pinned
- **WHEN** it is read
- **THEN** the four come first, each naming who pinned it

#### Scenario: a disputed arrival date is settled by the headers
@e2e exclude no screen reads an inbound message's raw source

- **GIVEN** an entry created from an inbound e-mail
- **WHEN** a reader who may read the entry asks for the source
- **THEN** the raw message with its headers is returned

#### Scenario: the arrival language is on the entry
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an inbound message written in Polish
- **WHEN** the entry is read
- **THEN** the detected language is recorded on it

### Requirement: An administered reference pattern links a short code from any text (REQ-TER-003)

An administrator SHALL be able to declare a reference pattern and the
target it resolves to. Text on an object matching a declared pattern SHALL
render as a link to that target, and SHALL record a reference on both the
writing object and the referenced one. Removing the text SHALL remove the
reference.

#### Scenario: a case number written in a sentence becomes a link
@e2e exclude no screen declares reference patterns and the notes tab does not linkify codes

- **GIVEN** a declared pattern for case numbers
- **WHEN** a note reads "zie Z-2026-0044"
- **THEN** the code renders as a link and both objects hold the reference

#### Scenario: an undeclared pattern changes nothing

- **GIVEN** an instance declaring no pattern
- **WHEN** a note holds a code-shaped string
- **THEN** it renders as plain text
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notifications\Service\Timeline\ReferenceServiceTest::testAnInstanceThatDeclaresNoPatternChangesNothing

### Requirement: A note reaches related objects, and canned text is administered (REQ-TER-004)

An author SHALL be able to write one note onto several related objects at
once: one author, one text, an entry on each, each linked to the others.
Canned text blocks SHALL be administered, scoped to a register, a schema or
a group, and insertable into an entry with the same variable substitution
message templates use.

#### Scenario: one afstemmingsverslag on two cases
@e2e exclude no screen writes one note to several related objects

- **GIVEN** two related objects
- **WHEN** one note is written to both
- **THEN** each holds an entry with the same text, and each names the other

#### Scenario: a standard answer is inserted, not retyped
@e2e exclude no screen administers or inserts canned text blocks

- **GIVEN** an administered canned text block scoped to a schema
- **WHEN** a handler inserts it into an entry on an object of that schema
- **THEN** the text appears with its variables substituted

### Requirement: A mention subscribes the mentioned principal (REQ-TER-005)

Naming a principal in an entry SHALL notify them and SHALL add them as a
watcher of the object through the watcher primitive. A principal who may
not read the object SHALL NOT be subscribed and SHALL NOT be notified.

#### Scenario: the jurist is pulled in and stays in

- **GIVEN** a handler naming a colleague in a note
- **WHEN** the note is saved
- **THEN** the colleague is notified and is a watcher of the object
- @e2e exclude covered by tests/Unit/Notifications/Service/Timeline/EntryMentionServiceTest.php::testTheJuristIsPulledInAndStaysIn (phpunit)

#### Scenario: a mention cannot grant access

- **GIVEN** a principal who may not read the object
- **WHEN** they are named in an entry
- **THEN** they are neither notified nor subscribed
- @e2e exclude covered by tests/Unit/Notifications/Service/Timeline/EntryMentionServiceTest.php::testAMentionCannotGrantAccess (phpunit)

### Requirement: Each claiming app has its own comments entity collection (REQ-PCE-001)

For each app that claims a (register, schema) pair, the system SHALL
register a comments entity collection named for that app, from the same
listener that registers `openregister`, with a validation closure that
accepts only objects of that app's claimed pairs. The `openregister`
collection SHALL stay registered, and comments stored under it SHALL keep
resolving.

#### Scenario: a comment on a zaak is filed under the zaak app
@e2e exclude per-app comments collection registration needs a claiming app; the notes tab does not show the collection

- **GIVEN** an app claiming a register and schema
- **WHEN** a comment is created on one of its objects through its collection
- **THEN** it is accepted and attributed to that app

#### Scenario: a foreign object is refused by an app's collection
@e2e exclude the per-app collection's validation closure only meets a crafted comment for a foreign object

- **GIVEN** the same collection
- **WHEN** a comment names an object outside that app's claimed pairs
- **THEN** the validation closure refuses it

#### Scenario: existing comments still resolve
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** comments stored under the `openregister` collection
- **WHEN** they are read
- **THEN** they resolve as before

### Requirement: A collection carries a display name and does not change visibility (REQ-PCE-002)

Each registered collection SHALL carry a display name and an icon for
platform surfaces that list comment sources. A comment's readability SHALL
remain exactly the readability of the object it is on, whichever
collection it was filed under.

#### Scenario: the source is named for a person, not for a machine

- **GIVEN** a platform surface listing comment sources
- **WHEN** it renders an app's collection
- **THEN** the app's display name and icon are shown
- @e2e exclude the listing surface is Nextcloud core's comments UI, not an OpenRegister screen; the name and icon OpenRegister hands it are covered by tests/Unit/Service/CommentsCollectionCatalogTest.php::testEachCollectionCarriesTheAppsNameAndIcon (phpunit)

#### Scenario: the collection grants nothing

- **GIVEN** a user who may not read an object
- **WHEN** they read comments through that app's collection
- **THEN** they see none
- @e2e exclude covered by tests/Unit/Listener/CommentsEntityListenerAppCollectionsTest.php::testAnObjectTheUserMayNotReadIsRefusedByEveryCollection (phpunit) (an object the user's find cannot read is refused by every collection, the app's and the legacy one)

### Requirement: The record page shows one Follow control

OpenRegister's record page SHALL show, beside the record's title, one Follow control bound to `@self.watching`, with a notifications switch bound to `@self.watchNotify`, the follower count from `@self.watcherCount`, and no star. It SHALL call `PUT .../watch` (with `{"notify": bool}`) or `DELETE .../watch` for the current user, and SHALL revert the control with the server's message when the call fails.

#### Scenario: a user follows a record quietly from its page

- **GIVEN** a record the user may read and does not follow
- **WHEN** the user clicks Follow and then turns notifications off
- **THEN** `PUT .../watch` is sent with `{"notify": false}`, the control shows following without notifications, and a reload of the page still shows that

#### Scenario: a failed follow does not pretend

- **GIVEN** a record the user may read
- **WHEN** the user clicks Follow and the watch route answers with an error
- **THEN** the toggle returns to not following and the page shows the server's message

#### Scenario: following a record whose schema notifies nobody says so

- **GIVEN** a record whose schema has no notification rule that targets watchers
- **WHEN** the user hovers the Follow toggle
- **THEN** the toggle says that following adds the record to the Following list and sends no change notifications

### Requirement: The Tables page filters on following and recent

The Tables page SHALL offer quick filters Following and Recent that add `_watching=true` and `_recent=true` to the list query, combined with every other filter on the page, and SHALL show a follow column the user can toggle per row. It SHALL NOT offer a separate Favourites filter. While Recent is on, the list SHALL keep the order the lens returns.

#### Scenario: the open requests I follow

- **GIVEN** a user who follows three records of a schema, two of them with status `open` and one of those quietly
- **WHEN** the user filters the Tables page on that schema with status `open` and turns on Following
- **THEN** the list shows exactly those two records and the total says 2

### Requirement: The record read says whether the reader may change who follows it

When a read or list asks for `_extend=@self.can`, `@self.can` SHALL carry `manage` next to `update`: true exactly when the caller may change another user's following (the owner or an administrator, decided by the same `ObjectScopeResolver::admitsUnconditionally` call `WatcherService::requireManage` makes), never derived from the schema's RBAC rules (ADR-010 Rule 4), and false when the decision cannot be taken.

#### Scenario: the owner may add a colleague
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a record owned by `annemarie`
- **WHEN** `annemarie` reads it with `_extend=@self.can`
- **THEN** `@self.can` is `{"update": true, "manage": true}`

#### Scenario: an editor who does not own the record may not
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a record owned by `annemarie` that `jan` may update through the schema's RBAC rules
- **WHEN** `jan` reads it with `_extend=@self.can`
- **THEN** `@self.can.update` is true and `@self.can.manage` is false
- **AND** `PUT .../watchers/piet` by `jan` answers 403

#### Scenario: no extend, no marker
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** any record
- **WHEN** it is read without `_extend=@self.can`
- **THEN** the response carries no `@self.can`

### Requirement: A note carries a visibility, internal by default

A note SHALL accept `visibility` of `internal` or `public` on create and
update, defaulting to `internal` and reading as `internal` when absent. Only
a user with `update` on the object SHALL set or change it, and a change SHALL
write an audit entry on the object naming the note and both values.

#### Scenario: a note written without the flag is internal
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a note created with only a message
- **WHEN** it is read
- **THEN** `visibility` is `internal`

#### Scenario: making a note public is audited
@e2e exclude the notes tab has no visibility control; only the REST API sets it

- **GIVEN** an internal note and a user with `update`
- **WHEN** the user sets `visibility` to `public`
- **THEN** the object's audit trail gains an entry naming the note, `internal` and `public`

#### Scenario: a reader cannot flip the flag

- **GIVEN** a user with `read` but not `update` on the object
- **WHEN** the user tries to set `visibility`
- **THEN** the response is 403 and the note is unchanged

### Requirement: Notes accept a bounded Markdown subset rendered sanitised

A note SHALL accept a Markdown subset (headings, emphasis, lists, links),
SHALL be stored as Markdown, and SHALL be rendered through a sanitiser so
that raw HTML is escaped. When the Nextcloud Text app is present the leaf
SHALL offer its editor; otherwise a Markdown textarea.

#### Scenario: a heading renders and a script tag does not

- **GIVEN** a note whose body is `# Contact\n<script>x()</script>`
- **WHEN** the note is rendered on the object
- **THEN** the heading "Contact" renders as a heading and the script tag appears as escaped text

### Requirement: A note can be locked and a locked note is immutable

The author of a note, or a user with `manage` on the object, SHALL be able
to lock it. A locked note SHALL refuse edit and delete for every user with
status 423, SHALL display who locked it and when, and SHALL NOT be
unlockable. Locking SHALL write an audit entry on the object.

#### Scenario: an edit on a locked note is refused

- **GIVEN** a note locked by its author
- **WHEN** an admin tries to edit its body
- **THEN** the request is refused with 423 and the body is unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\NoteServiceLockTest::testALockedNoteCannotBeEditedEvenByItsAuthor

#### Scenario: a reader cannot lock

- **GIVEN** a user with read scope on the object who did not write the note
- **WHEN** they try to lock it
- **THEN** the request is refused with 403
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\LockHandlerUpdatePermissionTest::testAReaderWithoutUpdatePermissionCannotLock

### Requirement: An object's notes export as a journal sheet

The system SHALL export every note of one object, in chronological order,
with author, time and lock state, as a PDF through the existing PDF export
format and as Markdown.

#### Scenario: the sheet lists notes in order with their lock state
@e2e exclude no screen offers the journal-sheet export

- **GIVEN** an object with three notes of which the second is locked
- **WHEN** the journal sheet is exported as Markdown
- **THEN** the document lists the three notes in chronological order and marks the second as locked with the locker's name

## Non-Functional Requirements

- **Performance**: Task listing MUST complete within 2 seconds for objects with up to 50 tasks. Note listing MUST complete within 1 second for objects with up to 200 notes. File listing MUST complete within 1 second.
- **Security**: All interaction operations MUST respect the parent object's RBAC. No interaction endpoint SHALL be accessible without valid authentication (enforced via `@NoAdminRequired` annotations on controllers).
- **Compatibility**: X-OPENREGISTER-* properties MUST NOT break standard CalDAV clients. Notes MUST be viewable through Nextcloud's native Comments UI where applicable. Tasks MUST be visible in Nextcloud's Tasks app.
- **Reliability**: Cleanup failures during object deletion MUST be logged but MUST NOT block the deletion. Individual task/note deletion failures MUST NOT prevent other cleanup operations from proceeding.
- **Scalability**: The in-memory task filtering approach is adequate for typical use (up to 1,000 calendar objects per user). For deployments with very large calendars, a CalDAV REPORT query or indexed storage SHOULD be considered as a future optimization.

---

## Architecture Overview

```
+--------------------------------------------------+
|  App Frontend (Procest, Pipelinq, etc.)          |
|  - Simple JSON REST calls                        |
+------------------+-------------------------------+
                   |
                   | /api/objects/{register}/{schema}/{id}/tasks
                   | /api/objects/{register}/{schema}/{id}/notes
                   | /api/objects/{register}/{schema}/{id}/files
                   |
+------------------v-------------------------------+
|  OpenRegister Convenience API                     |
|  - TasksController  -> TaskService                |
|  - NotesController  -> NoteService                |
|  - FilesController  -> FileService                |
|  - TagsController                                 |
+--------+------------------+-----------+----------+
         |                  |           |
+--------v--------+ +------v---------+ +v-----------------+
| Nextcloud       | | Nextcloud      | | Nextcloud        |
| CalDAV (sabre)  | | Comments       | | Files            |
| CalDavBackend   | | ICommentsManager| | IRootFolder      |
| VTODO items     | | objectType:    | | Object folders   |
| + X-OPENREG-*   | | openregister   | |                  |
| + LINK (9253)   | | objectId: uuid | |                  |
+-----------------+ +----------------+ +------------------+

Event Flow:
+-------------------------------------------------+
| ObjectDeletedEvent -> ObjectCleanupListener      |
|   - NoteService::deleteNotesForObject()          |
|   - TaskService::getTasksForObject() + delete    |
|   - File cleanup                                 |
+-------------------------------------------------+

Comments Registration:
+-------------------------------------------------+
| CommentsEntityEvent -> CommentsEntityListener     |
|   - Registers objectType "openregister"          |
|   - Validates UUIDs via MagicMapper::find()      |
+-------------------------------------------------+
```

---

## Linking Model

### CalDAV Task Linking (X-Properties)

Each VTODO created through OpenRegister MUST include:

| Property | Value | Purpose |
|----------|-------|---------|
| `X-OPENREGISTER-REGISTER` | Register ID (integer) | Identifies the register |
| `X-OPENREGISTER-SCHEMA` | Schema ID (integer) | Identifies the schema |
| `X-OPENREGISTER-OBJECT` | Object UUID (string) | Identifies the object |

Additionally, each VTODO SHOULD include an RFC 9253 LINK property:

```ics
LINK;LINKREL="related";LABEL="{object title}";VALUE=URI:
 /apps/openregister/api/objects/{register}/{schema}/{objectUuid}
```

### Comments Note Linking

Comments use Nextcloud's native system with:
- `objectType`: `"openregister"`
- `objectId`: The OpenRegister object UUID

### File Linking

Files are stored in Nextcloud's filesystem and linked to objects via the object's folder structure, managed by `FileService`.

---

## Implementation Status

- **Fully implemented**: TaskService, TasksController, NoteService, NotesController, CommentsEntityListener, ObjectCleanupListener, FilesController, TagsController
- **Known limitation**: Note deletion does not enforce author/admin authorization
- **Known limitation**: Task assignee field is not included in API responses
- **Known limitation**: No unified timeline endpoint (individual sub-resource endpoints only)
- **Future enhancement**: Fire typed interaction events (`nl.openregister.object.note.created`, etc.) via IEventDispatcher
- **Future enhancement**: Register interactions in the Nextcloud Activity stream via `OCP\Activity\IManager` / `IProvider`
- **Future enhancement**: Interaction count badges on object list views via EntityRelation tracking

---

## Nextcloud OCP Interfaces Used

| Interface | Used By | Purpose |
|-----------|---------|---------|
| `OCA\DAV\CalDAV\CalDavBackend` | TaskService | CalDAV VTODO CRUD operations |
| `OCP\Comments\ICommentsManager` | NoteService | Comment CRUD operations |
| `OCP\Comments\CommentsEntityEvent` | CommentsEntityListener | Entity type registration |
| `OCP\EventDispatcher\IEventDispatcher` | Application, listeners | Event dispatch and handling |
| `OCP\IUserSession` | TaskService, NoteService | Current user context |
| `OCP\IUserManager` | NoteService | Display name resolution |
| `OCP\Files\IRootFolder` | FileService, FilesController | File storage operations |
| `Sabre\VObject\Reader` | TaskService | iCalendar VTODO parsing |

---

## Standards and References

- RFC 5545 (iCalendar) for VTODO format
- RFC 9253 (iCalendar LINK property) for object linking in VTODOs
- CloudEvents v1.0 for interaction event format
- Nextcloud Comments API (`ICommentsManager`)
- Nextcloud CalDAV backend (`CalDavBackend`)
- Nextcloud Activity API (`IManager`, `IProvider`) for future activity stream integration
- Sabre VObject library for iCalendar parsing
