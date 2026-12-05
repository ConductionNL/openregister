# flow-run-authorization Delta

## ADDED Requirements

### Requirement: A flow's owner may invite a principal to run it

An owner or an administrator SHALL be able to invite a user or a group to run one flow, and to take that invitation back. An invited principal SHALL be admitted by the same decision that admits the owner, and the engine's dispatch check SHALL agree with it.

#### Scenario: An invited colleague runs a private flow
- **GIVEN** a flow owned by one colleague and a second colleague without `flow.update`
- **WHEN** the owner invites the second colleague and the second colleague runs the flow
- **THEN** the run SHALL start

#### Scenario: A withdrawn invitation refuses again
- **GIVEN** the second colleague's invitation is taken back
- **WHEN** the second colleague runs the flow
- **THEN** the run SHALL be refused naming the missing right
