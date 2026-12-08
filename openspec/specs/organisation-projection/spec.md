# organisation-projection Specification

## Purpose
The organisation projection (`nc-organisation`) answers reads of OpenRegister's organisations. An organisation an app has published is readable by anyone, with the identity facet only.

## Requirements

### Requirement: An organisation an app has published is readable by anyone (REQ-ORP-108)

Before the projection refuses a read, it MUST ask the apps, through
`OrganisationPublicationRequestedEvent`, whether they have published the
organisation. An organisation a listener published MUST be readable by any
caller, signed in or not, with the identity facet only (REQ-ORP-102) and without
write rights.

A listener MUST only be able to publish. An answer for a uuid the question did
not ask about MUST be ignored. No listener, a listener that throws, or a failed
read of the published rows MUST publish nothing, so the projection answers as it
did without this requirement.

A listing MUST hold, for an anonymous caller, only the published organisations,
with search, limit and offset applied; for a signed-in non-administrator, their
own organisations plus the published ones, each once. An administrator's listing
is unchanged.

#### Scenario: A visitor reads a published organisation

- **GIVEN** an app that publishes organisation A
- **WHEN** an anonymous caller reads A through the projection
- **THEN** A's identity facet is returned, with update and manage false.

#### Scenario: An unpublished organisation stays hidden

- **GIVEN** no app publishes organisation B
- **WHEN** an anonymous caller or a signed-in non-member reads B
- **THEN** nothing is returned, the same as for an absent organisation.

#### Scenario: A failing listener publishes nothing

- **GIVEN** the only listener throws
- **WHEN** an anonymous caller reads or lists organisations
- **THEN** nothing is returned.

#### Scenario: A detail answer cannot be widened

- **GIVEN** a detail read of organisation A
- **WHEN** a listener publishes organisation B in its answer
- **THEN** B is not published by that answer.
