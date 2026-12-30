# Tasks: webhook-delivery-withhold

- [x] A typed `WebhookDeliveryRequestedEvent` with `withhold(reason)` and read-only accessors
- [x] `WebhookService` dispatches it at delivery time (first attempts and retries) and skips a withheld delivery with its reason
- [x] Unit tests for a withheld, a passed and an untouched delivery
