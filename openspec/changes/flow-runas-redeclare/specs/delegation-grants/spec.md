## ADDED Requirements

### Requirement: A caller can take over the runAs declaration of flows in one call

`POST /api/flows/redeclare` with `{"flows": [uuid, ...]}` SHALL make the caller the declarer of each named flow's delegating triggers when the caller may act as the `runAs` account, without making a new flow version, and SHALL answer one result per flow.

#### Scenario: Another caller with a grant takes over

- **GIVEN** a flow whose schedule trigger has `runAs: admin` and `runAsDeclaredBy: temp`, and a caller who holds a live grant to act as admin
- **WHEN** the caller posts `POST /api/flows/redeclare` with that flow
- **THEN** `runAsDeclaredBy` becomes the caller, no new flow version is made, and a log entry records who, which flow and the old and new declarer

#### Scenario: The runAs user drops the declaration

- **GIVEN** the same flow and the caller is admin
- **WHEN** admin redeclares it
- **THEN** the declaration is removed, because acting as yourself is not delegation

#### Scenario: A caller without a grant is refused

- **GIVEN** a caller who is not admin and holds no grant to act as admin
- **WHEN** they redeclare the flow
- **THEN** the flow is unchanged and the result says refused, with the reason

#### Scenario: Bulk answers per flow

- **GIVEN** three flows, two the caller may take over and one it may not
- **WHEN** the caller redeclares all three
- **THEN** the result lists ok for two and refused with a reason for one

#### Scenario: A non-string flow entry is answered, not a 500

- **GIVEN** `POST /api/flows/redeclare` with `{"flows": [["x"]]}`
- **WHEN** the endpoint handles it
- **THEN** it answers 400 with a message that every entry of `flows` must be a non-empty string, nothing is redeclared, and no PHP warning is raised
