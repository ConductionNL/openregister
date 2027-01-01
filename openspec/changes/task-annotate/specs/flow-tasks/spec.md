## ADDED Requirements

### Requirement: A terminal task can be annotated with metadata by its requester
The task engine SHALL offer an `annotate` verb that merges metadata keys into a task in a terminal state without moving its state. It SHALL accept only metadata, remove a key set to null, refuse the engine's own keys (`outcomes`, `form`, `upload`, `completeVia`, `consumedAt`, `consumedBy`, `cycle`), refuse an open task with a conflict, admit only the task's requester or an administrator, and write the change with an `annotate` audit entry in one transaction.

#### Scenario: The requester annotates a terminal task
- GIVEN a completed task whose metadata holds `route`
- WHEN its requester annotates it with `processedAt`
- THEN the task's metadata holds `route` and `processedAt`, its state is unchanged, and an `annotate` audit entry names the changed keys
- @e2e exclude {a task engine verb with no screen of its own; asserted by phpunit:Service\Task\TaskAnnotateTest::testTheRequesterAnnotatesATerminalTask}

#### Scenario: An open task is edited, not annotated
- GIVEN an open task
- WHEN it is annotated
- THEN the call is refused with a conflict and nothing is written
- @e2e exclude {a task engine verb with no screen of its own; asserted by phpunit:Service\Task\TaskAnnotateTest::testAnOpenTaskIsRefused}

#### Scenario: The engine's own keys are refused
- GIVEN a terminal task
- WHEN an annotation sets or removes one of the engine's own keys
- THEN it is refused with a validation error and nothing is written
- @e2e exclude {a task engine verb with no screen of its own; asserted by phpunit:Service\Task\TaskAnnotateTest::testARefusedAnnotationWritesNothing}

#### Scenario: Only the requester or an administrator annotates
- GIVEN a terminal task requested by rita and assigned to alice
- WHEN alice or a stranger annotates it
- THEN the call is refused, the denial is audited, and the metadata is unchanged
- @e2e exclude {a task engine verb with no screen of its own; asserted by phpunit:Service\Task\TaskAnnotateTest::testOnlyTheRequesterOrAnAdministratorAnnotates}
