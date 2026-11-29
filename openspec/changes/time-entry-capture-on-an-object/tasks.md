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

## 3. Live
- [ ] 3.1 Newman: capture on a sandbox with TimeManager installed (task found, task created, 409, replay); rows visible in TimeManager's own UI
- [ ] 3.2 pipelinq `time-entry-mobile-offline` 2.1-2.5 wire the nextcloud-vue capture widget to this route
