# flow-iteration Specification

## Purpose

How a flow loops: `openregister.iterate` declares a region that runs once per batch until its source is exhausted, accumulates every page, fails a loop that cannot converge unless stopping was chosen, and is refused at save time when unusable. Synced from change flow-sync-decomposition (archived 2026-12-05).

## Requirements

### Requirement: A loop is a declared region, not a drawn cycle

The engine SHALL provide a node type `openregister.iterate` that owns a `source`
step and an ordered `body` chain, and runs the body once per batch the source
produces.

Loop membership SHALL be declared data, not inferred from graph topology. A
client SHALL be able to determine which steps belong to a loop without tracing
edges, so an authoring surface can render the loop as a region rather than as an
edge that happens to point backwards.

#### Scenario: Membership is readable without tracing
- **WHEN** a flow containing an iterate step is read
- **THEN** the steps inside the loop are listed on the loop itself, and no edge direction has to be interpreted to know which steps repeat.

#### Scenario: The body runs once per batch
- **WHEN** a source produces three batches and the body is a single step
- **THEN** that step runs three times, once per batch.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Nodes\IterateNodeTest::testItRunsTheBodyOncePerBatchAndAccumulates

#### Scenario: The whole body chain runs, in order
- **WHEN** a loop body declares three steps
- **THEN** all three run per iteration, in the declared order.
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/IterateNodeTest.php::testTheWholeBodyChainRunsInOrder (phpunit)

### Requirement: Iteration terminates on an exhausted source

A loop paging by index (the default, `paging: index`) SHALL stop when its source produces no items. This SHALL be its only termination signal, so that pagination requires no separate concept: a page past the end is an empty batch.

The source SHALL receive its iteration index, so it can request the correct page.

A loop paging by cursor (`paging: cursor`) SHALL instead stop after the page its source calls the last (REQ-FRSP-004).

#### Scenario: An exhausted source ends the loop
- **WHEN** a source returns items for pages 0..2 and nothing for page 3
- **THEN** the loop ends after page 2 and the body ran exactly three times.
- @e2e exclude loop behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\IterateNodeTest::testItRunsTheBodyOncePerBatchAndAccumulates

#### Scenario: An immediately-empty source runs the body not at all
- **WHEN** a source returns nothing on its first call
- **THEN** the body does not run, and the step completes with no items.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Nodes\IterateNodeTest::testAnEmptySourceRunsTheBodyNotAtAll

#### Scenario: The source can page
- **WHEN** a source is called across several iterations
- **THEN** each call receives an iteration index, increasing from zero.
- @e2e exclude loop behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\IterateNodeTest::testTheSourceSeesItsIterationIndex

### Requirement: Items accumulate across iterations

A loop SHALL return every item produced across all its iterations, not only
those of the final pass.

Returning only the last batch would discard all earlier work while still
reporting the step as completed — a silent loss indistinguishable from a source
that only ever had one page.

#### Scenario: Every page survives
- **WHEN** a loop runs over three pages of one item each
- **THEN** the step returns three items.
- @e2e exclude loop behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\IterateNodeTest::testItRunsTheBodyOncePerBatchAndAccumulates

### Requirement: A loop that cannot converge fails

Every loop SHALL carry an iteration limit, defaulting to a bounded value rather
than to unlimited. On reaching the limit with the source still producing, the run
SHALL fail by default, naming the limit.

A loop MAY declare that it stops and keeps what it gathered instead, but this
SHALL be an explicit choice. Silently stopping SHALL NOT be the default: a
truncated result that reports success is indistinguishable from a complete one.

#### Scenario: Overrun fails by default
- **WHEN** a source never runs out and the loop declares a limit of five
- **THEN** the run fails with a message naming the limit, rather than ending quietly.
- @e2e tests/e2e/ci/flow-repeat-step-checks.spec.ts

#### Scenario: Stopping is available but must be chosen
- **WHEN** a loop declares that it stops on limit
- **THEN** it returns the items gathered so far and the run continues.
- @e2e tests/e2e/ci/flow-repeat-step-checks.spec.ts

### Requirement: An unusable loop is refused at save time

A loop with no source, an empty body, a body step without a type, or a
non-positive limit SHALL be refused before it can run. A flow stored as a
register object is refused when it is saved. A flow in the native flow table
keeps a half-done draft (an author may save unfinished work), so there the
editor's Check names what the step is missing and publishing the draft is
refused (`FlowLifecycleGuard::refusePublishOnBlockingFindings`).

Refusal before the run is required rather than run-time detection because a loop that
cannot terminate pays its cost in side effects: by the time execution notices,
the body has already written whatever it writes, as many times as it managed.

#### Scenario: A sourceless loop is refused
- **WHEN** a flow with an iterate step that declares no source is checked or published
- **THEN** the check names what is missing and the publish is refused.
- @e2e tests/e2e/ci/flow-repeat-step-checks.spec.ts

#### Scenario: An empty body is refused
- **WHEN** an iterate step declares no steps to repeat
- **THEN** the check names it and the publish is refused.
- @e2e tests/e2e/ci/flow-repeat-step-checks.spec.ts

#### Scenario: A non-positive limit is refused
- **WHEN** an iterate step declares a limit of zero
- **THEN** the check names it and the publish is refused.
- @e2e tests/e2e/ci/flow-repeat-step-checks.spec.ts

### Requirement: A corrected node id migrates its stored references

When a node id is corrected, stored flow definitions SHALL be migrated to the new
id, and the old id SHALL remain resolvable for one release.

A node id is a reference the system writes into a flow definition, unlike an
identifier a person typed into a template — so it can be corrected and the data
rewritten, rather than the wrong name being kept indefinitely. Resolution through
the compatibility alias SHALL be logged, so the number of definitions still
carrying the old id is observable rather than assumed to be zero.

#### Scenario: Stored definitions are rewritten
- **WHEN** the instance upgrades past the rename
- **THEN** every stored flow referencing the old id references the new one, and the count of updated definitions is reported.
- @e2e exclude {a repair step run once on upgrade, with no user action; PHPUnit MigrateRenamedFlowNodeTypesTest::testAnAliasedTypeIsRewritten, ::testEveryPairInTheMapIsRewritten and ::testASecondRunIsANoop}

#### Scenario: An old export still imports
- **WHEN** a flow exported before the rename is imported after it
- **THEN** its steps resolve through the alias rather than failing as an unknown node type, and the resolution is logged.

### Requirement: A dry run runs a loop's body without effect

A flow dry run SHALL perform a loop step instead of describing it, and SHALL run the loop's source and body through the dry run's own dispatcher. A source or body step that only reads SHALL be read for real; a step that writes SHALL be simulated or described, never performed. A step that runs other steps declares it with `IFlowStepContainer` and uses the dispatcher the dry run hands it.

#### Scenario: a paged reconcile's dry run shows what it would mark
@e2e exclude a flow dry-run report of a loop step with no screen of its own; asserted by PHPUnit (PreviewStepDispatcherTest, IterateNodeRepeatTest)

- **GIVEN** a flow whose loop pages through a source and marks each record in its body
- **WHEN** the flow is dry-run
- **THEN** the loop step SHALL be reported as performed
- **AND** the source's read SHALL run and return its records
- **AND** the body's mark SHALL be reported as not performed, and no record SHALL change

### Requirement: A loop can page by cursor (REQ-FRSP-004)

`openregister.iterate` SHALL accept `paging: cursor`, validated at save time. On each pass it SHALL hand its source, and only its source, a page cursor holding where the page starts (null for the first page), also present on the seed item as `iteration.cursor`. The source SHALL read that one page and answer where the next page starts or that this page was the last. The next pass SHALL read the page the previous one named. The loop SHALL stop after the page called the last, SHALL carry on past an empty page that names a next one (without running the body on it), and SHALL keep its iteration limit. A source that reads a page without answering SHALL fail the step, naming the source.

#### Scenario: A cursor source reads one page per pass
- **WHEN** a source answers page one with next "abc", page "abc" with next "def", and page "def" as the last
- **THEN** the source is handed null, "abc" and "def" in turn, is not asked for a fourth page, and the step returns the items of all three pages.
- @e2e exclude loop behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\IterateNodeCursorPagingTest::testEachPassReadsThePageThePreviousOneNamed

#### Scenario: A source that does not page by cursor is refused
- **WHEN** a loop pages by cursor and its source returns items without answering the cursor
- **THEN** the step fails with a message that the source does not page by cursor.
- @e2e exclude loop behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\IterateNodeCursorPagingTest::testASourceThatIgnoresTheCursorFails

### Requirement: Every pass is a sub-step (REQ-FRSP-005)

`openregister.iterate` SHALL record each pass as a sub-step of its step, named "Page n" when paging by cursor and "Pass n" otherwise, with the pass index (and the cursor) as input, the items the source produced and the body returned as counts, and the next cursor as output when paging by cursor. What the source and the body record during the pass SHALL be its children. A pass that throws SHALL be recorded as failed with the error before the error goes on; a pass the run suspends in SHALL be recorded as skipped.

#### Scenario: Every page shows in the run
- **WHEN** a loop paging by cursor reads two pages and its source records one sub-step per page
- **THEN** the step's sub-steps are "Page 1" and "Page 2", each with its counts and next cursor, and each with the source's sub-step as its child.
- @e2e exclude loop behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\IterateNodeCursorPagingTest::testEveryPageIsASubStepWithTheSourcesSubStepsUnderIt

#### Scenario: A failing page is a failed sub-step
- **WHEN** the second page's source throws
- **THEN** "Page 1" is completed, "Page 2" is failed with the error, and the error reaches the engine.
- @e2e exclude loop behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\IterateNodeCursorPagingTest::testAFailingMiddlePageIsAFailedSubStep
