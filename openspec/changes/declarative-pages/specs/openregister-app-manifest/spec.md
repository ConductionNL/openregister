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

#### Scenario: The reports page is a reports page

- **GIVEN** the page `reports` on `/reports`
- **WHEN** it loads
- **THEN** the manifest declares it as a `reports` page, and `ReportsIndex` is no longer a routed `type: "custom"` page

#### Scenario: My account is a settings section

- **GIVEN** the page `myAccount` on `/mijn-account`
- **WHEN** it loads
- **THEN** the manifest declares it as a settings page with the tokens section, or the section is folded into the user-settings modal, and `MyAccount` is no longer a routed `type: "custom"` page

#### Scenario: The duplicates page is an index over its endpoint

- **GIVEN** the page `duplicates` on `/duplicates`
- **WHEN** it loads
- **THEN** the manifest declares it as an `index` page over the endpoint `duplicate#index`, and `DuplicatesIndex` is no longer a routed `type: "custom"` page

#### Scenario: The queue health page reads the webhook log statistics

- **GIVEN** the page `queueHealth` on `/queue-health`
- **WHEN** it loads
- **THEN** the manifest declares it as a dashboard or index over `webhooks#logStats`, and `QueueHealthIndex` is no longer a routed `type: "custom"` page

#### Scenario: The merge operations page is an index with a reverse action

- **GIVEN** the page `mergeOperations` on `/mergeOperations`
- **WHEN** it loads
- **THEN** the manifest declares it as an `index` page over the `mergeOperation` schema with a reverse row action, and `MergeOperationsIndex` is no longer a routed `type: "custom"` page

#### Scenario: A missing record shows the shared not-found state

- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** a detail page among these loads
- **THEN** the shared not-found state renders
