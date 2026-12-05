# Aggregation reads in one request

## What was wrong

A manifest dashboard asks OpenRegister one aggregation per tile and chart:
`GET /api/objects/aggregations/{register}/{schema}/value`, `/grouped` and
`/timeseries`. Each is its own request, so each pays Nextcloud's bootstrap and
the page's reads queue for the same php-fpm workers. An integriq Dashboard
sends 16 of them (10 value counts, 6 timeseries), each 120-320 ms under the
page's concurrency, and they are the long pole of the page (performance
handoff, live-integriq-1, 30 Nov 2026). On the reference stack a page's API
phase costs about the sum of its requests' server time, so the per-request
floor is paid 16 times.

## What changes

- `POST /api/objects/aggregations/batch` takes `{reads: [{kind, register,
  schema, query}]}`, where `kind` is `value`, `grouped` or `timeseries` and
  `query` is the query string that read's GET would send. Each read runs
  through the same controller action its GET reaches, with its query string
  parsed as `$_GET` is, as the same caller: validation, filter spelling,
  RBAC, multitenancy and the aggregation cache are unchanged, and each answer
  is `{status, data, cache}` where `data` is the body its GET returns
  (a refusal carries the action's own `{error}` body; the problem-details
  envelope wraps HTTP responses, not batch items).
- Identical reads in one batch run once. A malformed batch, or more than 50
  reads, is refused whole with 400. A read that fails answers its own status
  (400, 403, 404, or 500 when it throws) and the others still answer.
- The batch is sheddable, like the reads it carries.
- The platform capability advertises `aggregationBatch: true`, so a client
  only posts the batch to an OpenRegister that serves it (an older one would
  route the path to the object create route).

## Out of scope

- The client side: nextcloud-vue collects the aggregation reads a page asks in
  the same task and sends them as one batch when the capability says so
  (its own change).
- Named aggregations (`/{name}`), reports and charts: not asked per tile.
