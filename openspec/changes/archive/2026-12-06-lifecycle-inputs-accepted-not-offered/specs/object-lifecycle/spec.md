# Delta: object-lifecycle

## ADDED Requirements

### Requirement: A declared input may be accepted without being offered

An `inputs` entry MAY declare `offer: false`. The move MUST accept that field as
any declared input; the available actions MUST NOT list it. Without `offer`, or
with `offer: true`, the input MUST be listed as before.

#### Scenario: an unoffered input is accepted but not listed

- GIVEN a transition declaring `hours` and `note` with `offer: false`
- WHEN a reader asks for the available actions
- THEN the transition lists only `hours`
- AND a move carrying `hours` and `note` stores both
