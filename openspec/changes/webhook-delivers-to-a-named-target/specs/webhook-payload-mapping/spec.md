## ADDED Requirements

### Requirement: A per-target webhook delivers only to the URL it is given (REQ-PTD-001)

A webhook whose `configuration.perTargetDelivery` is true SHALL be a delivery
template. `WebhookService::dispatchTo()` SHALL check the URL it is given with
the same outbound guard as a stored webhook URL and queue one delivery job for
that URL; the job SHALL send to that URL with the webhook's method, headers,
secret and timeout, log the attempt on the webhook, and a retry SHALL go to the
URL of the failed attempt. An event fan-out SHALL never send to a per-target
webhook, and the target SHALL never be stored as the webhook's own URL.
`dispatchTo()` SHALL refuse a webhook that is not per target.

#### Scenario: An app sends one event to a peer

- **GIVEN** a webhook with `configuration.perTargetDelivery` true
- **WHEN** an app calls `dispatchTo()` with that webhook, an event and `https://peer.example.org/api/directory`
- **THEN** one delivery job is queued with that URL as its target
- **AND** the delivery is sent to that URL and logged on the webhook

#### Scenario: A failed delivery is retried to the same peer

- **GIVEN** a per-target delivery to a peer failed
- **WHEN** the retry job runs
- **THEN** the retry is sent to the URL of the failed attempt

#### Scenario: The event fan-out skips the template

- **GIVEN** a per-target webhook subscribed to an event
- **WHEN** that event is dispatched to its webhooks
- **THEN** no delivery is queued for the per-target webhook

#### Scenario: An internal address is refused before anything is queued

- **GIVEN** a per-target webhook
- **WHEN** an app calls `dispatchTo()` with `http://169.254.169.254/`
- **THEN** the call is refused and no job is queued
