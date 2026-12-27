# webhook-payload-mapping: delta for webhook-delivery-withhold

## ADDED Requirements

### Requirement: An app can withhold one webhook delivery before it is sent

Right before OpenRegister sends a delivery to a webhook, on the first attempt
and on every retry, it MUST dispatch `WebhookDeliveryRequestedEvent`. The event
MUST carry the webhook's id, URL and configuration, the event name and the
payload. A listener that calls `withhold()` MUST stop that delivery: no request
is sent, no delivery log is opened, and the skip is logged with the listener's
reason. A delivery that no listener withholds MUST be sent as before. Other
webhooks of the same event MUST NOT be affected.

#### Scenario: A listener withholds one delivery
- GIVEN a webhook subscribed to object events, and an app listening to `WebhookDeliveryRequestedEvent`
- WHEN an object event is about to be delivered and the listener calls `withhold()` with a reason
- THEN no HTTP request is sent to that webhook, and the delivery is logged as skipped with that reason
- @e2e exclude covered by `tests/Unit/Service/Webhook/WebhookDeliveryWithholdTest.php::testAListenerWithholdsOneDelivery` (phpunit); backend behaviour with no browser surface

#### Scenario: Without a listener nothing changes
- GIVEN a webhook subscribed to object events and no listener that withholds
- WHEN an object event is delivered
- THEN the request is sent as before
- @e2e exclude covered by `tests/Unit/Service/Webhook/WebhookDeliveryWithholdTest.php::testAListenerThatPassesLetsTheDeliveryGo` and `::testWithoutTheHookNothingChanges` (phpunit); backend behaviour with no browser surface

#### Scenario: The listener sees the target and the payload
- GIVEN a webhook whose configuration carries `ownSystem: true`
- WHEN the event is dispatched for it
- THEN the listener reads the webhook's id, URL, configuration, the event name and the payload, so it can exempt the municipality's own systems
- @e2e exclude covered by `tests/Unit/Service/Webhook/WebhookDeliveryWithholdTest.php::testTheListenerSeesTheTargetAndThePayload` (phpunit); backend behaviour with no browser surface
