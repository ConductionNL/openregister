# Tasks

## 1. Endpoint

- [x] 1.1 `SchemasController::reads` (`POST /api/schemas/reads`, not a public page, user rate limit as `show()`) hands the reads to `SchemaReadBatch`, which validates the list (a non-empty list, at most 50 reads, a scalar schema, an optional scalar register, an optional list of strings to extend), answers identical reads once, and answers each read through `SchemasController::readSchema()`, the code `show()` runs.
- [x] 1.2 `show()` reads through the same `readSchema()`; the register is passed in rather than read from the request, so a batched read is scoped by its own register only.
- [x] 1.3 `PlatformCapability` publishes `schemaReadBatch: true`.

## 2. Verification

- [x] 2.1 Unit tests: `SchemaReadBatchTest` (order, statuses, identical reads once, empty register, malformed batches and the cap), `SchemasControllerReadsTest` (a batched read answers as its GET, a found and a missing schema, the batch request's own `register` does not scope an entry, a malformed batch reads nothing), `PlatformCapabilityTest`; the existing SchemasController tests stay green.
- [x] 2.2 Live on the sandbox reference stack: the bodies of a batch equal the bodies of the same GETs (dossiq `case`, `caseType`, `statusType` in register `dossiq`, `_lang=en`); a slug the register does not carry gives the same 404 diagnosis.
- [ ] 2.3 A page before/after with the nextcloud-vue client change.
