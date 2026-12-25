# Tasks

- [x] 1. `FlowRun::failedWrites()`, `FlowRunTerminalEvent::getFailedWrites()`/`withFailedWrites()`, the contract takes a `FlowRunEnding`; tests (`FlowRunFailedWritesTest`, `EntityEventPublisherDirectTest`, `TaskSideMappersTest`).
- [x] 2. integriq's `FlowRunCursorListener` holds the cursor when a completed run has failed writes, with a test (its stub of the event gets the accessor). Done in integriq main: `lib/EventListener/FlowRunCursorListener.php`, `FlowRunCursorListenerTest::testACompletedRunWithFailedWritesHoldsTheCursor`.
