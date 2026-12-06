# object-actions

## ADDED Requirements

### Requirement: A step's refusal can carry details to the action's answer

A flow node MAY refuse with a message and a JSON-safe `details` map (`FlowStepRefusedException`). The failed step's run-log entry SHALL keep those `details` beside its `error`, and a synchronous action run that ends on that step SHALL answer 422 with `details` beside `error`, `run`, `outcome`, `action` and `links`. A refusal without details SHALL answer exactly as before.

#### Scenario: the reasons a step refused reach the caller

- **GIVEN** an action whose steps flow runs a node that refuses with message "This course cannot be shared yet." and details `{blockers: [{code: "lesson-licence-not-open", id: "l-1", name: "Lesson 1"}]}`
- **WHEN** a user runs the action synchronously
- **THEN** the response is 422 with `error` "This course cannot be shared yet."
- **AND** `details.blockers` lists that one blocker with its code, id and name
- **AND** the run's log entry of that step carries the same `details`

#### Scenario: a plain failure answers as before

- **GIVEN** an action whose node throws a plain exception
- **WHEN** a user runs the action synchronously
- **THEN** the response is 422 with `error`, `run`, `outcome`, `action` and `links`, and no `details`
