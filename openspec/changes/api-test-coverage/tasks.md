# Tasks: API Integration Test Coverage to 100%

- [ ] Implement: Newman collection per API resource group with full CRUD lifecycle (live pass, decision 139)
- [x] Implement: Error response testing for all HTTP error codes (400, 401, 403, 404, 409, 422, 500) (live pass, decision 139)
  - or-07, 5 Dec run 3: `openregister-error-matrix` now sets up its own register, schema and regular user and covers 400 (non-object body, missing required property, upsert on a non-constraint), 401 (admin route without a session), 403 (regular user on an admin route and on settings), 404, 409 (`_failIfExists` on an existing id), 422 (duplicate on a `refuse` constraint, machine credential without a grant, geo). 500 has no deterministic trigger by design; the collection asserts malformed paging and invalid JSON stay below 500. Live on Nextcloud 34, MariaDB, OpenRegister main: 23 requests, 36 assertions, 0 failed, twice in a row.
- [x] Implement: Pagination, sorting, and filtering tests on all list endpoints
  - or-07, 5 Dec run 4: `openregister-list-paging` (in `run-all.sh` as `list-paging`) sets up a register, two schemas and 25 objects and removes them again. Objects: `_limit`/`_offset`, `_page`, no overlap between pages, the last page and a page past the end, `_order` asc/desc on text and numbers, sorting with paging, a property value, a value list, `gte`/`lt`, filter with paging, `_search`, `@self[created]` ranges, an empty collection (`total: 0`). Registers and schemas: `_limit`, `_page`, `_offset`, `filters[title]`; audit trails: `_limit` with `total` and `pages`. Live on Nextcloud 34 + MariaDB, OpenRegister main: 83 requests, 120 assertions, 0 failed. The run found `offset` echoed as a string when `_offset` is given, and `_offset=abc` answering 500 (a TypeError in the page arithmetic); `SearchPaging` now answers the offset as a number and treats a non-numeric one as no offset (`SearchPagingWindowTest`, and a no-5xx case in `openregister-error-matrix`, now 24 requests, 37 assertions, 0 failed).
  - Not covered because the API has no such feature: the register and schema lists ignore `_order` (always id order) and answer `results` only, without `total`/`pages`. That is a product gap for those endpoints, not a test gap.
- [x] Implement: Authentication matrix testing (admin, regular user, public, no-auth) (live pass, decision 139)
  - or-07, 5 Dec run 3: `openregister-auth-matrix` adds a regular user (lists registers, reads and creates objects of an open schema, 403 on settings and machine credentials), anonymous on non-public data (empty listing, create refused, settings 401) and a wrong password (401). The collection clears the cookie jar before every request: Nextcloud prefers a session cookie over Basic auth, so without it one identity leaks into the next. Live: 24 requests, 28 assertions, 0 failed.
- [x] Implement: GraphQL endpoint integration testing (live pass, decision 139)
  - or-07, 5 Dec: `tests/integration/openregister-graphql-tests.postman_collection.json` run live (Nextcloud 34, PostgreSQL 16, OpenRegister main): 15 requests, 50 assertions, 0 failed.
- [x] Implement: MCP endpoint integration testing
  - or-07, 5 Dec: `tests/integration/openregister-api-mcp-sessions.postman_collection.json` run live: 19 requests, 22 assertions, 0 failed. The MCP session lives in the distributed cache, so an instance without a memcache (Nextcloud falls back to a null cache) answers every call after `initialize` with "Invalid or expired session"; the run used APCu as `memcache.local`.
- [x] Implement: Webhook delivery and lifecycle testing
  - or-07, 5 Dec run 3: `tests/integration/openregister-webhook-lifecycle.postman_collection.json` (in run-all.sh as `webhook-lifecycle`): event catalogue, create, read, list, a test delivery, its log row and statistics, disable, delete, 404 after. The target is the instance itself, so the outbound guard refuses every delivery (loopback) and logs it with that reason: the collection proves an attempt is made and recorded, not remote receipt (CI has no outbound network). Object-event deliveries are queued for the background job; seen live by running cron (stats went from 1 to 2 failed attempts after an object create). Live on Nextcloud 34, MariaDB, OpenRegister main: 10 requests, 18 assertions, 0 failed, twice.
- [ ] Implement: Multi-tenancy isolation testing
- [ ] Implement: Performance baseline tests with response time thresholds
- [ ] Implement: Settings controller coverage (12 controllers, ~90 routes)
- [ ] Implement: File operations testing (upload, download, extraction, search, anonymization) (live pass, decision 139)
- [ ] Implement: Concurrent request testing for race conditions
- [ ] Implement: Search and advanced filtering tests (full-text, faceted, vector)
- [ ] Implement: CI integration with automated Newman runs and PCOV coverage (live pass, decision 139)
- [ ] Implement: Test data setup and teardown for idempotent test runs
- [ ] Implement: Postman test script patterns with schema validation
- [ ] Implement: Modular collection structure aligned with API domains
- [x] Implement: Add API coverage commands to composer.json (code exists; guarded by tests/Unit/ApiCoverage/ApiCoverageCommandsTest.php, which also checks every collection run-all.sh names)

## Live pass, or-07, 5 Dec 2026

Run against Nextcloud 34, PostgreSQL 16, OpenRegister main. Green, but not enough for the task they map to:
- Error codes: `openregister-error-matrix` 3 requests, 4 assertions, 0 failed; it covers 404 and the geo 422s only. Probed live: 400 (an object body that is not an object, or a missing required property), 401 (an admin route without a session), 403 (a non-administrator on an admin route), 422 (a duplicate on a `refuse` unique constraint, a machine credential without a grant). 409 has no deterministic trigger in object CRUD (a `refuse` identity cannot hold two records) and 500 none at all.
- Authentication matrix: `openregister-auth-matrix` 5 requests, 6 assertions, 0 failed; it has admin and anonymous, no regular user.
- File operations: `openregister-files-domain` 3 requests, 5 assertions, 0 failed; no upload, download, extraction or anonymisation.
- Search and filtering: `openregister-unified-search` 15/23, `openregister-search-dutch-stemming` 12/16, `openregister-in-or-empty-filter` 34/43, `tests/newman/openregister-case-insensitive-ordering` 23/34 (requests/assertions), 0 failed; no facet or vector search case.
