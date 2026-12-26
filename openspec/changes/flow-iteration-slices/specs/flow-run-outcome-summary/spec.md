# Delta: flow-run-outcome-summary

## ADDED Requirements

### Requirement: A step can report named counts that the run summary adds up
An edit-fields step MAY declare `count`: per name, a JSONLogic expression evaluated per returned
item and summed. The step SHALL add the sums to its report under `counts`. The run summary SHALL add
the counts of all its steps up under `counts`, and a waited sub-flow step SHALL add each child's
summary counts to its own report. A run whose steps report no counts SHALL have no `counts` key.

#### Scenario: A dry run says how many relations found no target
- GIVEN a relations sub-flow whose edit-fields step counts the candidates without a stored case
- WHEN a backfill runs as a dry run
- THEN the parent's summary carries the total under `counts`
- @e2e exclude {PHPUnit SetFieldsCountTest and FlowRunCancellationAndProgressTest::testTheSummaryAddsUpNamedCounts}
