## ADDED Requirements

### Requirement: A dry run reports what a follow step would do

In a dry run, the object-follow step MUST decide every item exactly as a run does (the run's right to change the object, an enabled follower who may read it, an existing follow) and MUST NOT add or change any follow. Each item MUST leave with its `_follow` outcome and a `_write` record: `followed` as `created`, `present` as `unchanged`, and `refused` as `skipped` carrying the refusal reason. A refusal that fails a run (an object the run may not change, an item that names no object) MUST fail the dry run too.

#### Scenario: A dry run adds no follower
- GIVEN a follow step for watchers anna (not yet following), bob (already following) and ghost (no account)
- WHEN the flow runs as a dry run
- THEN no follow is stored
- AND the items report `created`, `unchanged`, and `skipped` with "not an enabled user account"
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\ObjectFollowNodeTest::testADryRunDecidesEveryFollowAndWritesNone

#### Scenario: A dry run keeps the run's refusals
- GIVEN a run that may not change the object
- WHEN the follow step is simulated
- THEN the step fails as it would in a run
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\ObjectFollowNodeTest::testADryRunStillRefusesAnObjectTheRunMayNotChange
