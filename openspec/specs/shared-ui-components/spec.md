---
status: done
---

# shared-ui-components Specification

## Purpose
Provides reusable OpenRegister frontend components with well-defined contracts: a pagination component that clamps page-change requests to the valid range, a ConfigurationCard that detects already-imported discovered configurations via a backend lookup on mount, a collapsible settings card that emits its toggle state, and a settings section that escapes HTML in detailed descriptions to prevent XSS.

## Requirements
### Requirement: REQ-001 — Pagination component MUST clamp page-change requests to the valid range

The reusable pagination component (`src/components/PaginationComponent.vue`) MUST validate every page-change request before emitting it to the parent. The component MUST NOT emit a `page-changed` event when the requested page equals the current page, is less than 1, or is greater than the total page count. Page-change requests originate from First/Previous/Next/Last buttons, ellipsis-aware numbered buttons, and any external caller that mounts the component.

#### Scenario: Out-of-range page request is rejected

- **GIVEN** a `PaginationComponent` mounted with `currentPage = 3` and `totalPages = 10`
- **WHEN** `changePage(0)` is called (e.g. underflow from a hand-crafted prop)
- **THEN** no `page-changed` event SHALL be emitted
- **AND** the parent's `currentPage` SHALL remain unchanged
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/PaginationComponent.spec.js 'disables the edges and emits nothing out of range' (changePage(0) and changePage(4) on page 3 of 3 emit no page-changed)}

#### Scenario: Same-page request is a no-op

- **GIVEN** the same component with `currentPage = 3`
- **WHEN** the user clicks the numbered button for page 3 (the active page)
- **THEN** no `page-changed` event SHALL be emitted
- **AND** the parent SHALL NOT receive a redundant request
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/PaginationComponent.spec.js 'disables the edges and emits nothing out of range' (changePage(3) on page 3 emits no page-changed)}

#### Scenario: Valid page-change emits the new page number

- **GIVEN** the same component with `currentPage = 3` and `totalPages = 10`
- **WHEN** the user clicks "Next" (request for page 4)
- **THEN** the component SHALL emit `page-changed` with payload `4`
- **AND** the parent SHALL update its `currentPage` prop, re-rendering the component on page 4
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/PaginationComponent.spec.js 'emits the page each navigation button asks for' (First, Previous, Next, Last and a page button emit 1, 4, 6, 10 and 6 from page 5)}

### Requirement: REQ-002 — ConfigurationCard MUST detect already-imported discovered configurations via backend lookup

The universal `ConfigurationCard` (`src/components/cards/ConfigurationCard.vue`) renders both locally-imported configurations and remotely-discovered ones (from `ImportConfiguration` flows). For discovered configurations (those with a `config.app` field), the component MUST query the backend on mount to check whether a configuration with the same `app` identifier already exists locally. On a positive match, the card MUST switch from the "Discovered" presentation (Import button) to the "Imported" presentation (View/Edit/Export/Delete actions, status badges) without requiring the user to refresh the page or re-open the discover dialog.

#### Scenario: Discovered configuration is already imported

- **GIVEN** a discovered configuration with `config.app = "decidesk"` and a local configuration already exists with `app = "decidesk"`
- **WHEN** the card is mounted
- **THEN** the component SHALL call `GET /index.php/apps/openregister/api/configurations?app=decidesk`
- **AND** when the response contains a non-empty `results` array, the component SHALL store the first result's `id` in `importedConfigId`
- **AND** the rendered card SHALL show the "Local" or "External" badge (per `isLocalConfiguration`) instead of "Discovered"
- **AND** the action menu SHALL show View/Edit/Export/Delete instead of Import
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/cards/ConfigurationCard.spec.js 'becomes the imported configuration once the server has it' (a non-empty results list makes the card the imported configuration, View/Edit/Export/Delete route to their dialogs); the lookup route is now api/v1/configurations?app=, the path in the first THEN is stale}

#### Scenario: Discovered configuration is not imported

- **GIVEN** a discovered configuration whose `config.app` has no matching local row
- **WHEN** the card is mounted
- **THEN** the backend call returns an empty `results` array
- **AND** `importedConfigId` SHALL remain `null`
- **AND** the card SHALL render the "Discovered" badge and the Import action
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/cards/ConfigurationCard.spec.js 'offers import and the source when nothing is imported yet' (empty results, importedConfigId null, badges pipelinq and Discovered, Import runs and emits import)}

#### Scenario: Backend lookup fails

- **GIVEN** a discovered configuration whose backend lookup throws (network error, 5xx response, malformed JSON)
- **WHEN** the card is mounted
- **THEN** the thrown error SHALL be caught
- **AND** `importedConfigId` SHALL be set to `null` (assume "not imported")
- **AND** the card SHALL render as Discovered with an Import action
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/cards/ConfigurationCard.spec.js 'treats a failed or refused lookup as not imported' (a rejected fetch and a not-ok response both leave importedConfigId null and the card shows Discovered with the Import action)}

### Requirement: REQ-003 — Collapsible settings card MUST toggle on header click and emit a toggle event

The `SettingsCard` component (`src/components/shared/SettingsCard.vue`) MAY be configured as collapsible via the `collapsible` prop. When collapsible, clicks on the header MUST toggle the section's expanded/collapsed state and MUST emit a `toggle` event carrying the new collapsed state (`true` = now collapsed, `false` = now expanded). The default expanded/collapsed state on mount is controlled by the `defaultCollapsed` prop. When `collapsible` is `false`, header clicks SHALL have no effect and no `toggle` event SHALL be emitted.

#### Scenario: Toggling a collapsible section

- **GIVEN** a `SettingsCard` rendered with `collapsible = true` and `defaultCollapsed = false`
- **WHEN** the user clicks the section header
- **THEN** the section's content SHALL collapse (transition-driven `v-show="!isCollapsed"`)
- **AND** the component SHALL emit `toggle` with payload `true`
- **WHEN** the user clicks the header again
- **THEN** the content SHALL re-expand
- **AND** the component SHALL emit `toggle` with payload `false`
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/shared/SettingsCard.spec.js 'collapses and expands on a header click when collapsible' (a header click hides the content and emits toggle true, a second click emits toggle false)}

#### Scenario: Non-collapsible card ignores header clicks

- **GIVEN** a `SettingsCard` rendered with `collapsible = false`
- **WHEN** the user clicks the header
- **THEN** no state change SHALL occur and no `toggle` event SHALL be emitted
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/shared/SettingsCard.spec.js 'shows its title and content, and does not collapse by default' (a header click on a card without collapsible emits no toggle and shows no chevron)}

### Requirement: REQ-004 — SettingsSection MUST escape HTML in detailed descriptions before rendering

The `SettingsSection` wrapper (`src/components/shared/SettingsSection.vue`) accepts a `detailedDescription` prop that is rendered via `v-html` inside the main description box. To prevent XSS, the component MUST escape the supplied string before rendering. The `sanitizeHtml` method MUST guarantee that no HTML tags or attributes from the input are interpreted by the browser as markup — the visible output SHALL be the input rendered as plain text (special characters replaced by their HTML entity equivalents).

#### Scenario: Script tag is escaped

- **GIVEN** a `SettingsSection` rendered with `detailedDescription = "<script>alert(1)</script>"`
- **WHEN** the component renders the description box
- **THEN** the DOM SHALL contain the text `&lt;script&gt;alert(1)&lt;/script&gt;` (or equivalent encoding)
- **AND** no `script` element SHALL be present in the rendered tree
- **AND** no JavaScript from the input SHALL execute

#### Scenario: Plain text passes through visibly unchanged

- **GIVEN** a `SettingsSection` with `detailedDescription = "Quotas are enforced per organisation."`
- **WHEN** the component renders
- **THEN** the description box SHALL display "Quotas are enforced per organisation." verbatim
- **AND** no characters SHALL be added or removed beyond the entity-escape pass
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/shared/SettingsSection.spec.js 'shows a plain-text detailed description verbatim' (the box text and markup hold the sentence unchanged)}

