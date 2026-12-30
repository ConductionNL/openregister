## ADDED Requirements

### Requirement: An object list for a non-admin answers quickly on an instance with many schema tables
An object list for an ordinary user MUST NOT read catalogue data for tables it does not query. The hierarchy checks of one request MUST read the catalogue in one query that returns only the parent columns they ask about, whatever the number of registers and schemas, and a failed catalogue read MUST be logged once and not retried within the request.

#### Scenario: A small schema answers within 2 s on an instance with many tables
- GIVEN an instance with about 1,300 to 1,900 schema tables and a non-admin user
- WHEN the user lists objects of a small schema (`GET /api/objects/{register}/{schema}?_limit=1`)
- THEN the answer comes within 2 s

#### Scenario: The hierarchy checks of a request cost one catalogue query
- GIVEN hierarchical schemas held by many registers
- WHEN the hierarchy checks ask which tables carry the parent columns
- THEN one catalogue query is made, returning only the rows of those columns
- @e2e exclude a query shape, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\HierarchyAndMatrixReachTheirCallersTest::testManyRegistersCostOneCatalogueQuery and ::testTheColumnsComeFromOneScopedCatalogueQuery
