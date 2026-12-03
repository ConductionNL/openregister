# Zoeken en filteren (delta)

## ADDED Requirements

### Requirement: Free text reads a list property that declares a match type (REQ-FTL-01)

A `_search` term MUST read the same schema properties whether it carries search operators or not: every text property, and every other property that declares a `matchType` other than `range` (a list, object, number or boolean), unless encrypted or shown only through a logged reveal. A column that is not text MUST be compared as text, on PostgreSQL and on MySQL/MariaDB, so such a property can never make the query invalid.

#### Scenario: An old reference is found without operators
- **GIVEN** schema `case` with `formerReferences` of `type: array` (items `{application, reference}`) and `matchType: exact`
- **AND** a case whose `formerReferences` is `[{application: opencatalogi, reference: WOO-2026-001}]`
- **WHEN** a user searches with `?_search=WOO-2026-001`
- **THEN** that case MUST be in the results

#### Scenario: A parsed term on a list answers on PostgreSQL
- **GIVEN** the same schema on PostgreSQL without accent folding
- **WHEN** a user searches with `?_search=WOO-2026-X*`
- **THEN** the search MUST answer 200, not 500

#### Scenario: A list without a match type is not read
- **GIVEN** a property `tags` of `type: array` that declares no `matchType`
- **WHEN** a user searches with `?_search=foo`
- **THEN** the `tags` column MUST NOT be in the search conditions

### Requirement: Exact and prefix on a list match one of its string values (REQ-FTL-02)

On a list or object property, a declared `exact` match MUST look for the term as one whole string value anywhere in the property's JSON, and `prefix` for a string value that starts with the term, ignoring case. A part of a value MUST NOT match `exact`.

#### Scenario: Half a reference does not match exact
- **GIVEN** the case of REQ-FTL-01 with reference `WOO-2026-001`
- **WHEN** a user searches with `?_search=WOO-2026`
- **THEN** that case MUST NOT be found through `formerReferences`
