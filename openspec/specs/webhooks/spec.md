# webhooks Specification

## Purpose

TBD - created by archiving change publication-tells-its-source. Update Purpose after archive.

## Requirements

### Requirement: An update payload carries the object before and after

The webhook payload of `ObjectUpdatedEvent` SHALL carry `newObject`, the
serialised object after the update, and `oldObject`, the serialised object
before it, or null when the event has no old object. The keys `objectType`,
`action`, `object`, `objectUuid`, `register`, `schema` and `timestamp` SHALL
keep their values.

#### Scenario: A filter matches only the update that made the change

- **GIVEN** a webhook on `ObjectUpdatedEvent` with the filters `{"oldObject.status": "draft", "newObject.status": "final"}`
- **WHEN** an object moves from `draft` to `final`, and is then edited again
- **THEN** the first update passes the filters
- **AND** the edit after it does not
- @e2e exclude {server-side delivery filter with nothing on screen (a delivery reaches an outside receiver); asserted in tests/Unit/Service/WebhookServiceTest.php testPassesFiltersOnBothStatesMatchesOnlyTheChangingUpdate}

#### Scenario: An update without an old object

- **GIVEN** an `ObjectUpdatedEvent` without an old object
- **WHEN** its payload is built
- **THEN** `oldObject` is null and `object` equals `newObject`
- @e2e exclude {payload shape built server-side, nothing on screen; asserted in tests/Unit/Listener/WebhookEventListenerTest.php testObjectUpdatedEventCarriesBothStates (the second, old-less event)}
