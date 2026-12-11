# Tasks

## 1. Endpoint

- [x] 1.1 `AggregationController::batch` (`POST /api/objects/aggregations/batch`, before the object create route, `#[Sheddable]`) hands the reads to `AggregationBatch`, which validates the list (a list, at most 50 reads, each with a known kind, scalar register and schema, string query), answers identical reads once and every read through `value()` / `grouped()` / `timeseries()` of a controller built on `AggregationReadRequest` (the batch request with the read's parsed query string, register and schema, method GET).
- [x] 1.2 A read that throws answers 500 with a generic message and is logged; the others still answer.
- [x] 1.3 `PlatformCapability` publishes `aggregationBatch: true`.

## 2. Verification

- [x] 2.1 Unit tests: `AggregationControllerBatchTest` (order, own query, body equal to the GET's, grouped groupBy and filter from the query string, identical reads once, per-read refusals 403/404/400, 500 on a throw, empty list, malformed batches, the cap, the read request's parameters and identity), `PlatformCapabilityTest::testTheAggregationBatchIsAdvertised`, `SheddableRoutesTest` lists the route.
- [x] 2.2 Live on the sandbox reference stack: answers of a batch equal the answers of the same GETs (success bodies equal, refusals the same status and error text), and a dashboard's timing before and after with the nextcloud-vue client change, in the PR body.
