## ADDED Requirements

### Requirement: An object list for a non-admin answers quickly on an instance with many schema tables
An object list for an ordinary user MUST NOT read catalogue data for tables it does not query. A hierarchy check MUST read the columns of the table it checks only, and a failed catalogue read MUST be logged once and not retried within the request.

#### Scenario: A small schema answers within 2 s on an instance with many tables
- GIVEN an instance with about 1,300 to 1,900 schema tables and a non-admin user
- WHEN the user lists objects of a small schema (`GET /api/objects/{register}/{schema}?_limit=1`)
- THEN the answer comes within 2 s

#### Scenario: A hierarchy check reads only its own table's columns
- GIVEN a schema that declares a parent property
- WHEN the hierarchy check asks whether its table carries the parent column
- THEN one catalogue query is made, for that table only
- @e2e exclude a query shape, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\HierarchyAndMatrixReachTheirCallersTest::testTheColumnsComeFromOneScopedCatalogueQuery
