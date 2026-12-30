---
status: done
---

# account-self-service Specification

## Purpose
Provides the signed-in user's account page in OpenRegister (`/mijn-account`). OpenRegister does not manage accounts: the password, avatar, notification settings, personal data and deactivation of an account are handled in Nextcloud's own personal settings. The page keeps only what is OpenRegister's own, the editor that narrows what an app password may do in OpenRegister.
## Requirements
### Requirement: The account page MUST offer only the scoped app password editor

The account page MUST render the `TokensSection` scoped app password editor, which reads `GET /apps/openregister/api/v1/tokens/grants` and opens `TokenGrantModal`. It MUST NOT render a password change, avatar, notification preference, activity, personal API token, data export or deactivation section, and MUST NOT call any route under `/api/user/me/`.

#### Scenario: The account page shows the scoped app password editor
- **GIVEN** a signed-in user opens `/mijn-account`
- **WHEN** the page renders
- **THEN** a "Scoped app passwords" heading and a "Scope an app password" button MUST be shown
- **AND** no "Change password", "Create new token" or "Export my data" button MUST be shown

#### Scenario: The section reads only the granted app passwords
- **GIVEN** the `TokensSection` mounts
- **WHEN** it loads its data
- **THEN** its only request MUST be `GET /apps/openregister/api/v1/tokens/grants`
- **AND** a failed read MUST show "No app password carries a grant yet." without an error line
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/userSettings/TokensSection.spec.js 'reads only the granted app passwords, nothing under /user/me' (the one request is the grants read) and 'shows the empty notice when the list cannot be read' (the notice, and no error line)}
