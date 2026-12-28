# flow-execution-history

## ADDED Requirements

### Requirement: Every node execution is recorded as a row

The system SHALL record one row per node execution in a native table
(`oc_openregister_flow_run_steps`), carrying at least the run it belongs to, the flow
id, the node id, the node type, its sequence in the walk, its status, when it started
and finished, its output, and its error when it failed. Per-node history SHALL be
queryable without loading or parsing a run's aggregate log.

#### Scenario: A completed run has one step row per node executed
- **WHEN** a flow of four connected nodes runs to completion
- **THEN** four step rows exist for that run, their sequence reflects the walk order, and each carries the output its node produced.

#### Scenario: A failing node is queryable by node and type
- **WHEN** one node of a run throws
- **THEN** its step row records status failed with the error message, the surrounding steps keep their own statuses, and the failed step is findable by querying on node id or node type without reading the run's log.
- @e2e exclude {a persistence contract with no screen of its own; asserted by phpunit:Service\Flow\FlowStepHistoryTest::testAFailedNodeKeepsItsOwnStatusErrorAndType (the failed row carries status failed, its error, node id and node type; its neighbours keep completed) and phpunit:Db\FlowRunStepMapperSequenceTest::testFindByNodeTypeReadsTheNewestStepsOfThatTypeAndStatus (steps are read by node type and status without the run log)}

#### Scenario: A resumed run keeps its earlier steps
- **WHEN** a run suspends on a wait node and later resumes
- **THEN** the steps recorded before the suspension are still present, and the steps after it are appended rather than replacing them.
- @e2e exclude {a persistence contract with no screen of its own; asserted by phpunit:Service\Flow\FlowStepHistoryTest::testAResumedRunAppendsAfterItsEarlierStepsAndRemovesNone (after steps 0-2 the resumed walk records sequences 3 and 4 by insert; no step is deleted or updated)}

### Requirement: Flow log retention is an administrator setting

The system SHALL expose a flow-log retention period as an **administrator** app
setting, defaulting to **31 days**. It SHALL NOT be a personal setting. Runs and
their step rows older than the effective retention period SHALL be deleted by a
scheduled sweep.

#### Scenario: The default applies when unset
- **WHEN** no retention value has been configured
- **THEN** the effective retention period is 31 days.
- @e2e exclude covered by tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php::testTheDefaultIsThirtyOneDays and tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php::testANonPositiveSettingFallsBackToTheDefault (phpunit; no setting sweeps at 31 days)

#### Scenario: Expired history is swept
- **WHEN** the retention sweep runs and a completed run is older than the effective retention period
- **THEN** that run and all of its step rows are deleted.
- @e2e exclude covered by tests/Unit/BackgroundJob/FlowRunRetentionJobTrailTest.php::testBothPassesSweepAndPurgeAndTheTotalIsLogged (phpunit; every swept run's step rows are purged after it) and tests/Unit/Db/FlowRunMapperActiveStatusGoldenTest.php::testPruneBefore (phpunit; terminal runs older than the cutoff are deleted)

#### Scenario: Retention is not personally configurable
- **WHEN** a non-administrator opens their personal settings
- **THEN** no flow-log retention control is offered.
- @e2e exclude {the absence of a personal settings page; asserted by phpunit:Architecture\FlowRunRetentionIsNotPersonalTest::testTheAppDeclaresNoPersonalSettings, Architecture\FlowRunRetentionIsNotPersonalTest::testOnlyTheSettingsHandlerWritesTheRetentionKey and Architecture\FlowRunRetentionIsNotPersonalTest::testTheSettingsSaveIsAdminOnly}

### Requirement: Retention is overridable per flow, in both directions

A flow MAY declare its own retention period, which SHALL take precedence over the
administrator default for that flow's runs. The override SHALL be permitted to be
both **shorter** and **longer** than the default. A flow that declares no override
SHALL follow the administrator setting, and SHALL continue to follow it when that
setting later changes.

#### Scenario: A shorter override is honoured
- **WHEN** the administrator default is 31 days and a flow declares 7
- **THEN** that flow's runs are swept once they exceed 7 days, while other flows' runs survive to 31.
- @e2e exclude covered by tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php::testAShorterOverrideIsSweptSeparately (phpunit; the flow leaves the 31-day pass and is swept at 7) and tests/Unit/Db/FlowTest.php::testAShorterOverrideWins (phpunit)

#### Scenario: A longer override is honoured
- **WHEN** the administrator default is 31 days and a flow declares 365
- **THEN** that flow's runs survive past 31 days and are swept once they exceed 365.
- @e2e exclude covered by tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php::testALongerOverrideIsSweptSeparately (phpunit; the flow leaves the 31-day pass and is swept at 365) and tests/Unit/Db/FlowTest.php::testALongerOverrideWins (phpunit)

#### Scenario: An unset override tracks the administrator setting
- **WHEN** a flow declares no override and the administrator changes the default from 31 to 14
- **THEN** that flow's runs are thereafter swept at 14 days without editing the flow.
- @e2e exclude covered by tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php::testAFlowWithoutAnOverrideTracksTheInstanceSetting and tests/Unit/Db/FlowTest.php::testAnUnsetOverrideTracksAChangedDefault (phpunit; a flow without override follows 31 then 14)
