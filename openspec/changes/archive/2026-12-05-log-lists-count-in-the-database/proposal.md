# The webhook and endpoint log lists count their totals in the database

## What was wrong

`GET /api/webhooks/logs` (the Webhooks > Logs page) and `GET /api/endpoints/logs`
answer `total` by reading **every** log row (an unbounded `findAll()` /
`findByWebhook()` / `findByEndpoint()` / `findByEndpoints()`), hydrating each into
an entity and `count()`ing the array. A log row is written per delivery, so the
cost grows without bound: with 20,000 webhook logs a 50-row page took 264-286 ms.

## What changes

- `FindAllNewestFirstTrait::countAll()` (webhook and endpoint log mappers, declared
  on both interfaces): `SELECT COUNT(*)` of the table.
- `WebhookLogMapper::countByWebhook()`, `EndpointLogMapper::countByEndpoints()`:
  the same filter as the matching list read, counted.
- `WebhooksController::logPage()` and `EndpointsController::logPage()`, and
  `EndpointLogMapper::findPage()` (the non-admin scoped list) use them. The
  outcome-filtered (`success=`) and owner-scoped webhook paths are unchanged.

Answers are identical.
