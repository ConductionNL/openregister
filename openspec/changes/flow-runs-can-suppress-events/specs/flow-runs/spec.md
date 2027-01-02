# Delta: flow-runs

## ADDED Requirements

### Requirement: A flow or a run can declare that its writes suppress events
A flow SHALL declare `suppressEvents: true` on its trigger step's config to make every run quiet, and a run SHALL be made quiet by starting it with `context.suppressEvents: true`. A quiet run SHALL execute each step inside the quiet-write scope, and SHALL pass the flag to its later slices and to the sub-flow runs it starts. A flow that declares nothing SHALL write as before.

#### Scenario: A reconcile flow declares it
- GIVEN a flow whose trigger step has `suppressEvents: true`
- WHEN a step of its run creates an object
- THEN the `ObjectCreatedEvent` reports `isQuiet()` true
- @e2e exclude {engine seam; PHPUnit FlowRunEventsTest::testAFlowWhoseTriggerDeclaresItWritesQuietly}

#### Scenario: One run of the regular poll is a resync
- GIVEN a scheduled flow without the declaration
- WHEN it is run by hand with `context.suppressEvents: true`
- THEN its writes are quiet, and its scheduled runs are not
- @e2e exclude {engine seam; PHPUnit FlowRunEventsTest::testARunStartedWithTheFlagWritesQuietly, testAFlowWithoutTheDeclarationNotifies}

#### Scenario: A sub-flow inherits it
- GIVEN a quiet run that starts a sub-flow whose trigger declares nothing
- WHEN the sub-flow writes
- THEN its writes are quiet
- @e2e exclude {engine seam; PHPUnit FlowRunEventsTest::testASubFlowRunInheritsTheFlagFromItsParent}

#### Scenario: Only a trigger step declares it
- GIVEN `suppressEvents` on a step that is not a trigger
- WHEN the flow is checked
- THEN the key is refused as unknown on a node that declares its keys
- @e2e exclude {preflight; PHPUnit FlowNodePreflightBranchesTest::testSuppressEventsPassesOnATriggerStep}
