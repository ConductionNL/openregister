# objects-crud

## ADDED Requirements

### Requirement: A write a hook stops answers the client-error status the hook names

When a listener stops a create or an update (`ObjectCreatingEvent`, `ObjectUpdatingEvent`), OpenRegister
SHALL answer with `{error, errors}` and status 422. When the hook's `errors.status` is a whole number from
400 to 499, OpenRegister SHALL answer that status instead. Any other value SHALL keep 422. A held change
SHALL answer as before (202, or 409 while a pending change of the same gate is open).

#### Scenario: A taken identifier is a conflict
- **GIVEN** a listener that refuses a create with `{"code": "identifier-taken", "status": 409}`
- **WHEN** a caller creates the object
- **THEN** the answer is 409 with the hook's message and errors

#### Scenario: A hook cannot turn a refusal into a success
- **GIVEN** a listener that refuses an update with `{"status": 200}`
- **WHEN** a caller updates the object
- **THEN** the answer is 422
