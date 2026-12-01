# admin-settings

## ADDED Requirements

### Requirement: The admin page is one tabbed shell

OpenRegister's admin page SHALL be one `CnAdminSettingsShell` with `look="board"`, an underline tab strip
(`tabsVariant="underline"`), the open tab in the address fragment (`tabInFragment`) and only the open tab
mounted (`lazyTabs`). The tabs SHALL be, in this order, `general` (General), `access` (Access), `flows`
(Flows and calendars), `retention` (Retention and logs), `search` (Search and text), `notifications`
(Notifications), `cache` (Cache and load) and `integrations` (Integrations). The ids are the fragment and SHALL
NOT be renamed once shipped; the labels go through `t()`. The first tab SHALL carry the version card. Every
settings section SHALL sit under exactly one tab, and the page's dialogs SHALL stay mounted whichever tab is
open.

#### Scenario: an administrator opens a tab by its address

- **GIVEN** an administrator
- **WHEN** they open `/settings/admin/openregister#access`
- **THEN** the Access tab is open and shows RBAC, the permission matrix and API tokens
- **AND** the sections of the other tabs are not mounted
- @e2e exclude {specified only; task 2.1 adds tests/e2e/ci/admin-settings-tabs.spec.ts}

#### Scenario: picking a tab changes the address

- **GIVEN** the admin page open on General
- **WHEN** the administrator picks Retention and logs
- **THEN** the address ends in `#retention`
- @e2e exclude {specified only; task 2.1 covers it}

### Requirement: An older section link opens the tab that holds the section

An address whose fragment names an element a settings section draws (`#api-tokens`, `#section-llm`,
`#section-text-extraction`, ...) SHALL open the tab that holds that section: the page SHALL replace the fragment
with the tab id before it mounts, without a new history entry, and SHALL scroll the section into view once its
tab has drawn. A fragment that names a tab, nothing, or an element no section draws SHALL be left as it is.

#### Scenario: a connection's settings link still lands on its section

- **GIVEN** the connections page, whose LLM row links to `/settings/admin/openregister#section-llm`
- **WHEN** the administrator follows that link
- **THEN** the Search and text tab is open, the address ends in `#search`, and the LLM configuration is in view
- @e2e exclude {specified only; task 2.1 covers it}

### Requirement: The integration registry is a tab of the page, not a second admin form

The table of registered integration providers SHALL be drawn in the Integrations tab of the admin page.
OpenRegister SHALL register one admin form under its settings section.

#### Scenario: an administrator looks for an integration's status

- **GIVEN** an administrator on the admin page
- **WHEN** they open the Integrations tab
- **THEN** they see every registered integration provider with its status
- **AND** no second OpenRegister form is drawn below the page
- @e2e exclude {specified only; task 2.1 covers it}
