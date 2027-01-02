## ADDED Requirements

### Requirement: Delegations are answered and revoked on a screen

The app SHALL provide a delegations page that lists the caller's delegation requests and grants and lets the caller answer and revoke them.

#### Scenario: A pending request is answered without the API
- GIVEN a delegation request awaiting my answer
- WHEN I open the delegations screen and choose Allow or Deny
- THEN the request is answered through `POST /api/delegations/{uuid}/answer` and leaves the "awaiting my answer" list
- @e2e exclude {the answer route is asserted by the delegation unit tests and the page declares it in src/manifest.d/delegations-page.json, checked by src/manifest.delegations.spec.js; a Playwright run needs a second user's pending request and is left to a follow-up}

#### Scenario: An existing grant is revoked from the screen
- GIVEN a grant listed under "over me" with status granted
- WHEN I choose Revoke
- THEN the grant is revoked through `POST /api/delegations/{uuid}/revoke` and leaves the list
- NOTE: there is no confirmation step yet. The record list does not pass the row to an `open-modal` row action (no `object`, no `objectId`), so a confirmation dialog would post without the grant's uuid. The confirmation returns when the library passes the row.
- @e2e exclude {the revoke route is declared in appinfo/routes.php and the page's row action is checked by src/manifest.delegations.spec.js; the revoke endpoint itself is covered by the delegation unit tests}

#### Scenario: The screen shows the three lists
- GIVEN I hold, gave and await delegations
- WHEN I open the delegations screen
- THEN it shows "awaiting my answer", "over me" and "held by me" from `GET /api/delegations`
- @e2e exclude {the page reads the three keys DelegationController::index returns, checked by src/manifest.delegations.spec.js; a rendered check is part of the follow-up with the stack}

#### Scenario: The notification leads to the screen
- GIVEN a delegation request notification
- WHEN I click the notification
- THEN the delegations screen opens through the link `#/delegations?request=<uuid>`
- @e2e exclude {a server-side render of the notification, asserted by the golden file tests/Unit/Notification/Golden/notifier-render.json through NotifierRenderGoldenTest}
