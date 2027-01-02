# Integrations refusal answers 403

## Why

Since #20123 the XWiki provider rethrows the upstream's refusal as a
`ProviderUnavailableException` with cause `provider-auth`, but
`ObjectIntegrationsController` mapped every such exception to 503. A user without
rights on an external page therefore saw "the service is down", and API clients
could not tell a refusal from an outage. The XWiki spec ("Permission Inheritance")
already says the backend's native 403 is surfaced verbatim.

## What changes

- `ObjectIntegrationsController::respondUnavailable()` answers 403 when the cause is
  `provider-auth` and 503 for every other cause. The body keeps its shape:
  `message`, `code` (now equal to the status) and `details.cause`.

## Impact

- Only the object integrations endpoints (`/api/objects/{register}/{schema}/{id}/integrations/{integrationId}...`).
  The lookup controllers (person, company, message dispatch, XWiki search) keep their own envelopes.
- The integrations tab is rendered by `@conduction/nextcloud-vue`; OpenRegister's own
  frontend has no cause-specific handling of these responses, so it shows the message for
  a 403 as for any other error.

Tracking: ConductionNL/openregister#20736
