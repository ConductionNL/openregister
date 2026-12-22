# Spec delta: flow engine

**Status:** proposed
**Scope:** openregister

## ADDED Requirements

### Requirement: An End node ends the run, or only its own path when it says so

An End node (`openregister.end`) that receives items SHALL end the whole run, as a `stopped` success or, with `error: true`, as a failure. An End whose config carries `scope: "path"` and no `error: true` SHALL instead end only its own path: it passes no items on and every other branch of the run continues. An error End MUST fail the run whatever its scope. A `scope` other than `path` SHALL be read as `run`. An End that receives no items (a branch not taken) SHALL pass through, as before.

#### Scenario: A path-scoped End closes its own branch
- **GIVEN** an End with `scope: "path"` on one branch of a flow
- **WHEN** it receives items
- **THEN** it MUST return no items and MUST NOT end the run
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\EndNodeTest::testAPathScopedEndClosesOnlyItsPath

#### Scenario: A path-scoped error End still fails the run
- **GIVEN** an End with `scope: "path"` and `error: true`
- **WHEN** it receives items
- **THEN** the run MUST end as failed with its message
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\EndNodeTest::testAPathScopedErrorEndStillFailsTheRun

#### Scenario: An End without the path scope ends the run
- **GIVEN** an End with no scope, or any scope other than `path`
- **WHEN** it receives items
- **THEN** the run MUST end
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\EndNodeTest::testAnEndWithoutPathScopeEndsTheRun
