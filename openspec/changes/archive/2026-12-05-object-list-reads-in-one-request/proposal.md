# Object list reads in one request

## What was wrong

A dashboard asks OpenRegister one object list per widget:
`GET /api/objects/{register}/{schema}?_limit=…&…`. The dossiq Dashboard fires
ten of them (plus three flow-task reads) in one wave, each its own request,
so each pays Nextcloud's bootstrap and they queue for the same php-fpm
workers: on the sandbox reference stack each takes 350-820 ms in the page,
while the same read answered inside one PHP process takes 2-24 ms
(performance handoff, perf-K2, 30 Nov 2026). The page's API phase costs the
per-request floor ten times over.

## What changes

- `POST /api/objects/reads` takes `{reads: [{register, schema, query}]}`,
  where `query` is the query string the read's GET would send, and answers
  `{results: [{status, data, headers}]}` in the order asked: each read is
  answered by the same `index()` action its GET reaches, as the same caller,
  with its own parameters, path and URI, its exception and its response
  handed through OpenRegister's middlewares as Nextcloud's dispatcher would,
  and counted against `index()`'s user rate limit.
- A read carrying a parameter that code below the controller reads from the
  request itself, or a batch sent with the portal subject header, is not
  batched: that read answers 422 `{batchable: false}` and the client sends it
  as its GET.
- Identical reads run once; at most 50 reads; a malformed batch is refused
  whole with 400. The route is sheddable and not a public page.
- The platform capability advertises `objectReadBatch: true`.

## Out of scope

- The client side: nextcloud-vue collects the list reads a page asks in the
  same task and sends them as one batch when the capability says so (its own
  change).
- Flow-task reads (`GET /api/flow-tasks`) and single-object reads: not part
  of this batch.
- Anonymous callers: they keep sending GETs.
