## ADDED Requirements

### Requirement: Pages the shared page types express are declared, not custom

A routed page whose layout a shared page type of `@conduction/nextcloud-vue` already draws SHALL
be declared in `src/manifest.json` with that page type and its config, and SHALL NOT be a
`type: "custom"` page with its own component. Every function the page offered SHALL stay
reachable on the same route with the same rights check.

#### Scenario: The features and roadmap page is a roadmap page

- **GIVEN** the page `features-roadmap` on `/features-roadmap`
- **WHEN** it loads
- **THEN** the manifest declares it as a `roadmap` page with `config.repo` set to `ConductionNL/openregister`
- **AND** the registry has no `FeaturesRoadmapIndex` component

#### Scenario: The merge operations page is an index with a reverse action

- **GIVEN** the page `mergeOperations` on `/mergeOperations`
- **WHEN** it loads
- **THEN** the manifest declares it as an `index` page over the `mergeOperation` schema of the `merge-operation` register, with create, edit, copy and delete turned off
- **AND** a Reverse row action posts to the merge engine's reverse endpoint, shown only while the operation is still marked reversible
- **AND** the registry has no `MergeOperationsIndex` component
