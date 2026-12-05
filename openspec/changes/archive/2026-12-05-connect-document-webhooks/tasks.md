# Tasks: connect-document-webhooks (openregister half)

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 4. -->

## 1. Declaration and delivery

- [x] 1.1 Add `lib/Event/AppWebhookEvents.php`: `declare()`, `payloadOf()`, `catalogue()`, request-scoped, refusing undeclarable classes. Verify: PHPUnit `tests/Unit/Event/AppWebhookEventsTest.php`.
- [x] 1.2 `WebhookEventListener::extractPayload()` falls back to `AppWebhookEvents::payloadOf()`. Verify: PHPUnit dispatches a declared app event and asserts the exact payload reaches `WebhookService::dispatchEvent()`.

## 2. Catalogue

- [x] 2.1 `WebhooksController::events()` appends the declared events. Verify: the events golden test is unchanged and PHPUnit asserts a declared event follows the built-in ones.

## 3. End to end

- [x] 3.1 With filinq declaring its events, a webhook for `OCA\Filinq\Event\Webhook\DocumentSignedEvent` receives one signed delivery when a signing request completes (filinq task 1.3). Live test; not done in unit tests.
  > Verified live 5 Dec (or-06, run 4): NC 34.0.6 on PostgreSQL 16, OpenRegister main e72c38d4, filinq development ee74e0a. A webhook on the Filinq class (with `configuration.allowPrivateTargets`, the receiver ran on the same host) got exactly one POST after a `signingRequest` went send, start, complete; `X-Webhook-Signature` equals HMAC-SHA256 of the body with the hook's secret; the payload carries `document.signed`, the file, the record, the actor, `signingRequestId`, `signedFileRef` and `signatureLevel`. Without the opt-in the loopback target is refused by `OutboundUrlGuard`, as designed.
