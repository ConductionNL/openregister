# aggregation-api Delta: aggregation-period-binding

## ADDED Requirements

### Requirement: A named aggregation binds a caller's period into its filter

A named aggregation SHALL accept `@period.from` and `@period.to` as values in its declared filter and bind them to the `period[from]` and `period[to]` the caller passes. Each bound MUST be an ISO-8601 date or date-time, and SHALL be placed in the filter as a value, never spliced into SQL. A declared placeholder with no bound, or a bound that is not an ISO-8601 date, SHALL be refused with `400` naming `period.from` or `period.to`, and nothing SHALL run.

#### Scenario: A caller's period narrows a declared filter
- **GIVEN** a named aggregation whose filter declares `{"orderDate": {"gte": "@period.from", "lt": "@period.to"}}`
- **WHEN** a caller runs it with `period[from]=2026-01-01&period[to]=2026-04-01`
- **THEN** only objects whose `orderDate` lies in `[2026-01-01, 2026-04-01)` are counted
- @e2e exclude {an HTTP contract with no screen of its own; asserted by the unit test AggregationRunnerPeriodTest::testACallersPeriodNarrowsADeclaredFilter}

#### Scenario: The value is bound, never spliced
- **GIVEN** the same aggregation
- **WHEN** a caller passes a `period[from]` that is not an ISO-8601 date
- **THEN** the request is refused with `400` naming `period.from`, and nothing runs
- @e2e exclude {an HTTP contract with no screen of its own; asserted by the unit tests AggregationRunnerPeriodTest::testABoundThatIsNotADateIsRefused and AggregationControllerTest::testAnInvalidPeriodBoundIsABadRequest}

#### Scenario: A missing period is refused, not widened
- **GIVEN** an aggregation that declares `@period.*` placeholders
- **WHEN** a caller runs it without `period[from]` or `period[to]`
- **THEN** the request is refused with `400` naming the missing bound; the filter is never dropped
- @e2e exclude {an HTTP contract with no screen of its own; asserted by the unit test AggregationRunnerPeriodTest::testAMissingBoundIsRefusedNotWidened}

#### Scenario: The cache keeps windows apart
- **GIVEN** two runs of the aggregation with different periods
- **WHEN** the second runs after the first
- **THEN** it is not answered from the first run's cache entry
- @e2e exclude {an HTTP contract with no screen of its own; asserted by the unit test AggregationRunnerPeriodTest::testTheCacheKeepsWindowsApart}
