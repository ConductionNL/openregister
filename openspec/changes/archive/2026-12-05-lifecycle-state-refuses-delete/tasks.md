# Tasks: lifecycle-state-refuses-delete

- [x] 1 `lib/Listener/StateDeleteGuardListener.php`, registered on `ObjectDeletingEvent` beside the frozen-object guard.
- [x] 2 `LifecycleStateValidator::refusesDeleteErrors()` and three golden cases.
- [x] 3 `tests/Unit/Listener/StateDeleteGuardListenerTest.php`.
- [x] 4 Live: a dossiq beschikking declaring `refusesDelete` on `signed` refuses the soft and the permanent DELETE through the object API with 409 and the declared message, with dossiq's own guard switched off; a draft deletes (204).
