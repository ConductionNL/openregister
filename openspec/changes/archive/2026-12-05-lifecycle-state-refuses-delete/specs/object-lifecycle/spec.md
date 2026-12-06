## ADDED Requirements

### Requirement: A lifecycle state may refuse delete

`x-openregister-lifecycle.states.<state>` MAY declare `refusesDelete: true` and an optional `refusesDeleteMessage`. Deleting an object whose lifecycle field holds that state SHALL be refused with 409 and code `state-refuses-delete`, for every caller including a system operation, whether the delete is permanent or soft, and a move of the object out of its schema SHALL be refused the same way. Only the retention machinery's destruction at the end of the record's term SHALL go through. A block with `enabled: false` SHALL declare nothing. Schema validation SHALL refuse a `refusesDelete` that is not a boolean and a `refusesDeleteMessage` that is not text.

#### Scenario: A signed decision cannot be deleted

- **GIVEN** a schema whose state `signed` declares `refusesDelete: true` with a message
- **WHEN** an administrator deletes an object in state `signed`, soft or permanently
- **THEN** the delete SHALL be refused with 409 and the declared message, and the object SHALL remain

#### Scenario: Another state deletes as before

- **GIVEN** the same schema
- **WHEN** an object in state `draft` is deleted
- **THEN** the delete SHALL succeed
- @e2e exclude {asserted in tests/Unit/Listener/StateDeleteGuardListenerTest.php; live in the change's tasks.md}
