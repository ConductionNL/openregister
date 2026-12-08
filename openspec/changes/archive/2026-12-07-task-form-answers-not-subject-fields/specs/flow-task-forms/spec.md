## ADDED Requirements

### Requirement: An inline form field may be an answer kept on the task, not written to the subject

An inline field entry of a native task form MAY carry `answer: true`. Such a field SHALL be validated by the same lifecycle input allowlist as every other declared field (undeclared keys refused, required honoured). Its accepted value SHALL NOT be written to the subject object; it SHALL be stored as the task's responses, so the flow reads it as `answers.<field>` in the task's outcome bag. A form whose fields are all answers SHALL write nothing to the subject and SHALL NOT need a write right on it. A field declared through a lifecycle action is always a subject field.

#### Scenario: an answer field steers the flow without touching the subject
- GIVEN a step whose form lists `returnToStep` with `answer: true`
- AND a performer with read but no update right on the subject
- WHEN the performer completes the task with `returnToStep: 1`
- THEN the subject object is not written
- AND the completed task's responses hold `returnToStep: 1`
- AND the run's outcome bag carries `answers.returnToStep` = 1

#### Scenario: subject fields and answers in one form
- GIVEN a form listing `title` and `returnToStep` (`answer: true`)
- WHEN the performer submits both
- THEN only `title` is merged onto the subject
- AND `returnToStep` is kept on the task

#### Scenario: an undeclared key is still refused
- GIVEN a form of answers only
- WHEN the performer submits a key the form did not declare
- THEN the completion is refused naming that key, and nothing is written
