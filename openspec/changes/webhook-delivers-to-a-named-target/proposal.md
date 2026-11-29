## Why

OpenCatalogi tells its federation peers when its directory changes, one peer
URL at a time (opencatalogi change `opencatalogi-delegate-broadcast-to-or-webhooks`).
It wants OpenRegister's webhook delivery for that: the background job, the
delivery log, the retry policy, the outbound address guard and the receiver
breaker. A webhook today has one fixed URL and is fanned out by an event to
every subscribed row, so the only fit was a stored webhook row per peer, which
an administrator sees and can edit while the app creates and prunes it as
listings change.

## What Changes

- A webhook whose `configuration.perTargetDelivery` is true is a delivery
  template: method, headers, secret, timeout and retry policy, no destination
  of its own.
- `WebhookService::dispatchTo(Webhook, WebhookEvent, string $url): bool` checks
  the URL with the outbound guard and queues one `WebhookDeliveryJob` for it
  (`target_url` in the job argument).
- `WebhookDeliveryJob` sends a per-target job to its `target_url`; a target on
  a webhook that is not per target, or a per-target job without one, is dropped
  with a warning.
- `WebhookRetryJob` retries a per-target delivery to the URL the failed attempt
  went to (the log's `url`).
- `dispatch()` (event fan-out) never sends to a per-target webhook.
- `configuration.payloadAsIs` sends the event payload itself as the body, so a
  receiver reading its own top-level fields (OpenCatalogi's `directory`) keeps
  working.
- `Webhook::forTarget()` makes the retargeted copy; its URL is never written
  back to the row when the statistics are saved.

## Impact

- Affected specs: `webhook-payload-mapping` (one added requirement).
- Affected code: `lib/Db/Webhook.php`, `lib/Service/WebhookService.php`,
  `lib/BackgroundJob/WebhookDeliveryJob.php`, `lib/BackgroundJob/WebhookRetryJob.php`.
- No migration: the flag lives in the existing `configuration` column.
