## ADDED Requirements

### Requirement: Delegations are answered and revoked on a screen

The app SHALL provide a delegations page that lists the caller's delegation requests and grants and lets the caller answer and revoke them.

#### Scenario: A pending request is answered without the API
- GIVEN a delegation request awaiting my answer
- WHEN I open the delegations screen and choose Allow or Deny
- THEN the request is answered through `POST /api/delegations/{uuid}/answer` and leaves the "awaiting my answer" list

#### Scenario: An existing grant is revoked from the screen
- GIVEN a grant listed under "over me"
- WHEN I choose Revoke and confirm
- THEN the grant is revoked through `POST /api/delegations/{uuid}/revoke` and leaves the list

#### Scenario: The screen shows the three lists
- GIVEN I hold, gave and await delegations
- WHEN I open the delegations screen
- THEN it shows "awaiting my answer", "over me" and "held by me" from `GET /api/delegations`

#### Scenario: The notification leads to the screen
- GIVEN a delegation request notification
- WHEN I click the notification
- THEN the delegations screen opens through the link `#/delegations?request=<uuid>`
