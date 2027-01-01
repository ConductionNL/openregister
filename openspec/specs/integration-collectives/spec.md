---
status: done
---

# integration-collectives Specification

## Purpose
Links existing Nextcloud Collectives pages to OpenRegister objects and renders their markdown content inline, both in a sidebar tab and on the detail-page surface. Page creation stays in Collectives; the integration only links and previews. Access defers entirely to Collectives' own ACLs.
## Requirements
### Requirement: Collectives Provider Registration

The system SHALL register `CollectivesProvider` with id='collectives', group='docs', requiredApp='collectives', storage='link-table'.

#### Scenario: Collectives provider is registered

- **WHEN** the integration registry is enumerated
- **THEN** the system MUST include a provider with id='collectives', group='docs', requiredApp='collectives', and storage='link-table'
- @e2e exclude a provider method's return value with no screen of its own; asserted by LeafProvidersMetadataTest::testGreenfieldProviderContract (collectives row: id collectives, group docs, required app collectives, storage link-table)

### Requirement: Link-Only (No Create)

Integration SHALL support linking existing pages; page creation lives in Collectives.

#### Scenario: Linking existing pages is supported

- **WHEN** a user links a Collectives page to an object
- **THEN** the system MUST support linking the existing page without creating one in OR
- @e2e tests/e2e/ci/integration-collectives-tab.spec.ts

### Requirement: Markdown Preview in Tab

Tab SHALL render page content via markdown (safe subset) with collapsible overflow.

#### Scenario: Tab renders markdown preview

- **WHEN** the Collectives tab renders a linked page
- **THEN** the system MUST render the page content via markdown (safe subset) with collapsible overflow

### Requirement: Detail-Page Surface Renders Inline Content

Unlike other integrations, `CnCollectivesCard` at `surface='detail-page'` SHALL render the most-recent linked page's content inline.

#### Scenario: One linked page renders in detail-page surface

- **GIVEN** an object with one linked Collectives page
- **WHEN** `CnCollectivesCard` renders with `surface='detail-page'`
- **THEN** the page's markdown content MUST be rendered inline
- **AND** a "Read more" link MUST point to the page in Collectives

#### Scenario: Multiple linked pages show tabs

- **GIVEN** an object with 3 linked pages
- **WHEN** `CnCollectivesCard` renders with `surface='detail-page'`
- **THEN** 3 tabs MUST appear — one per page
- **AND** the most-recently-linked page MUST be selected by default

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'collectives'` SHALL render a page-title chip at single-entity surface.

#### Scenario: Collectives reference renders a page-title chip

- **WHEN** a schema property declares `referenceType: 'collectives'`
- **THEN** the system MUST render a page-title chip at the single-entity surface

### Requirement: Permission Inheritance

The provider SHALL declare `requiresPermission() === null`; Collectives ACLs apply.

#### Scenario: Collectives ACLs govern access

- **WHEN** a user accesses the collectives integration
- **THEN** the system MUST defer access control to Collectives' own ACLs
- @e2e exclude a provider method's return value with no screen of its own; asserted by LeafProvidersMetadataTest::testGreenfieldProviderContract (requiresPermission is null for every leaf, collectives included)

