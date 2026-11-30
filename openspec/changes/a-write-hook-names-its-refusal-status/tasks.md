# Tasks: a-write-hook-names-its-refusal-status

- [x] 1.1 `ObjectsController::hookWriteRefusal()`: 422, or a hook's `errors.status` from 400 to 499; used by `writeRefusal()` after the held-change answer
  - Test: ObjectsControllerHeldChangeTest::testAHookThatNamesAClientErrorStatusGetsIt, ::testAStatusThatIsNotAClientErrorKeeps422 (red on main); every ObjectsController test (1050) green
- [ ] 1.2 integriq's identifier guard live: a second object with a taken identifier answers 409 (integriq lane)
