## MODIFIED Requirements

### Requirement: A task's own fields can be edited by the people working it

`PATCH /api/flow-tasks/{uuid}` SHALL change the `title`, `description`, `dueAt`, `priority` and `metadata` it is given and
nothing else. `metadata` SHALL be merged key by key: each key the edit names is set, a key set to null is removed, and
keys the edit does not name are kept. The keys the flow sets and the engine enforces (`outcomes`, `form`, `upload`,
`completeVia`, `consumedAt`, `consumedBy`, `cycle`) SHALL NOT be set or removed by an edit. The caller SHALL be the assignee, a member of the candidate pool or an
administrator, checked before anything is written; any other caller SHALL be refused (403 when they may read the task,
404 otherwise) with the task unchanged and the denial audited. An unknown field, an emptied title, a due date that is not
an ISO date or lies after the expiry, a priority on no known scale and a `metadata` value that is not a map of keys or that names one of the engine's
keys SHALL be refused with 400. A change SHALL be audited as `edit`, naming the changed fields, in the same transaction.

#### Scenario: The assignee moves the due date

- **GIVEN** a task assigned to alice
- **WHEN** alice sends `{ "dueAt": "2026-10-28", "priority": "high" }`
- **THEN** the task has that due date and priority, and its trail has an `edit` entry naming both fields
- @e2e exclude a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditTest::testAnEditIsWrittenAndAudited (due date and priority written, one edit entry naming both)

#### Scenario: A stranger is refused

- **GIVEN** a task assigned to alice in the pool `reviewers`
- **WHEN** mallory, in neither, sends `{ "title": "Mine now" }`
- **THEN** nothing is written and the denial is audited
- @e2e exclude {a stranger's edit refused with an audited denial is a flow-tasks API contract with no edit screen to drive; PHPUnit TaskEditTest::testARefusedEditLeavesTheTaskUnchanged and ::testTheRequesterAWatcherAndAStrangerMayNotEdit}

#### Scenario: An edit merges metadata keys into the task

- **GIVEN** an open task whose metadata holds `route` and `legacyRef`
- **WHEN** an edit sends `{ "metadata": { "processedAt": "2026-12-29T10:00:00+00:00" } }`
- **THEN** the task's metadata holds `route`, `legacyRef` and `processedAt`
- @e2e exclude {a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditMetadataTest::testAnEditMergesMetadataKeysIntoTheTask}

#### Scenario: A metadata key set to null is removed

- **GIVEN** a task whose metadata holds `route` and `extensionRequestedAt`
- **WHEN** an edit sets `metadata.extensionRequestedAt` to null
- **THEN** the key is gone and `route` is unchanged
- @e2e exclude {a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditMetadataTest::testAMetadataKeySetToNullIsRemoved}

#### Scenario: A metadata edit that is not a map is refused

- **GIVEN** any task
- **WHEN** an edit sends `metadata` as a string, a number or a list
- **THEN** the edit is refused and nothing is written, the other fields of the same edit included
- @e2e exclude {a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditMetadataTest::testMetadataThatIsNotAMapIsRefused}

#### Scenario: An edit may not change the keys the engine enforces

- **GIVEN** a task whose flow offers only the outcome `received` (`metadata.outcomes`)
- **WHEN** its assignee sends `{ "metadata": { "outcomes": ["approved"] } }`, or sets `outcomes` to null
- **THEN** the edit is refused and the task keeps its outcomes, so it can still only be completed as `received`
- @e2e exclude {a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditMetadataTest::testTheEnginesOwnKeysAreRefused}
