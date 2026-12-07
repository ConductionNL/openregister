## ADDED Requirements

### Requirement: A render resolves each schema reference once

The object render SHALL look up each schema reference at most once while its
caches live, whether the reference resolves to a schema or not. A reference
that names no schema SHALL be remembered as unresolved, so that the rows and
extended properties after the first do not query for it again. Clearing the
render caches SHALL forget unresolved references as well as resolved ones.

#### Scenario: a list whose extended property names no schema

- GIVEN a schema whose extended property carries `$ref: "#/components/schemas/casetype"`, which resolves to no schema
- WHEN a page of 20 objects is read with that property extended
- THEN the reference is looked up once for the page, not once per object

#### Scenario: clearing the caches asks again

- GIVEN a reference remembered as unresolved
- WHEN the render caches are cleared and the reference is asked for again
- THEN it is looked up again
