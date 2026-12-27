## ADDED Requirements

### Requirement: Explode keeps the record without the exploded list

An explode step with `keepRecord` (the default) MUST give every element a copy of its item without the value at `path`, with the element under `as`. With `keep` set to a list of field paths, the copy MUST hold only those fields, nested paths included, and never the exploded list. A `keep` that is not a list of paths MUST be refused.

#### Scenario: A long list is not copied onto its elements
@e2e exclude covered by PHPUnit; asserted by phpunit:Service\Flow\Nodes\ExplodeNodeBehaviourTest::testTheListIsNotCopiedOntoEveryElement
- **GIVEN** an issue with 300 comments at `issue.fields.comment.comments`
- **WHEN** the step explodes that path
- **THEN** 300 items come out, each with the issue and its settings but without the comment list

#### Scenario: Keep names the fields
@e2e exclude covered by PHPUnit; asserted by phpunit:Service\Flow\Nodes\ExplodeNodeBehaviourTest::testKeepNamesTheFieldsThatComeAlong
- **GIVEN** an item with `facts`, `settings`, `issue` and a list
- **WHEN** the step explodes the list with `keep: ["settings", "facts.caseUuid"]`
- **THEN** every element carries only `settings`, `facts.caseUuid` and its entry
