# task-expiry-and-outcomes Specification (delta)

## ADDED Requirements

### Requirement: A completion outcome is one the task offers

A `complete` of a task whose metadata declares a non-empty `outcomes` list
SHALL be refused, before any write, when its outcome is not in that list, with
a validation error naming the offered outcomes. A task that declares no
outcomes SHALL accept any outcome. A `resolve` SHALL NOT be checked against the
offered outcomes.

#### Scenario: an outcome the task does not offer is refused

- **GIVEN** an open task whose metadata offers `endorsed`, `rejected` and `returned`
- **WHEN** its assignee completes it with outcome `approved`
- **THEN** the completion is refused naming the offered outcomes, and the task stays open
- @e2e exclude {service-boundary validation; covered by unit tests}

#### Scenario: an offered outcome completes the task

- **GIVEN** the same task
- **WHEN** its assignee completes it with outcome `endorsed`
- **THEN** the task ends in state `completed` with outcome `endorsed`
- @e2e exclude {existing behaviour retained; covered by unit tests}

#### Scenario: a task without offered outcomes accepts any outcome

- **GIVEN** an open task whose metadata declares no outcomes
- **WHEN** its assignee completes it with outcome `done`
- **THEN** the task ends in state `completed` with outcome `done`
- @e2e exclude {existing behaviour retained; covered by unit tests}
