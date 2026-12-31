## ADDED Requirements

### Requirement: A task that ended expired accepts a late answer

A task whose outcome is `expired` SHALL be reopened and completed as `received` when its assignee answers through `completeLate`, so the task stays the only record. Any other terminal task SHALL stay closed.

@e2e exclude a task-service verb with no route or screen yet (this story adds none); asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Task\TaskServiceLateAnswerTest

#### Scenario: A late answer completes an expired task

- **GIVEN** a task whose outcome is `expired`
- **WHEN** the assignee answers it through the new verb
- **THEN** the task is reopened and completed as `received` with the answer, and the history shows the expiry, the reopening and the completion

#### Scenario: Other terminal tasks stay closed

- **GIVEN** a task that ended `received`, `cancelled` or `rejected`
- **WHEN** the verb is called
- **THEN** it is refused with the same `TaskConflictException` as today

#### Scenario: Only the assignee or someone with the task's rights may do it

- **GIVEN** a caller without rights on the task
- **WHEN** the verb is called
- **THEN** it is refused as any other task write
