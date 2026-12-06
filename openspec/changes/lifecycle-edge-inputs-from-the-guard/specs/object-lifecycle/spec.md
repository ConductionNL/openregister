# Delta: object-lifecycle

## ADDED Requirements

### Requirement: An edge's guard may say what the listed move asks for

In the `edges` mode, when an edge's `requires` guard implements
`LifecycleInputsInterface`, the available actions MUST publish the inputs it
answers for that object and edge in place of the declared ones. An answer of
`null` MUST keep the declared inputs. An answered field the edge does not
declare MUST be dropped and logged. A guard that throws while answering MUST
leave the declared inputs.

#### Scenario: a closing edge asks for a result with the object's own options

- GIVEN an object in the edges mode whose edge declares the input `resultType` with `offer: false`
- AND the edge's guard answers `resultType` required with two options
- WHEN a reader asks for the available actions
- THEN the edge lists `resultType` as required with those two options

#### Scenario: a field the edge does not declare is not offered

- GIVEN the guard answers a field `secret` the edge does not declare
- WHEN a reader asks for the available actions
- THEN the edge does not list `secret`
