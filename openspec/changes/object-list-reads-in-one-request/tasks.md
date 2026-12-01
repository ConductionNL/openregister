# Tasks

## 1. Endpoint

- [x] 1.1 `ObjectsController::reads` (`POST /api/objects/reads`, literal, before the object create route, `#[Sheddable]`, not a public page) hands the reads to `ObjectReadBatch`, which validates the list (a list, at most 50 reads, scalar register and schema, string query) and answers identical reads once, every read through `index()` of a fresh controller built on `ObjectReadRequest`.
- [x] 1.2 A read's exception goes through OpenRegister's `afterException` chain and its response through the `afterController` chain, reverse registration order, transport recorders left out; a problem `instance` names the read's path; an unanswered exception is a logged 500.
- [x] 1.3 Each read is counted against `index()`'s `#[UserRateLimit]` under Nextcloud's key; a read over the limit answers 429.
- [x] 1.4 A read with a parameter in `UNBATCHABLE_PARAMS`, or any read of a batch with `X-Portal-Subject`, answers 422 `{batchable: false}`.
- [x] 1.4a A request-read parameter is batched when the batch request carries the same value itself (`?_lang=` on the POST), so the list widgets, which always send `_lang`, can batch; a read that differs from the batch request on one is refused as in 1.4.
- [x] 1.5 `PlatformCapability` publishes `objectReadBatch: true`.

## 2. Verification

- [x] 2.1 Unit tests: `ObjectReadRequestTest` (parameters, path, URI, identity of the caller), `ObjectReadBatchTest` (order, identical reads once, malformed batches and the cap, unbatchable params and the portal header, exception and response replay, transport recorders skipped, problem instance, rate limit), `MiddlewareReplayTest` (the order equal to `MiddlewareWiring`, reverse order, hand-on, recorders left out, portal header), `PlatformCapabilityTest`, `SheddableRoutesTest`.
- [x] 2.2 Live on the sandbox reference stack: bodies of a batch equal the bodies of the same GETs (dossiq list reads with filters, order, extend, watching, recent, paging, fields, facets; unknown register and schema give the same problem+json), in the PR body.
- [x] 2.3 A page before/after with the nextcloud-vue client change (nextcloud-vue#2558), in the PR body.
