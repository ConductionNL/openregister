# Schema reads in one request

## What was wrong

A page asks OpenRegister one schema per object-list widget:
`GET /api/schemas/{schema}?register={register}`. nextcloud-vue's object store
reads a type's schema before it reads the type's objects, so on a board with
several list widgets (launchpad boards, dossiq and pipelinq dashboards) the
schema reads are a wave of their own, each its own request paying Nextcloud's
bootstrap (~45-55 ms of server CPU each on the sandbox reference stack), in the
same php-fpm pool as the page's other reads. On that stack a page's API phase
is server-CPU bound, so the request count is the lever (performance handoff,
perf-K1 4-5 Dec 2026: "each object-list widget reads its schema alone ...
needs an OR multi-schema read").

## What changes

- `POST /api/schemas/reads` takes `{reads: [{schema, register?, _extend?}]}`
  and answers `{results: [{status, data}]}` in the order asked. Each read is
  answered by the same code its `GET /api/schemas/{schema}` reaches
  (resolution inside the named register, the read guard, the refusals, the
  body), for the same caller; the batch request's `_lang` and
  `Accept-Language` apply to every read.
- Identical reads run once; at most 50 reads; a malformed batch is refused
  whole with 400. Not a public page, and a POST, so Nextcloud's request-token
  check stays.
- The platform capability advertises `schemaReadBatch: true`.

## Out of scope

- The client side: nextcloud-vue collects the schema reads its object store
  asks in the same task and sends them as one batch when the capability says
  so (its own change).
- Anonymous callers keep sending GETs.
