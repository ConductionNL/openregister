---
kind: code
depends_on: []
---

# Proposal: time-entry-capture-on-an-object

## Why

pipelinq's mobile time capture (pipelinq `time-entry-mobile-offline` 2.1-2.4, board PqMobiel) records
work as a start, a duration and a note while offline, then sends it when the device is back online.
OpenRegister's time-tracker leaf could link an existing TimeManager entry to an object and create a
client, but it could not write a time entry. A capture therefore had nowhere to go.

Decision 29 Nov 2026 (FINISH-ORDER DECISIONS, option a): OpenRegister adds
`POST .../time-tracker/time` with `{start, durationMinutes, note, idempotency key}`. It writes the entry
onto the task linked to the object. When the object has no task, it creates one named after the object
under a project 'Pipelinq' of the object's linked client and links it. The work goes through the
integrator as an OpenRegister spec and code PR, then the nextcloud-vue capture widget, then pipelinq 2.1-2.5.

## What changes

1. A new route `POST /api/objects/{register}/{schema}/{id}/time-tracker/time` on
   `TimeTrackerLinksController::captureTime()`. It runs behind the same object resolution and
   TimeManager check as the other time-tracker routes.
2. `TimeEntryCaptureService` books the entry in one transaction. It writes the task (and the
   project, when needed) and the time row into TimeManager's own tables, the way TimeManager writes
   them: owner, uuid, `Y-m-d H:i:s` UTC timestamps, and a commit row, so TimeManager's sync clients
   see the change. It links the new task and the new time entry to the object.
3. An idempotency key, sent as the `Idempotency-Key` header or as `idempotencyKey` in the body, makes a
   resend answer the first link without writing again. This uses the store the generic
   integration create uses (`IntegrationCreateIdempotency`, scope `integration:time-tracker:<r>/<s>/<uuid>`).

## Out of scope

- The capture widget (nextcloud-vue) and the pipelinq screens.
- Editing or deleting a time entry from OpenRegister. TimeManager stays the place for that.
