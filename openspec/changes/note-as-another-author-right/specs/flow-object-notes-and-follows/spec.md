## ADDED Requirements

### Requirement: A holder of noteAs files a note under another account (REQ-NAA-001)

The object-note step SHALL file a note under the configured `author` when the run identity is an
administrator, or when it holds the governed verb `noteAs` on the object the note is filed on.
`noteAs` SHALL admit nobody unless the object's resolved authorization block declares it with at
least one rule; an absent or empty `noteAs` SHALL leave the right to administrators. A verdict
that cannot be reached SHALL be a refusal. `noteAs` SHALL NOT grant the write itself: the run
identity SHALL still need `update` on the object.

#### Scenario: A sync account in the declared group files the note under the commenter
- **GIVEN** a schema whose block declares `noteAs: ["integriq-sync"]` and a run identity in `integriq-sync` that may update the object
- **WHEN** an object-note step files a note with `author` set to another enabled account
- **THEN** the note is filed under that account
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

#### Scenario: A run outside the declared group is refused
- **GIVEN** the same schema and a run identity that is no administrator and does not hold `noteAs`
- **WHEN** the step sets `author` to another account
- **THEN** the item fails with a reason that names the administrator and `noteAs`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

#### Scenario: An undeclared noteAs stays with administrators
- **GIVEN** a schema with no block, a block without `noteAs`, or an empty `noteAs`
- **WHEN** a non-admin run sets another `author`
- **THEN** the item fails, and the rules are not asked
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

#### Scenario: An administrator run needs no noteAs
- **GIVEN** an administrator run identity
- **WHEN** it sets another `author`
- **THEN** the note is filed under that account, as before
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)

#### Scenario: noteAs does not grant the write
- **GIVEN** a run identity that holds `noteAs` but may not update the object
- **WHEN** it files a note
- **THEN** it is refused, as before
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest)
