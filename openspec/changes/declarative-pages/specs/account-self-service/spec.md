## MODIFIED Requirements

### Requirement: The account page MUST offer only the scoped app password editor

The scoped app password editor MUST live in the user settings dialog as its own "Scoped app passwords" section, rendering the `TokensSection` editor, which reads `GET /apps/openregister/api/v1/tokens/grants` and opens `TokenGrantModal`. `/mijn-account` MUST redirect to the app with the `#user-settings` hash, which opens that dialog, so a bookmark to the old page lands on the section. The section MUST NOT render a password change, avatar, notification preference, activity, personal API token, data export or deactivation control, and MUST NOT call any route under `/api/user/me/`.

#### Scenario: The account page shows the scoped app password editor
- **GIVEN** a signed-in user opens `/mijn-account`
- **WHEN** the page loads
- **THEN** the browser is sent to the app with `#user-settings` and the user settings dialog opens
- **AND** a "Scoped app passwords" heading and a "Scope an app password" button MUST be shown
- **AND** no "Change password", "Create new token" or "Export my data" button MUST be shown

#### Scenario: The section reads only the granted app passwords
- **GIVEN** the `TokensSection` mounts
- **WHEN** it loads its data
- **THEN** its only request MUST be `GET /apps/openregister/api/v1/tokens/grants`
- **AND** a failed read MUST show "No app password carries a grant yet." without an error line
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/userSettings/TokensSection.spec.js 'reads only the granted app passwords, nothing under /user/me' (the one request is the grants read) and 'shows the empty notice when the list cannot be read' (the notice, and no error line)}
