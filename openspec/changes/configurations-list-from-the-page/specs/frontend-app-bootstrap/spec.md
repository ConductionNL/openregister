# frontend-app-bootstrap

## ADDED Requirements

### Requirement: The Registers and Schemas pages take the configuration list from the page

The OpenRegister page SHALL carry, as the `configurations` initial state, what
`GET /api/configurations` answers the signed-in user. The Registers and Schemas pages SHALL
use that copy for their first configuration list, once per page load, and read the endpoint
when the page carries none. Every refresh after a write SHALL read the endpoint.

#### Scenario: opening the Registers page
- **GIVEN** a signed-in user opens the Registers page
- **WHEN** the page boots
- **THEN** it SHALL show the managed badges without a `GET /api/configurations` request
- @e2e exclude {request count is a timing property; covered by configurationListFromPage.spec.js and the live request count}

#### Scenario: importing a configuration later in the same page load
- **GIVEN** the page's copy was not used yet
- **WHEN** a configuration is imported
- **THEN** the store SHALL read the endpoint, and the page's copy SHALL not be used afterwards
- @e2e exclude {covered by configurationListFromPage.spec.js}
