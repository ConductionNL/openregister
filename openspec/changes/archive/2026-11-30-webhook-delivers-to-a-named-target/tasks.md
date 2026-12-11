# Tasks: webhook-delivers-to-a-named-target

- [x] 1.1 `Webhook::PER_TARGET_DELIVERY`, `deliversPerTarget()` and `forTarget()` (the copy's URL is not marked for update).
- [x] 1.2 `WebhookService::dispatchTo()`: per-target check, outbound guard, one job with `target_url`; `dispatch()` skips per-target webhooks.
- [x] 1.3 `WebhookDeliveryJob` sends to `target_url` for a per-target webhook and drops a mismatched job; `WebhookRetryJob` retries to the log's URL.
- [x] 2.1 PHPUnit `tests/Unit/Service/WebhookPerTargetDeliveryTest.php`: the queued job, the refusals, the fan-out skip, the copy never storing its URL, the job's target, the dropped mismatch, the retry target.
- [x] 1.4 `configuration.payloadAsIs` (`Webhook::sendsPayloadAsIs()`): `buildPayload()` sends the event payload unwrapped (REQ-PTD-002). Test: `WebhookPerTargetDeliveryTest::testAPayloadAsIsWebhookSendsThePayloadUnwrapped`.
