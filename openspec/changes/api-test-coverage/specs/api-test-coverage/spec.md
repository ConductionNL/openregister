# api-test-coverage Delta: api-test-coverage

Every other requirement of this change is already in `openspec/specs/api-test-coverage/spec.md` word for word; only the four below change.

## MODIFIED Requirements

### Requirement: Pagination, sorting, and filtering tests on all list endpoints

Every `GET` endpoint that returns a collection (index routes) SHALL be tested with pagination parameters, sort parameters, and filter parameters. These tests verify the NL API Design Rules compliance for collection endpoints.

#### Scenario: Pagination with limit and offset
- **GIVEN** a register with 25+ objects
- **WHEN** `GET /api/objects/{register}/{schema}?_limit=10&_offset=0` is called
- **THEN** the response SHALL return exactly 10 items
- **AND** the response SHALL include pagination metadata (`total`, `page`, `pages` or equivalent)
- **AND WHEN** `_offset=10` is used
- **THEN** the response SHALL return the next 10 items with no overlap
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'objects: _limit=10&_offset=0' (exactly 10, total 25, page 1, pages 3) and 'objects: _limit=10&_offset=10 is the next ten'}

#### Scenario: Pagination with page and limit
- **GIVEN** a register with 25+ objects
- **WHEN** `GET /api/objects/{register}/{schema}?_page=2&_limit=10` is called
- **THEN** the response SHALL return items 11-20
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), request 'objects: _page=2&_limit=10 is items 11-20'}

#### Scenario: Sorting ascending and descending
- **GIVEN** a register with objects having varying `title` values
- **WHEN** `GET /api/objects/{register}/{schema}?_order[title]=asc` is called
- **THEN** the results SHALL be sorted alphabetically A-Z by title
- **AND WHEN** `_order[title]=desc` is used
- **THEN** results SHALL be sorted Z-A
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'objects: _order[name]=asc' and 'objects: _order[name]=desc' (sorted A-Z and Z-A)}

#### Scenario: Filtering by property value
- **GIVEN** objects with a `status` property having values `draft`, `published`, `archived`
- **WHEN** `GET /api/objects/{register}/{schema}?status=published` is called
- **THEN** only objects with `status=published` SHALL be returned
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), request 'objects: filter by property value' (colour=blue answers only the 8 blue objects, total 8)}

#### Scenario: Filtering by date range
- **GIVEN** objects created on different dates
- **WHEN** `GET /api/objects/{register}/{schema}?@self[created][gte]=2024-01-01T00:00:00&@self[created][lte]=2024-12-31T23:59:59` is called (the metadata filter syntax of `docs/Features/search.md`)
- **THEN** only objects created within that range SHALL be returned
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'objects: created within a range' (all 25), 'objects: created before a past date' (none) and 'objects: created after a past date'}

#### Scenario: Empty collection returns valid response
- **GIVEN** a register/schema combination with zero objects
- **WHEN** `GET /api/objects/{register}/{schema}` is called
- **THEN** the response SHALL return HTTP 200 with an empty array and `total: 0`
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-list-paging (tests/integration/openregister-list-paging.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), request 'objects: an empty collection is a valid answer' (200, results [], total 0)}

### Requirement: Search and advanced filtering tests (full-text, faceted, vector)

Search functionality spans multiple controllers (SearchController, SolrController, FileSearchController). Tests SHALL cover basic keyword search, faceted search, semantic/vector search, and hybrid search.

#### Scenario: Basic keyword search
- **GIVEN** indexed objects
- **WHEN** `GET /api/search?query=keyword` is called
- **THEN** the objects holding the keyword SHALL be returned, and none for a keyword no object holds
- **AND** `_search` on an object list SHALL narrow it the same way, also together with a property filter
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-search-filtering (tests/integration/openregister-search-filtering.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'global search finds a word only one object holds', 'global search for a word nobody holds', '_search on the list matches a property's text' and '_search together with a filter'}

#### Scenario: Faceted search
- **GIVEN** objects with a property taking several values
- **WHEN** `GET /api/objects/{register}/{schema}?_facets[<property>][type]=terms` is called
- **THEN** the facet SHALL count the objects per value, and a filter on the list SHALL narrow the counts
- **AND** `_facetable=true` SHALL list the metadata and property fields that can be faceted
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-search-filtering (tests/integration/openregister-search-filtering.postman_collection.json, a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests '_facets terms on a property counts each value', 'facets follow the filter' and '_facetable lists what can be faceted'}

#### Scenario: Semantic vector search
- **GIVEN** files with vector embeddings
- **WHEN** `POST /api/search/files/semantic` is called with a natural language query
- **THEN** semantically similar file chunks SHALL be returned, ranked by similarity

#### Scenario: Hybrid search combines keyword and semantic
- **GIVEN** files with extracted text and embeddings
- **WHEN** `POST /api/search/files/hybrid` is called
- **THEN** results SHALL carry a combined score from keyword and semantic relevance, with the weights reported

#### Scenario: Vector statistics
- **GIVEN** objects and files with varying vectorization states
- **WHEN** `GET /api/vectors/stats` is called
- **THEN** the response SHALL include the vector counts per entity type and per model

#### Scenario: Test vector embedding
- **GIVEN** an embedding provider
- **WHEN** `POST /api/vectors/test-embedding` is called with the provider, its configuration and sample text
- **THEN** the response SHALL report the vector length and sample values

### Requirement: Modular collection structure aligned with API domains

The Newman collections SHALL be organised by API domain, one Postman collection per domain, kept under `tests/integration/` unless the domain has its own test folder (`tests/newman/`, `tests/federation/`). `tests/newman/run-all.sh` SHALL name every domain it runs by default (`DOMAIN_ORDER`) and the collection file of each (`DOMAIN_COLLECTIONS`); a domain that needs an external stand-in (an embedding model, a scanner) SHALL be opt-in through `COLLECTIONS=<domain>` rather than part of the default run.

#### Scenario: Every default domain has its collection on disk

- **GIVEN** the domains `tests/newman/run-all.sh` runs by default
- **WHEN** the API coverage unit test reads `DOMAIN_ORDER` and `DOMAIN_COLLECTIONS`
- **THEN** every domain SHALL map to a collection file
- **AND** every file SHALL exist and parse as a Postman v2.1 collection
- @e2e exclude {a test-wiring rule with no screen of its own; asserted by phpunit:ApiCoverage\ApiCoverageCommandsTest::testEveryDefaultDomainHasACollection (every DOMAIN_ORDER domain maps to a collection, listed once) and testEveryCollectionIsAPostmanCollectionOnDisk (each file exists and parses as a Postman v2.1 collection)}

#### Scenario: An opt-in domain runs only when named

- **GIVEN** a domain that needs an external stand-in, such as `vector-search`
- **WHEN** `run-all.sh` runs without `COLLECTIONS`
- **THEN** that domain SHALL NOT run
- **AND** `COLLECTIONS=vector-search bash tests/newman/run-all.sh` SHALL run it

### Requirement: Add API coverage commands to composer.json

`composer.json` SHALL offer the API test commands: `test:newman` runs every default domain through `tests/newman/run-all.sh`, `test:newman:fail-fast` stops at the first failing domain, and `test:api` runs the PHPUnit `Integration Tests` suite. The PCOV coverage commands belong to the CI integration requirement.

#### Scenario: The commands run the orchestrator

- **GIVEN** `composer.json`
- **THEN** `test:newman` SHALL be `bash tests/newman/run-all.sh`
- **AND** `test:newman:fail-fast` SHALL be `FAIL_FAST=1 bash tests/newman/run-all.sh`
- **AND** `test:api` SHALL run the `Integration Tests` test suite
- @e2e exclude {composer script wiring with no screen of its own; asserted by phpunit:ApiCoverage\ApiCoverageCommandsTest::testTheApiCoverageCommandsRunTheOrchestrator (test:newman is 'bash tests/newman/run-all.sh', test:newman:fail-fast sets FAIL_FAST=1, test:api runs the Integration Tests suite)}

## RENAMED Requirements

- FROM: `### Requirement: Modular collection structure`
- TO: `### Requirement: Modular collection structure aligned with API domains`
- FROM: `### Requirement: Add API coverage commands`
- TO: `### Requirement: Add API coverage commands to composer.json`
