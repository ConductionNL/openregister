---
status: done
---

# admin-settings Specification

## Purpose
The OpenRegister admin settings surface renders in the Nextcloud admin panel and exposes operational status sections — including the realtime push-notifications (notify_push) status probe — without instantiating runtime queue services during render. Backed by `lib/Settings/OpenRegisterAdmin.php` and the admin settings Vue component.

## Requirements
### Requirement: The admin settings page MUST render in the Nextcloud admin panel

OpenRegister MUST register an `ISettings` implementation that renders within the Nextcloud administration panel under the OpenRegister section. The page MUST only be accessible to Nextcloud administrators.

#### Scenario: Admin settings page appears in Nextcloud admin panel
- **GIVEN** an administrator navigates to Nextcloud Settings → Administration
- **THEN** an "OpenRegister" section MUST appear in the left navigation
- **AND** clicking it MUST render the OpenRegister admin settings page

---

### Requirement: The admin settings page MUST include a "Push notifications" section

The admin settings page MUST include a section titled "Push notifications" that displays the current state of notify_push integration in three distinct states.

#### Scenario: notify_push not installed — shows installation guidance
- **GIVEN** the notify_push Nextcloud app is NOT installed
- **WHEN** an administrator views the OpenRegister admin settings page
- **THEN** the "Push notifications" section MUST display: "Realtime push not available — the notify_push app is not installed"
- **AND** a link to the Nextcloud App Store notify_push listing MUST be shown
- **AND** no error state MUST be displayed (not installed is a valid configuration)

#### Scenario: notify_push installed but not yet confirmed active — shows setup guidance
- **GIVEN** the notify_push app IS installed
- **AND** no successful push has been delivered since last configuration change
- **WHEN** an administrator views the admin settings page
- **THEN** the "Push notifications" section MUST display: "notify_push is installed but not yet active"
- **AND** a link to `https://github.com/nextcloud/notify_push#configuration` MUST be shown

#### Scenario: notify_push active — shows green status
- **GIVEN** the notify_push app is installed
- **AND** at least one push has been successfully delivered (confirmed by AppConfig key `openregister.push_available`)
- **WHEN** an administrator views the admin settings page
- **THEN** the "Push notifications" section MUST display: "Realtime push active"
- **AND** a green status indicator MUST be shown
- **AND** no action link MUST be shown

---

### Requirement: Push status detection MUST use `IAppManager` and AppConfig — never instantiate `IQueue`

Push status detection logic MUST use `OCP\App\IAppManager::isInstalled('notify_push')` for the install check and the AppConfig key `openregister.push_available` (set by `NotifyPushListener` on first successful push) for the active-state check. Status detection MUST NOT attempt to instantiate `IQueue` during the settings render path — the goal is to avoid exceptions in the admin UI when notify_push is partially installed.

#### Scenario: Status detection does not throw when notify_push is missing
- **GIVEN** notify_push is not installed and `IQueue` is not in the container
- **WHEN** the admin settings page is rendered
- **THEN** NO exception MUST be thrown
- **AND** the page MUST render to completion with the "not installed" status

---

### Requirement: Status indicators MUST use NL Design System tokens

UI elements on the admin settings page MUST use Nextcloud CSS variables and MUST NOT hardcode colours. (Per ADR-010.)

#### Scenario: Status indicator uses CSS variables
- **GIVEN** the "Realtime push active" state is shown
- **THEN** the green status indicator MUST use `var(--color-success)` or equivalent Nextcloud CSS variable
- **AND** MUST NOT use a hardcoded hex value

---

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
