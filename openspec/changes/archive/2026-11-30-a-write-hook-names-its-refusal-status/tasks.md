# Tasks: a-write-hook-names-its-refusal-status

- [x] 1.1 `ObjectsController::hookWriteRefusal()`: 422, or a hook's `errors.status` from 400 to 499; used by `writeRefusal()` after the held-change answer
  - Test: ObjectsControllerHeldChangeTest::testAHookThatNamesAClientErrorStatusGetsIt, ::testAStatusThatIsNotAClientErrorKeeps422 (red on main); every ObjectsController test (1050) green
- [x] 1.2 integriq's identifier guard live: a second object with a taken identifier answers 409 (integriq lane)
  - Verified 30 Nov 2026 on NC 34 + PostgreSQL 16, with OR main 43db8a43 and integriq development.
  - `POST /api/objects/integriq/organisation_identifier_binding` with an active `body`: 201.
  - A second `POST` with the same `body`: 409, and the hook's errors come back unchanged (`code: organisation_identifier_body_taken`, `status: 409`, `existing: <first uuid>`).
