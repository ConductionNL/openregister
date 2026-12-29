# flow-iteration Specification

## MODIFIED Requirements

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

## ADDED Requirements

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
