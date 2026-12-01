## ADDED Requirements

### Requirement: A schema row is hydrated once per request

OpenRegister SHALL build a `Schema` from a stored schema row at most once per
request. When a lookup (a register-scoped slug or identifier, a filtered or an
unfiltered find) picks a row whose schema this request already built, it SHALL
answer that schema instead of building it again. Each lookup SHALL still run
its own query to decide which row it names, so the organisation filter and a
register's schema list keep deciding what resolves. A schema change in the
request SHALL drop the built schema, and nothing SHALL be kept across requests.

#### Scenario: the render reuses the schema the register resolved

- GIVEN a list read of register `dossiq` and schema slug `case`
- AND the slug resolved among the register's schemas to schema 7
- WHEN the render asks for schema 7 without the organisation filter
- THEN it gets the schema already built, and no schema query runs

#### Scenario: a register-scoped lookup still decides its row

- GIVEN schema 7 was built earlier in the request
- WHEN a lookup asks for schema 7 among a register's schemas that do not include 7
- THEN the lookup finds nothing

#### Scenario: the organisation filter still decides a filtered find

- GIVEN schema 7 was built earlier in the request by an unfiltered lookup
- WHEN a filtered find asks for an identifier the caller's organisation cannot see
- THEN the find fails as before
