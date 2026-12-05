# Tasks: API Integration Test Coverage to 100%

- [ ] Implement: Newman collection per API resource group with full CRUD lifecycle (live pass, decision 139)
- [ ] Implement: Error response testing for all HTTP error codes (400, 401, 403, 404, 409, 422, 500) (live pass, decision 139)
- [ ] Implement: Pagination, sorting, and filtering tests on all list endpoints
- [ ] Implement: Authentication matrix testing (admin, regular user, public, no-auth) (live pass, decision 139)
- [x] Implement: GraphQL endpoint integration testing (live pass, decision 139)
  - or-07, 5 Dec: `tests/integration/openregister-graphql-tests.postman_collection.json` run live (Nextcloud 34, PostgreSQL 16, OpenRegister main): 15 requests, 50 assertions, 0 failed.
- [x] Implement: MCP endpoint integration testing
  - or-07, 5 Dec: `tests/integration/openregister-api-mcp-sessions.postman_collection.json` run live: 19 requests, 22 assertions, 0 failed. The MCP session lives in the distributed cache, so an instance without a memcache (Nextcloud falls back to a null cache) answers every call after `initialize` with "Invalid or expired session"; the run used APCu as `memcache.local`.
- [ ] Implement: Webhook delivery and lifecycle testing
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
