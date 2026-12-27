---
status: done
---

# integration-polls Specification

## Purpose
Links Nextcloud Polls to OpenRegister objects, showing each poll's status (draft/open/closed), vote tally, and the current user's own highlighted vote. Renders a polls card across all widget surfaces (with a mini bar-chart tally on the detail page) and for `polls` reference properties. The Polls app's own ACLs govern visibility.
## Requirements
### Requirement: Polls Provider Registration

The system SHALL register `PollsProvider` with id='polls', group='workflow', requiredApp='polls', storage='link-table'.

#### Scenario: Provider registered

- **WHEN** the integration registry is built
- **THEN** the system MUST register `PollsProvider` with id='polls', group='workflow', requiredApp='polls', storage='link-table'
- @e2e exclude integration provider behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Integration\Providers\PollsProviderTest::testMetadata

### Requirement: Poll Lifecycle Display

Tab SHALL show each poll's status (draft/open/closed), vote tally, and the current user's own vote.

#### Scenario: Closed poll shows final tally

- **GIVEN** a linked poll with status=closed and tally {yes:7, no:3, abstain:2}
- **WHEN** `CnPollsTab` renders
- **THEN** the row MUST show "Closed • 7 yes / 3 no / 2 abstain"

#### Scenario: User's own vote highlighted

- **GIVEN** the current user voted "yes" on a linked poll
- **WHEN** the tab renders
- **THEN** the user's vote MUST be visually highlighted (e.g., bold or badge)

### Requirement: Widget Surfaces

`CnPollsCard` SHALL render on all four surfaces; detail-page includes mini bar-chart tally.

#### Scenario: Surfaces rendered

- **WHEN** the Polls integration renders
- **THEN** `CnPollsCard` MUST render on all four surfaces, with the detail-page including a mini bar-chart tally

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'polls'` SHALL render `CnPollsCard` at `surface='single-entity'`.

#### Scenario: Reference property renders polls card

- **WHEN** a property with `referenceType: 'polls'` is rendered
- **THEN** the system MUST render `CnPollsCard` at `surface='single-entity'`

### Requirement: Permission Inheritance

`PollsProvider::requiresPermission()` SHALL return `null`; Polls' own ACLs apply.

#### Scenario: Permission inherited from Polls

- **WHEN** `PollsProvider::requiresPermission()` is evaluated
- **THEN** it MUST return `null` so that Polls' own ACLs apply
- @e2e exclude {a provider descriptor with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testGreenfieldProviderContract (data set polls: requiresPermission() is null; mutation: a non-null default turns it red)}

