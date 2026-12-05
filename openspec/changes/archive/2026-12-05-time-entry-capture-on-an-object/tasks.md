# Tasks: time-entry-capture-on-an-object

## 1. Capture
- [x] 1.1 `Service/CapturedTime`: start (ISO 8601, UTC), durationMinutes 1-1440, note, project (default `Pipelinq`); 400 otherwise
  - Test: CapturedTimeTest
- [x] 1.2 `Service/TimeManagerRows`: live-row check per owner, project by exact name, commit rows, inserts with owner/uuid/timestamps/commit as TimeManager writes them
  - Test: TimeManagerRowsTest
- [x] 1.3 `Service/TimeEntryCaptureService`: book on the caller's linked task; else create task (and project) under the linked client and link it; else 409; one transaction
  - Test: TimeEntryCaptureServiceTest (task found, task created under an existing and a missing project, 409 with rollback, failed write rolls back, 401, 503)

## 2. Endpoint
- [x] 2.1 Route `timeTrackerLinks#captureTime` (`POST .../time-tracker/time`) and `TimeTrackerLinksController::captureTime()` behind the object resolution and the TimeManager check
- [x] 2.2 `Controller/Support/TimeCaptureEndpoint`: idempotency key from the header or the body, replay with `Idempotent-Replayed`, 409 on a reused key
  - Test: TimeTrackerLinksControllerCaptureTimeTest, TimeTrackerLinksControllerA24GoldenTest (501 before resolving, 404)

- [x] 2.3 Found live (3.1): the idempotency lock path `openregister/form-submit-key/<sha256>` (93 characters) overflowed `file_locks.key` (varchar 64) on every instance without memcache.locking, so every keyed create failed. `FormIdempotencyStore::lockPath()` is now 64 characters at most
  - Test: FormIdempotencyStoreBehaviourTest::testTheLockPathFitsTheDatabaseLockColumn (red before)
- [x] 2.4 Found live (3.1): TimeManager lists rows by `status != 'deleted'`, which a NULL status never passes, so rows OpenRegister wrote (also the client `/time-tracker/new` creates) were invisible in TimeManager. Every row now gets `status` '' and a new project or task `billable` true, as TimeManager's own inserts do
  - Test: TimeManagerRowsTest, TimeEntryCaptureServiceTest, TimeTrackerLinkServiceGoldenTest (client insert golden re-recorded: one added `status` parameter)

## 3. Live
- [x] 3.1 Live pass on a sandbox: Nextcloud 34.0.6 on PostgreSQL 16, TimeManager 0.3.27, OpenRegister from this branch. No task or client: 409. Duration 0: 400. Client linked, capture with Idempotency-Key: 201, project `Pipelinq` and task named after the object created and linked. Same key and body: 201 `Idempotent-Replayed: true`, no second row. Same key, other body: 409. Second capture with the key in the body: 201 on the same task. Times stored in UTC (`10:15+01:00` gives `09:15`-`10:00`). TimeManager's own times page for the task shows the client, project, task and both entries; one commit row per capture
- [x] 3.2 Newman collection `tests/integration/openregister-time-capture.postman_collection.json` (`time-capture` in `tests/newman/run-all.sh`). Without TimeManager it asserts the 501 and skips the rest; with TimeManager it walks 3.1. Run on the 3.1 sandbox: 16 requests, 19 assertions, 0 failed with TimeManager (twice); 9 assertions, 0 failed with TimeManager disabled

## Follow-up (tracked in pipelinq, not landed by this change)
- pipelinq `time-entry-mobile-offline` 2.1-2.5 wire the nextcloud-vue capture widget to this route. Those tasks live in pipelinq's own change; this OpenRegister change is done when the route is (3.1, 3.2).
