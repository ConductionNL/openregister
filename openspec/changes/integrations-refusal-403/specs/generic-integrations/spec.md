## ADDED Requirements

### Requirement: The object integrations endpoint answers a provider refusal with 403

When a provider throws `ProviderUnavailableException` with cause `provider-auth` (the
upstream answered 401 or 403), `ObjectIntegrationsController` MUST answer HTTP 403 with
`details.cause` set to `provider-auth`, so the tab and API clients can tell "you may not
see this" apart from "the service is down". Every other cause MUST still answer HTTP 503
with `details.cause` (AD-23).

#### Scenario: A provider refusal answers 403

- **GIVEN** an integration provider that throws `ProviderUnavailableException` with cause `provider-auth`
- **WHEN** `ObjectIntegrationsController` turns it into a response
- **THEN** the response status MUST be 403 and `details.cause` MUST be `provider-auth`
- @e2e exclude covered by tests/Unit/Controller/ObjectIntegrationsControllerTest.php::testProviderAuthRefusalReturns403WithCause (phpunit)

#### Scenario: An outage still answers 503

- **GIVEN** a `ProviderUnavailableException` with any other cause
- **WHEN** the controller turns it into a response
- **THEN** the response status MUST be 503 with `details.cause` as before
- @e2e exclude covered by tests/Unit/Controller/ObjectIntegrationsControllerTest.php::testOtherUnavailableCausesStill503 (phpunit)
