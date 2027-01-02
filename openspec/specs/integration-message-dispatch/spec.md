# integration-message-dispatch Specification

## Purpose
Outbound SMS and WhatsApp sends through one OpenRegister dispatch leaf, so apps hand a message to a configured provider instead of carrying their own transport clients.

## Requirements

### Requirement: Outbound-messaging dispatch leaf

OpenRegister SHALL provide a `MessageDispatchProvider` integration leaf
(`storage = external`, `requiredApp = openconnector`) that POSTs one outbound
message (SMS or WhatsApp) through a named, admin-owned OpenConnector source via
`ExternalIntegrationRouter::call`, round-trips the raw provider response, and
degrades null-safely to `{ unavailable, cause }` (one of the AD-23 4-state
causes) rather than throwing when the source is unconfigured or down.

The leaf SHALL accept the target source per call (chosen from a fixed
allow-list of the seeded messaging sources — `cmcom-sms`, `messagebird-sms`,
`twilio-sms`, `whatsapp-cloud-api`, `whatsapp-bsp`) and SHALL reject any source
slug outside that allow-list before the router is invoked, so no caller can
point the leaf at an arbitrary source. The leaf SHALL NOT interpret the message
body shape — the consuming app composes the vendor-shaped payload — and SHALL
NOT log the request body (message bodies may carry PII). The leaf is send-only:
it exposes no listable linked things and is not surfaced as an object-sidebar
tab.

The provider SHALL carry only the raw dispatch. Provider selection + failover
ordering, the STOP / opt-out webhook receiver, WhatsApp template-approval, the
24h customer-service session window, consent + budget gating, dedupe, and
delivery-status reconciliation SHALL remain in the consuming app (pipelinq).

#### Scenario: dispatch POSTs through the named source

- GIVEN a seeded, enabled OpenConnector source `twilio-sms`
- WHEN the leaf dispatches a message with `source = twilio-sms`, a
  vendor-shaped `body`, and a send `path`
- THEN it issues a `POST` to that path through `ExternalIntegrationRouter`
  against the `twilio-sms` source and returns
  `{ status: 'sent', source: 'twilio-sms', response }`
- @e2e exclude an outbound call with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Integration\Providers\MessageDispatchProviderTest::testDispatchDelegatesPostToRouterWithBodyAndPath and phpunit:OCA\OpenRegister\Tests\Unit\Service\Integration\Providers\MessageDispatchProviderTest::testTheRouterSeesThePerCallSourceDuringDispatch

#### Scenario: an unknown source is rejected before the router

- GIVEN a dispatch request with `source = some-other-source`
- WHEN the leaf validates the source against the allow-list
- THEN it returns `{ unavailable: true, cause: 'openconnector-source-missing' }`
  without invoking the router
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Integration\Providers\MessageDispatchProviderTest::testDispatchRejectsUnknownSourceBeforeRouter

#### Scenario: a missing/down source degrades non-fatally

- GIVEN a seeded but dormant source (no credential) or an unreachable upstream
- WHEN the leaf dispatches a message through it
- THEN it returns `{ unavailable: true, cause }` (e.g. `upstream-service-down`)
  rather than throwing, so the consuming app never fatals (AD-23)
- @e2e exclude integration provider behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Integration\Providers\MessageDispatchProviderTest::testDispatchDegradesOnSourceMissing and phpunit:Service\Integration\Providers\MessageDispatchProviderTest::testDispatchDegradesOnUpstreamDown

### Requirement: Outbound-messaging send endpoints

OpenRegister SHALL expose `POST /api/integrations/sms/send` and
`POST /api/integrations/whatsapp/send`, each accepting `{ source, path, body,
headers? }`, gating `source` to that channel's allowed seeded sources (SMS:
`cmcom-sms` / `messagebird-sms` / `twilio-sms`; WhatsApp: `whatsapp-cloud-api`
/ `whatsapp-bsp`), dispatching through `MessageDispatchProvider`, and relaying a
degraded descriptor as a `503` carrying `details.cause`. A request missing
`source` or `path`, or carrying a `source` not valid for the channel, SHALL
return a `400`.

#### Scenario: a degraded dispatch becomes a 503 with cause

- GIVEN the seeded messaging sources are dormant (no credential)
- WHEN an authenticated client POSTs to `/api/integrations/sms/send` with a
  valid SMS `source` and a `path`
- THEN the endpoint responds `503` with `details.cause = 'upstream-service-down'`
  rather than a fatal
- @e2e exclude Cross-app backend behaviour — verified against the send endpoint, not a browser flow.

#### Scenario: a source outside the channel is rejected

- GIVEN a POST to `/api/integrations/sms/send` with `source = whatsapp-cloud-api`
- WHEN the endpoint validates the source against the SMS channel's allowed set
- THEN it responds `400` (the WhatsApp source is not valid for the SMS channel)
- @e2e exclude Backend guard — verified against the send endpoint, not a browser flow.

### Requirement: A send may be scheduled and bound to an object

The send endpoints SHALL accept an optional `sendAt` in the future and an
optional `object`. With `sendAt` the leaf SHALL store the composed message
as `scheduled` and answer 202 with its id; a `sendAt` in the past SHALL be
refused with 400. Scheduled and sent messages of an object SHALL be listable
by a user with `read` on it, and a scheduled one SHALL be cancellable by its
author or a user with `update` on the object. Scheduling, sending,
cancelling and failing SHALL write an audit entry on the bound object.

#### Scenario: a letter goes out on Monday morning

- **GIVEN** a case and a handler on Friday
- **WHEN** the handler sends an e-mail with `sendAt` Monday 08:00 bound to the case
- **THEN** the case lists one `scheduled` message, and after the Monday sweep it reads `sent` with the provider response
- @e2e exclude {the send happens in the cron sweep, which a browser cannot drive; covered by ScheduledMessageSweepTest. Scheduling and listing are driven in tests/e2e/ci/scheduled-message.spec.ts}

#### Scenario: a cancelled message never leaves

- **GIVEN** a scheduled message and its author
- **WHEN** the author cancels it before it is due
- **THEN** it reads `cancelled`, the sweep skips it and the object's audit trail records the cancellation
- @e2e exclude a backend cancel and sweep with no screen of its own; asserted by phpunit:Notifications\Service\Notification\ScheduledMessageSchedulerTest::testTheAuthorCancelsAndTheCancellationIsAudited (the message reads `cancelled` and `message.cancelled` is audited) and Notifications\Service\Notification\ScheduledMessagePolicyTest::testACancelledMessageIsNeverSentEvenWhenDue (the sweep's claim check refuses a cancelled row, even when due)

### Requirement: The scheduled sweep is bounded and sends once

A timed sweep SHALL claim due messages with a compare-and-set from
`scheduled` to `sending`, dispatch each through the dispatch provider,
record the response, and mark `sent` or `failed` with the cause. A degraded
dispatch SHALL be retried three times and then left `failed`. Batches SHALL
be capped per pass.

#### Scenario: two overlapping passes send once

- **GIVEN** one due message and two sweep passes started together
- **WHEN** both run
- **THEN** exactly one dispatch reaches the provider
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notifications\Service\Notification\ScheduledMessageSweepTest::testTwoPassesReadingTheSameRowSendOnce

### Requirement: E-mail is a channel of the dispatch leaf

The leaf SHALL expose `POST /api/integrations/email/send` over the seeded
source `smtp-mail`, accepting `{to, subject, text, html?, replyTo?}`, SHALL
mint an RFC `Message-ID` for every message and return it, and SHALL relay a
degraded source as 503 with `details.cause`.

#### Scenario: a sent e-mail carries a Message-ID

- **GIVEN** a configured `smtp-mail` source
- **WHEN** a client posts an e-mail
- **THEN** the response carries the `Message-ID` the leaf minted and the message left with that header
- @e2e exclude {backend send, verified against the endpoint with a mail sink, not a browser flow}
