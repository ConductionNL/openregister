# flow-engine Delta

## ADDED Requirements

### Requirement: A flow's owner may invite a principal to run it

An owner or an administrator SHALL be able to invite a user or a group to run one flow, and to take that invitation back. An invitation SHALL be a `run` entry in the flow's share list, written through `PUT /api/flows/{id}/shares`; withdrawing it SHALL be a `PUT` without that entry. An invited principal SHALL be admitted by the same decision that admits the owner, and the engine's dispatch check SHALL agree with it: an invitation SHALL NOT change whether the flow can be dispatched at all.

#### Scenario: An invited colleague runs a private flow
- **GIVEN** a flow owned by one colleague and a second colleague without `flow.update`
- **WHEN** the owner invites the second colleague and the second colleague runs the flow
- **THEN** the run SHALL start

#### Scenario: An invitation to a group admits its members
- **GIVEN** a flow owned by one colleague and a group the second colleague is in
- **WHEN** the owner invites the group and the second colleague runs the flow
- **THEN** the run SHALL start

#### Scenario: A withdrawn invitation refuses again
- **GIVEN** the second colleague's invitation is taken back
- **WHEN** the second colleague runs the flow
- **THEN** the run SHALL be refused and no run row SHALL be created
- **AND** a caller who can still see the flow (a `read` share) SHALL be told it is not shared with them to run; one who cannot see it SHALL get the same answer as for a flow that does not exist

#### Scenario: Only the owner or an administrator invites
- **GIVEN** a flow and a colleague who does not own it
- **WHEN** that colleague tries to invite somebody to run it
- **THEN** the invitation SHALL be refused and the share list SHALL be unchanged

## MODIFIED Requirements

### Requirement: Running a flow is decided per flow, in one place (REQ-FRH-001)

Every path that runs a flow SHALL consult one resolver before the run is
queued or executed. The resolver SHALL permit an administrator, the flow's
owner, and a principal the flow is shared with to run (an invitation, directly
or through a group), and SHALL refuse everyone else. Holding the `flow.update`
right SHALL NOT admit a caller to run somebody else's flow. A flow with no
owner SHALL be refused to every caller, agreeing with the engine's own refusal
to dispatch one. The resolver SHALL fail closed when there is no session and
when it cannot reach what it needs to decide.

#### Scenario: a colleague cannot run a flow that is not theirs

- **GIVEN** a signed-in user in the same organisation as a flow, who does not own it and is not invited to run it
- **WHEN** they call any endpoint that runs it
- **THEN** the run is refused and no run row is created

#### Scenario: the owner may run their own flow

- **GIVEN** the flow's owner, holding only the seeded `flow.run` right
- **WHEN** they run it
- **THEN** it runs

#### Scenario: the editing right alone does not run somebody else's flow

- **GIVEN** a colleague who holds `flow.update` but does not own the flow and is not invited
- **WHEN** they run it
- **THEN** the run is refused
- @e2e exclude {covered by FlowRunAuthorizationTest; the HTTP refusal is the same path as the uninvited colleague}

#### Scenario: an unowned flow is refused to everyone

- **GIVEN** an imported flow that nobody has adopted
- **WHEN** an administrator runs it
- **THEN** the run is refused, naming the missing owner
- @e2e exclude {door-level refusal, covered by unit tests}
