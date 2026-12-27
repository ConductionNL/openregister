---
status: done
---

# admin-list-views Specification

## Purpose
Provides consistent interaction behaviour across the OpenRegister admin index views (agents, applications, configurations, entities, sources, templates, webhooks). Gives each list a select-all bulk-selection action, an optional detail-sidebar toggle, and a soft refresh of its data on mount so views render instantly from already-loaded store state.

## Requirements

### Requirement: Admin index views MUST expose a `toggleSelectAll(checked)` bulk-selection action

Every admin index view (`AgentsIndex`, `ApplicationsIndex`, `ConfigurationsIndex`, `EntitiesIndex`, `SourcesIndex`) MUST expose a `toggleSelectAll(checked: boolean)` method bound to the column-header checkbox. When invoked with `checked === true`, the method MUST populate the view's `selected*` array with every record `id` currently in the corresponding store's list (e.g. `selectedAgents = agentStore.agentList.map(a => a.id)`). When invoked with `checked === false`, the method MUST replace the array with an empty array. The method MUST NOT mutate the underlying store list, MUST NOT trigger a refresh, and MUST NOT call the API.

#### Scenario: Selecting all rows populates the selection set from the store list
- **GIVEN** the AgentsIndex view is mounted and `agentStore.agentList` contains 12 agents
- **AND** `selectedAgents` is currently `[]`
- **WHEN** the column-header checkbox is checked and emits `toggleSelectAll(true)`
- **THEN** `selectedAgents` MUST equal the 12 agent ids drawn from `agentStore.agentList.map(a => a.id)` in list order
- **AND** `agentStore.agentList` MUST be unchanged
- **AND** no API call MUST be made

#### Scenario: Clearing the header checkbox empties the selection set
<!-- @e2e exclude Covered by jest src/views/configuration/ConfigurationsIndex.dom.golden.spec.js ('empties the selection from select all and leaves the store list as it was'). -->
- **GIVEN** `selectedConfigurations` contains 5 ids
- **WHEN** the column-header checkbox emits `toggleSelectAll(false)`
- **THEN** `selectedConfigurations` MUST be `[]`
- **AND** the underlying `configurationStore.configurationList` MUST be unchanged

#### Scenario: Selection set is keyed off the same id property the per-row toggle uses
<!-- @e2e exclude Covered by jest src/views/entities/entityPages.methods.spec.js ('keeps every id but the one a row unchecks after a select all'). -->
- **GIVEN** `EntitiesIndex` exposes both `toggleSelectAll(checked)` and `toggleEntitySelection(entityId, checked)`
- **WHEN** the header checkbox emits `toggleSelectAll(true)` then a single per-row checkbox emits `toggleEntitySelection(7, false)`
- **THEN** the resulting `selectedEntities` array MUST contain every entity id from the list except `7`

### Requirement: Admin index views with a detail sidebar MUST expose a `toggleSidebar()` method bound to `NcAppContent.show-details

Admin index views that include a detail sidebar (`EntitiesIndex`, `TemplatesIndex`, `WebhooksIndex`) MUST expose a `toggleSidebar()` method that flips the local `sidebarOpen` boolean. The view's `<NcAppContent>` element MUST bind `:show-details="sidebarOpen"` and `@update:showDetails="toggleSidebar"`, so that both an explicit user click on the sidebar-toggle button and Nextcloud's internal `update:showDetails` event route through the same method. `toggleSidebar()` MUST NOT fetch data and MUST NOT clear or mutate the selection set.

#### Scenario: Click on the sidebar-toggle button flips visibility
- **GIVEN** the `EntitiesIndex` view is mounted with `sidebarOpen = false`
- **WHEN** the user clicks the sidebar-toggle button bound to `@click="toggleSidebar"`
- **THEN** `sidebarOpen` MUST become `true`
- **AND** `<NcAppContent>` MUST receive `show-details="true"` and render the detail pane

#### Scenario: NcAppContent's internal close event routes back through toggleSidebar
- **GIVEN** the `WebhooksIndex` view has `sidebarOpen = true` and the detail pane visible
- **WHEN** `<NcAppContent>` emits `update:show-details` (e.g. user closes via the built-in close affordance)
- **THEN** the `@update:showDetails="toggleSidebar"` handler MUST fire
- **AND** `sidebarOpen` MUST become `false`

#### Scenario: Toggling the sidebar does not affect bulk selection
- **GIVEN** the `EntitiesIndex` view has `selectedEntities = [1, 2, 3]` and `sidebarOpen = false`
- **WHEN** the user toggles the sidebar twice (`toggleSidebar()` then `toggleSidebar()`)
- **THEN** `sidebarOpen` MUST be `false` again
- **AND** `selectedEntities` MUST still be `[1, 2, 3]`
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/entities/entityPages.methods.spec.js 'keeps the bulk selection when the sidebar is toggled twice' (two toggles leave sidebarOpen false and selectedEntities [1, 2, 3])}

### Requirement: Admin index views MUST soft-refresh their list on mount via the owning store

On `mounted()`, each admin index view MUST invoke its owning store's `refresh*List(null, true)` action with the soft-reload flag set to `true`. The soft-reload flag MUST suppress the loading spinner because the data is already hot-loaded at app startup; the second arg `true` is the contract for "do not toggle the loading UI." The mount-time refresh MUST NOT block render — it is a fire-and-forget async call, and the view MUST render with whatever list state the store currently holds.

#### Scenario: AgentsIndex triggers a soft refresh on mount
- **GIVEN** the AgentsIndex view is being mounted
- **WHEN** the `mounted()` lifecycle hook runs
- **THEN** `agentStore.refreshAgentList(null, true)` MUST be invoked exactly once
- **AND** the second argument `true` MUST suppress the loading spinner

#### Scenario: SourcesIndex renders before the store refresh resolves
- **GIVEN** the SourcesIndex view is mounted with `sourceStore.sourceList` containing prior cached data
- **WHEN** `sourceStore.refreshSourceList(null, true)` is in flight and has not yet resolved
- **THEN** the view MUST render the existing list without a loading overlay
- **AND** the list MUST update reactively once the refresh resolves
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/source/SourcesIndex.mount.spec.js 'does not wait for a refresh that has not resolved and keeps the cached list' (mounted() returns at once with the cached list in place; the soft flag is asserted by the first case)}

### Requirement: OpenRegister's schemas and registers lists MUST filter from their column headers

The schemas and registers index pages SHALL offer a filter in every column
header that can filter, and applying one SHALL narrow the list. A text column
SHALL match on contains, case-insensitive (`{key}[like]`). A date column SHALL
match a from and to range (`{key}[gte]`, `{key}[lte]`). Clearing a filter SHALL
show the full list again. A change SHALL return the list to page 1. Both lists
SHALL sort from their sortable headers.

#### Scenario: a title filter narrows the schemas list

- **GIVEN** the schemas list holds "Case Type", "Client" and "Lead Product"
- **WHEN** a person types "case" into the title header filter and applies it
- **THEN** only "Case Type" is listed
- **AND** clearing the filter lists all three again

#### Scenario: the registers list sorts by title

- **GIVEN** the registers list holds "pipelinq", "dossiq" and "Tasks"
- **WHEN** a person clicks the Title header
- **THEN** the list reads dossiq, pipelinq, Tasks

### Requirement: Register cards mount their schema-row action menus on demand

A register card on the Registers page SHALL NOT mount an action menu per schema
row during its first render. Each schema row SHALL show a trigger labelled
"Actions" with `aria-haspopup="menu"`. The card SHALL mount the row menus when it
is first pointed at or when focus enters it. A trigger activated before that
SHALL mount the menus and open and focus the menu of its own row. The actions in
each menu SHALL be the same as before.

#### Scenario: the Registers page renders its cards
- **GIVEN** a register with three schemas
- **WHEN** its card renders
- **THEN** the card SHALL have one action menu (its header) and three row triggers

#### Scenario: A user points at a register card and its schema rows get menus
- **GIVEN** a register card that has not been pointed at or focused
- **WHEN** the pointer enters it or focus moves into it
- **THEN** each schema row SHALL show its action menu

#### Scenario: a row trigger is activated directly
- **GIVEN** a register card whose row menus are not mounted
- **WHEN** a row's trigger is activated
- **THEN** that row's action menu SHALL open and receive focus

### Requirement: Table rows mount their action menu on demand

A row of an OpenRegister list in table view SHALL NOT mount its three-dots
action menu during the list's first render. Until the row's menu is first
pointed at, focused or activated, the row SHALL show a button labelled
"Actions" with `aria-haspopup="menu"`, drawn like the menu's own trigger in the
same place and size. Pointing at it SHALL mount the menu. When keyboard focus
lands on it, focus SHALL move to the trigger that replaces it. When it is
activated directly, the menu SHALL mount, open and receive focus. Menus that
show named buttons (primary or inline) SHALL mount at once. The entries of each
menu SHALL be the same as before.

#### Scenario: the Audit trails list renders its rows
- **GIVEN** 50 audit trail entries
- **WHEN** the list renders in table view
- **THEN** no row SHALL have an action menu and each row SHALL have one stand-in labelled "Actions"

#### Scenario: a user points at a row's actions
- **GIVEN** a row whose menu is not mounted
- **WHEN** the pointer enters the stand-in
- **THEN** the row SHALL show its action menu, closed

#### Scenario: a keyboard user tabs onto a row's actions
- **GIVEN** a row whose menu is not mounted
- **WHEN** focus moves onto the stand-in
- **THEN** the action menu SHALL mount and its trigger SHALL have focus

#### Scenario: the stand-in is activated directly
- **GIVEN** a row whose menu is not mounted
- **WHEN** the stand-in is activated
- **THEN** the action menu SHALL open and its trigger SHALL have focus
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/shared/ActionMenu.spec.js 'opens the menu when the stand-in is activated directly' (entries shown, the menu toggle has focus)}

### Requirement: Register and schema cards mount their header action menu on demand

A register card on the Registers page and a schema card on the Schemas page
SHALL NOT mount their header action menu during their first render. Until the
card is first pointed at or focus enters it, the header SHALL show a primary
button labelled "Actions" with `aria-haspopup="menu"`, drawn like the menu's own
trigger. The card SHALL then mount the header menu. When keyboard focus
entered the card on a stand-in, focus SHALL move to the trigger that replaces
it. A stand-in activated before
that SHALL mount the menu and open and focus it. The actions in the menu SHALL
be the same as before.

#### Scenario: the Schemas page renders its cards
- **GIVEN** a schema
- **WHEN** its card renders
- **THEN** the card SHALL have no action menu and one header stand-in labelled "Actions"

#### Scenario: A user points at a card and its header gets a menu
- **GIVEN** a card that has not been pointed at or focused
- **WHEN** the pointer enters it or focus moves into it
- **THEN** the header SHALL show its action menu

#### Scenario: a keyboard user tabs into a card
- **GIVEN** a card whose header menu is not mounted
- **WHEN** focus moves onto the header stand-in
- **THEN** the header action menu SHALL mount and its trigger SHALL have focus

#### Scenario: the header stand-in is activated directly
- **GIVEN** a card whose header menu is not mounted
- **WHEN** the stand-in is activated
- **THEN** the header action menu SHALL open and receive focus
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/cards/RegisterSchemaCard.render.spec.js 'opens the header menu when its stand-in is activated directly' (the header menu mounts and its trigger has focus)}

### Requirement: Admin index views with a detail sidebar MUST expose a `toggleSidebar()` method bound to `NcAppContent.show-details`

Admin index views that include a detail sidebar (`EntitiesIndex`, `TemplatesIndex`, `WebhooksIndex`) MUST expose a `toggleSidebar()` method that flips the local `sidebarOpen` boolean. The view's `<NcAppContent>` element MUST bind `:show-details="sidebarOpen"` and `@update:showDetails="toggleSidebar"`, so that both an explicit user click on the sidebar-toggle button and Nextcloud's internal `update:showDetails` event route through the same method. `toggleSidebar()` MUST NOT fetch data and MUST NOT clear or mutate the selection set.

#### Scenario: Click on the sidebar-toggle button flips visibility
- **GIVEN** the `EntitiesIndex` view is mounted with `sidebarOpen = false`
- **WHEN** the user clicks the sidebar-toggle button bound to `@click="toggleSidebar"`
- **THEN** `sidebarOpen` MUST become `true`
- **AND** `<NcAppContent>` MUST receive `show-details="true"` and render the detail pane

#### Scenario: NcAppContent's internal close event routes back through toggleSidebar
- **GIVEN** the `WebhooksIndex` view has `sidebarOpen = true` and the detail pane visible
- **WHEN** `<NcAppContent>` emits `update:show-details` (e.g. user closes via the built-in close affordance)
- **THEN** the `@update:showDetails="toggleSidebar"` handler MUST fire
- **AND** `sidebarOpen` MUST become `false`

#### Scenario: Toggling the sidebar does not affect bulk selection
- **GIVEN** the `EntitiesIndex` view has `selectedEntities = [1, 2, 3]` and `sidebarOpen = false`
- **WHEN** the user toggles the sidebar twice (`toggleSidebar()` then `toggleSidebar()`)
- **THEN** `sidebarOpen` MUST be `false` again
- **AND** `selectedEntities` MUST still be `[1, 2, 3]`
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/entities/entityPages.methods.spec.js 'keeps the bulk selection when the sidebar is toggled twice' (two toggles leave sidebarOpen false and selectedEntities [1, 2, 3])}
