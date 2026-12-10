---
status: done
---

# integration-flow Specification

## Purpose
Links Nextcloud Flow (workflowengine) rules to OpenRegister objects, defaulting to schema scope so all objects of a schema trigger the linked rule. The sidebar tab lists the Nextcloud Flow automations linked to the object; OpenRegister's own flows live on the Flows page, not in this tab. Because Flow operations are configured only by administrators, linking and unlinking are admin-only; every user who can read the object sees the linked automations as a read-only list.
## Requirements
### Requirement: Flow Provider Registration

The system SHALL register `FlowProvider` with id='flow', group='workflow', requiredApp='workflowengine', storage='link-table'.

#### Scenario: Provider registered with flow id

- **WHEN** `IntegrationRegistry::getEnabled()` is called with workflowengine installed
- **THEN** the result MUST include the provider with `id='flow'`, `group='workflow'`, `storageStrategy='link-table'`

`@e2e exclude registry contract (provider id, group, storageStrategy) read from IntegrationRegistry, no screen shows these fields; asserted by LeafProvidersMetadataTest and FlowProviderBehaviourTest. The Flow tab it enables is covered by integration-flow-tab.spec.ts`

### Requirement: Schema-Scoped Linking (Default)

Default link scope SHALL be schema (all objects of the schema trigger the linked rule). Per-object linking SHALL be supported but discouraged in UI.

#### Scenario: Default link scope is schema

- **WHEN** a user links a Flow rule without choosing a per-object scope
- **THEN** the system MUST apply the link at schema scope so all objects of the schema trigger the linked rule

### Requirement: Coexistence with OR Workflow Engine

The Flow tab SHALL list only the Nextcloud Flow automations linked to the object, one row per linked operation (name, operation type, trigger events, enabled state). OpenRegister's own flows SHALL NOT appear in this tab; they are listed and edited on the Flows page. (Amended 10 Dec 2026 to the shipped CnFlowTab: an earlier draft asked for two sections, "NC Flow rules" and "OR workflow rules", which was never built.)

#### Scenario: Tab lists the linked Flow automations only

- **WHEN** the Flow tab renders for an object with linked Flow operations
- **THEN** the system MUST show one list of the linked automations, each with its name, operation type, trigger events and enabled state
- **AND** the tab MUST NOT show OpenRegister workflow rules or a separate "OR workflow rules" section

### Requirement: Recent Events Panel

Tab SHALL display recent fire events for linked rules within a configurable window (default 7 days).

#### Scenario: Recent events shown within window

- **WHEN** the Flow tab renders for linked rules
- **THEN** the system MUST display recent fire events within the configurable window (default 7 days)

### Requirement: Widget Surfaces

`CnFlowCard` SHALL render on the standard four surfaces; the detail-page surface MUST show linked rules and recent events.

#### Scenario: Detail-page surface shows rules and events

- **WHEN** `CnFlowCard` renders with `surface='detail-page'`
- **THEN** the system MUST show the linked rules and recent events

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'flow'` SHALL render rule chip.

#### Scenario: Flow reference property renders rule chip

- **WHEN** `CnDetailGrid` renders a property with `referenceType: 'flow'`
- **THEN** the system MUST render the rule chip for that property

### Requirement: Permission Inheritance

Linking and unlinking a Flow operation SHALL be admin-only (NC Flow operations are configured only by administrators). A non-admin who can read the object SHALL see the Flow tab as a read-only list of its linked automations, with the deep link to the Workflow settings, and SHALL NOT see the link or unlink controls. The picker source SHALL be empty for a non-admin. (Amended 10 Dec 2026 to the shipped FlowLinkService and CnFlowTab: an earlier draft hid the tab from non-admins entirely.)

#### Scenario: Non-admin user sees a read-only Flow tab

- **GIVEN** a non-admin user viewing an object with a linked Flow operation
- **WHEN** `CnObjectSidebar` renders the Flow tab
- **THEN** the linked automation MUST be listed
- **AND** no "Link existing automation" button and no "Unlink automation" action MUST appear

#### Scenario: Non-admin cannot link or unlink

- **GIVEN** a non-admin user
- **WHEN** the user asks to link or unlink a Flow operation on an object
- **THEN** the system MUST answer HTTP 403

`@e2e exclude HTTP status of a direct API call: the UI gives a non-admin no link or unlink control to press (asserted in the browser by non-admin-user-sees-a-read-only-flow-tab); the 403 is an API check, Newman's job, and FlowLinkServiceTest asserts the refusal`

