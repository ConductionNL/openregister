## ADDED Requirements

### Requirement: A user's own entries can be read in-process for one day

OpenRegister SHALL give an app in the same process a user's own audit entries, reads included, for a stretch of time, for that user only. The contract takes one user id and offers no way to ask for several users or for everyone. It is not exposed through any route.

#### Scenario: a user's own entries for one day

- GIVEN user alice read case A at 09:00, updated lead B at 09:30 and created object C at 10:00, and bob updated case A at 09:15
- WHEN an app asks the contract for alice's entries between 2026-12-29T00:00 and 2026-12-30T00:00 in her time zone
- THEN it gets three entries, in time order, each with its time, its action, register, schema, object uuid, the object's title when it can be resolved and the app that owns the register
- AND bob's entry is not among them

#### Scenario: only the given user, no widening

- GIVEN the contract is called with a user id
- WHEN it reads the audit trail
- THEN it returns entries whose actor is exactly that user id and nothing else, whatever `audit.readEventsVisibleTo` says
- AND the contract offers no way to ask for all users or a list of users

#### Scenario: audit trails switched off

- GIVEN audit trails are switched off in OpenRegister
- WHEN the contract is called
- THEN `isEnabled()` answers false and `entriesOf` throws `AuditTrailsDisabledException`
