# mdm-frontend Delta: declarative-pages-own-gap-4

## MODIFIED Requirements

### Requirement: Master-entity list with golden-record detail

The Master-entity list view SHALL be declared in the manifest as a page of the shared `index` type on `/master-entities`, not as a routed `type: "custom"` page. For a selected survivorship-enabled `(register, schema)`, it SHALL list the schema's objects, read through the existing object-list read, with `qualityScore` and `qualityStatus` columns, sorted by quality worst first by default and best first on request. Selecting a master entity SHALL open the golden-record detail in the index page's split pane, beside the list. The panel renders the object's materialised `attributeProvenance` map, showing for each attribute which source won and, where present, at what confidence or timestamp. The detail SHALL be a panel, not a modal. The view SHALL read the `attributeProvenance` map defensively, rendering whatever provenance keys the merged survivorship engine produced.

#### Scenario: The page is manifest config
- **GIVEN** the manifest entry with id `masterEntities`
- **WHEN** the manifest loads
- **THEN** its `type` is `index` on route `/master-entities`, it declares `qualityScore` and `qualityStatus` columns, `splitView.enabled`, and a `rowRoute` naming the `masterEntity` detail page that mounts `GoldenRecordDetail`
- **AND** no `type: "custom"` page mounts `MasterEntitiesIndex`, and that component no longer exists
- @e2e exclude {a manifest shape with no behaviour of its own; asserted by the manifest unit test in src/registry.spec.js}

#### Scenario: Master entities show quality columns
- **WHEN** a survivorship-enabled register and schema are selected
- **THEN** the list MUST show one row per object with its `qualityScore` and `qualityStatus`

#### Scenario: Golden-record detail shows attribute provenance
- **WHEN** the steward selects a master entity that has a materialised `attributeProvenance` map
- **THEN** the index page's split pane MUST open beside the list showing, per attribute, the winning source from the provenance map
- **AND** the panel MUST NOT be implemented as an inline `NcModal` / `NcDialog`

#### Scenario: Missing provenance degrades gracefully
- **WHEN** a selected object has no `attributeProvenance` map
- **THEN** the detail panel MUST render an explicit "no golden-record provenance" message rather than erroring

#### Scenario: A record the reader may not see shows the shared not-found state
- **GIVEN** a master-entity id that does not exist, or that the reader may not see
- **WHEN** the detail panel loads it
- **THEN** the shared not-found state renders in the panel, and the list stays usable

#### Scenario: Changing the selection closes the panel
- **GIVEN** an open golden-record panel
- **WHEN** the reader picks another register or schema, or closes the panel
- **THEN** the panel closes and the list reloads for the new selection
