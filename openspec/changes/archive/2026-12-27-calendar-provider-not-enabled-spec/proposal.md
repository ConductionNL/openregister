# Calendar provider: not enabled rather than hidden

## Why

The scenario "Provider hidden when Calendar app is missing" says `GET /api/integrations/calendar` answers 404 and the capabilities leave `calendar` out. The code does neither, on purpose. `IntegrationsCapability::publicDescriptor()` lists every provider with `enabled`, `requiredApp` and `available`, so a client can tell an integration exists but its backing app is not installed. The show endpoint answers 404 only for an id that is not registered.

## What changes

MODIFIED `integration-calendar`: the scenario states the code's contract. `getEnabled()` leaves the provider out, and the endpoint answers its descriptor with `enabled: false`, and the capabilities list it with `enabled: false` and `available: false`. The scenario links to the unit tests that assert it. No code changes.

Tracking story: ConductionNL/openregister#17807.
