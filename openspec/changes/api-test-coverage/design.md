# Design: API Integration Test Coverage to 100%

## Approach
Implement the requirements defined in the spec using OpenRegister's existing service architecture.

## Files Affected
- `tests/integration/`
- `tests/integration/coverage-prepend.php`
- `tests/integration/magic-mapper-import.postman_collection.json`
- `tests/integration/openregister-crud.postman_collection.json`
- `tests/integration/openregister-referential-integrity.postman_collection.json`
- `tests/newman/`
- `tests/newman/agent-cms-testing.postman_collection.json`
- `tests/performance/`
- `tests/performance/performance-test-collection.json`
- `tests/postman/`
- `tests/integration/openregister-crud-tests.postman_collection.json`
- `tests/integration/openregister-graphql-tests.postman_collection.json`
- `tests/integration/openregister-relations-tests.postman_collection.json`

## Context moved from the delta spec (or-07, 5 Dec 2026)

The delta spec carried the analysis below as spec sections; a delta holds requirements only, so it lives here now. Counts are from when the change was written.

### Current State

- **386 API routes** defined in `appinfo/routes.php` (354 API endpoints + 22 page routes + 9 resource controller groups generating ~45 auto-routes)
- **8 existing Postman/Newman collections** across three directories:
  - `tests/integration/openregister-crud.postman_collection.json` (5837 lines, ~199 tests per storage mode)
  - `tests/integration/openregister-referential-integrity.postman_collection.json` (818 lines)
  - `tests/integration/magic-mapper-import.postman_collection.json` (295 lines)
  - `tests/integration/openregister-crud-tests.postman_collection.json` (605 lines)
  - `tests/integration/openregister-relations-tests.postman_collection.json` (1772 lines)
  - `tests/integration/openregister-graphql-tests.postman_collection.json` (505 lines)
  - `tests/newman/agent-cms-testing.postman_collection.json` (469 lines)
  - `tests/performance/performance-test-collection.json` (274 lines)
- **Dual-storage testing** in CI: `run-dual-storage-tests.sh` runs collections against both Normal (JSON blob) and Magic Mapper (SQL) storage modes
- **CI pipeline** defined in `.github/workflows/code-quality.yml` -- Newman runs are delegated to a database-tests workflow matrix (PostgreSQL/MySQL x Normal/MagicMapper)
- **0% PCOV coverage measurement** from integration tests -- no `coverage-prepend.php` exists
- **50 controllers** identified in `lib/Controller/` (38 root + 12 Settings sub-controllers)
- **Public endpoints** exist on: ObjectsController, GraphQLController, McpController, OasController, NamesController, UserController, FilesController (annotated with `@PublicPage`)
- **CORS-enabled endpoints**: McpServerController, GraphQLController, GraphQLSubscriptionController, McpController

### Estimated Scope

| Category | New Requests | New Collections |
|----------|-------------|-----------------|
| Expand existing CRUD collection (error paths, pagination, auth matrix) | ~50 | 0 |
| Settings endpoints (12 controllers) | ~150 | 1 |
| File operations (upload, extraction, search, anonymization) | ~70 | 1 |
| Webhooks & workflow engines | ~50 | 1 |
| Search & filtering (keyword, semantic, hybrid, vectors) | ~60 | 1 |
| Authorization & multi-tenancy | ~50 | 1 |
| GraphQL (upgrade from postman/) | ~40 | 1 |
| MCP (discovery + JSON-RPC) | ~30 | 1 |
| Advanced features (dashboard, config, chat, agents, bulk, etc.) | ~100 | 1 |
| Performance baselines | ~20 | 0 (consolidate existing) |
| Coverage infrastructure (PCOV, scripts, CI) | -- | 0 |
| **Total** | **~620 new requests** | **8 new collections** |

#### Current Implementation Status
- **Implemented:**
  - Core CRUD collection with ~199 tests per storage mode covering registers, schemas, objects, organisations
  - Referential integrity collection testing cascading deletes
  - Magic mapper import collection for CSV import testing
  - Additional test collections in `tests/postman/` (GraphQL, CRUD, relations)
  - Agent CMS testing collection in `tests/newman/`
  - Performance test collection in `tests/performance/`
  - Dual-storage runner script (`run-dual-storage-tests.sh`)
  - CI pipeline in `.github/workflows/code-quality.yml` with `enable-newman: false` (delegated to database-tests workflow)
  - Coverage guard integration (`enable-coverage-guard: true` in code-quality.yml)
- **NOT implemented:**
  - PCOV coverage collection during Newman/API test runs (no `coverage-prepend.php`)
  - Coverage merge or dual reporting (unit + API)
  - Settings endpoint collections (90 routes untested)
  - File operations, webhook lifecycle, search, auth, GraphQL, MCP, and advanced feature test collections
  - Multi-tenancy isolation tests via Newman
  - Concurrent request tests
  - Performance regression baselines in CI
  - Composer scripts for API coverage commands
- **Partial:**
  - Core CRUD resources have ~27% route coverage; most resource groups at 0%
  - GraphQL tests exist in `tests/postman/` but not integrated into CI Newman runs
  - Performance tests exist but not integrated into CI pipeline

#### Standards & References
- Newman/Postman collection format v2.1
- OpenAPI 3.0 (routes should align with OAS spec generated by `OasService` via `GET /api/registers/{id}/oas`)
- PHP PCOV extension for code coverage
- PHPUnit clover XML format for coverage reports
- CloudEvents 1.0 specification for webhook delivery format
- JSON-RPC 2.0 specification for MCP standard protocol
- GraphQL specification (June 2018) for query/mutation/subscription testing
- NL API Design Rules (API-01 through API-58) for pagination, filtering, sorting, error format, and HATEOAS compliance
- Nextcloud CI best practices for app testing
- Related spec: `unit-test-coverage` (complementary -- covers PHP-level unit testing with PHPUnit)

#### Specificity Assessment
- The spec is highly specific: it lists every route from `appinfo/routes.php` grouped by controller, with exact endpoints per scenario, exact HTTP verbs, and concrete test counts.
- Coverage infrastructure is well-defined with PCOV prepend/merge approach and CI integration points.
- The 12 Settings controllers are enumerated with every route explicitly listed.
- Public endpoints (`@PublicPage`) and CORS endpoints (`@CORS`) are identified from source code annotations for authentication matrix testing.
- Open questions:
  - Should the coverage target be 100% route coverage or 95% (allowing some admin-only debug routes to be excluded)?
  - What webhook target URL should be used in CI for delivery testing? (Options: httpbin.org, local echo server, or mock server)
  - Should GraphQL subscription (SSE) tests run in Newman or require a separate tool? (Newman has limited SSE support)
  - Priority ordering: which collections should be built first? (Recommendation: Settings > Files > Webhooks > Search > Auth > GraphQL > MCP > Advanced)
