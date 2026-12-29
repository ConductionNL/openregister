## MODIFIED Requirements

### Requirement: The Connections page lists OpenRegister's rows from integriq (REQ-OR-CONN-002)

OpenRegister SHALL render a Connections page as an `index` page over
`integriq/app_connection` at `/settings/connections`, admin only, with
`requiresApp` integriq. Its menu entry SHALL carry `query: {app: openregister}`
and `visibleIf.appInstalled: integriq`, and SHALL sit in the settings foldout so
the main menu does not grow. The page SHALL NOT offer the generic Add button. Its
Add integration header action SHALL open
`/apps/integriq/connections?app=openregister&link=1`. The standalone Integrations
page (`integrationsView`) SHALL NOT exist as a manifest page; its old route SHALL
redirect to the object detail page.

#### Scenario: an old integrations link opens the object detail page
- **GIVEN** a link to `/integrations/3/7/abc-123`
- **WHEN** the router resolves it
- **THEN** it SHALL redirect to the `objectDetail` route with register 3, schema 7 and id `abc-123`
- @e2e exclude a router redirect with no screen of its own, asserted by jest: src/router/redirects.spec.js

#### Scenario: the page opens on OpenRegister's own rows
@e2e tests/e2e/connections-page.spec.ts

- **GIVEN** integriq holds rows for openregister and other apps
- **WHEN** an admin opens Connections from the settings foldout
- **THEN** only rows with `app` equal to `openregister` SHALL be listed
- **AND** each status SHALL render as Configured, Limited, Not configured, Simulated, Not available or Error

#### Scenario: Add integration goes to integriq
@e2e tests/e2e/connections-page.spec.ts

- **GIVEN** the Connections page
- **WHEN** the admin chooses Add integration
- **THEN** the browser SHALL open integriq's Connections overview with `app=openregister` and `link=1`
- **AND** no generic Add button SHALL be offered

#### Scenario: without integriq the page says what is missing

- **GIVEN** integriq is not installed
- **WHEN** an admin opens `/settings/connections` by URL
- **THEN** the missing-app screen SHALL name Integriq
- **AND** the settings foldout SHALL NOT list Connections
