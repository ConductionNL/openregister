## ADDED Requirements

### Requirement: A rule MAY fire when an object is deleted

`trigger.type: deleted` SHALL be accepted when a schema is saved and SHALL
fire once per delete, soft or permanent, with the object as it was before the
delete. The dispatch SHALL be inline, since the object cannot be read again
afterwards, and its context SHALL carry `soft`. A rule without a `subject`
SHALL render "Object "{title}" deleted".

#### Scenario: a deleted rule notifies on a normal delete
- **GIVEN** a schema with a rule `{ "trigger": { "type": "deleted" }, "recipients": [{ "kind": "users", "users": ["alice"] }] }`
- **WHEN** an object of that schema is deleted through the API
- **THEN** alice SHALL receive one notification about that object
- **AND** the dispatch context SHALL carry `soft: true`

#### Scenario: the trigger type is accepted
- **WHEN** a schema with a `deleted` rule is saved
- **THEN** the save SHALL succeed without a `notification-bad-trigger` fault
