## ADDED Requirements

### Requirement: A match rule on a column the queried table lacks grants nothing

When a conditional authorization rule's `match` names a property whose column
the queried magic table does not have, as happens when registers share a schema
and their tables diverged, the rule SHALL NOT reach SQL as a reference to that
column. On a grant path the rule SHALL grant nothing on that table. On the
conditional deny path the rows of that table SHALL be denied. The raw-SQL list
path and the QueryBuilder search path SHALL behave the same. A table whose
columns could not be read SHALL be judged by its schema alone, and a failed
read SHALL NOT be cached.

#### Scenario: A match rule on a missing column grants nothing, without an error
- **GIVEN** a schema whose authorization `match` names `depublication_date`, shared by two registers whose magic tables diverged, and one table has no such column
- **WHEN** an anonymous `/publications` listing with facets runs over both tables
- **THEN** it SHALL answer 200, and the conditional rule SHALL grant nothing on the table without the column
- **AND** the rule SHALL still grant on the table that has the column
- @e2e exclude {needs two registers with diverged magic tables; covered by RuleOnAMissingColumnTest}

#### Scenario: A deny rule on a missing column denies
- **GIVEN** a conditional deny rule whose `match` names a column the table lacks
- **WHEN** the list query is built
- **THEN** the rows of that table SHALL be denied, not let through as `NOT (1 = 0)`
- @e2e exclude {statement shape has no screen of its own; covered by RuleOnAMissingColumnTest}

#### Scenario: The QueryBuilder search path behaves the same
- **GIVEN** the same rules
- **WHEN** objects are searched through the QueryBuilder path
- **THEN** the outcome SHALL match the raw-SQL path in both scenarios above
- @e2e exclude {statement shape has no screen of its own; covered by RuleOnAMissingColumnTest}

#### Scenario: A failed column read is not cached
- **GIVEN** reading a table's columns fails once
- **WHEN** the next query on that table runs
- **THEN** the columns SHALL be read again, and a successful read is what is cached
- **AND** while the columns are unknown the rule SHALL be judged by the schema alone
- @e2e exclude {a failed catalogue read cannot be provoked from the browser; covered by RuleOnAMissingColumnTest}

#### Scenario: A scoped token's ceiling on a missing column reaches no row
- **GIVEN** a scoped token whose bound grant `match` names a property, and a magic table of the schema without that column
- **WHEN** the token lists objects over that table
- **THEN** the ceiling SHALL be `1 = 0` for that table, so no row is reached and the query runs
- **AND** on a table that has the column the ceiling SHALL narrow as before
- @e2e exclude {statement shape has no screen of its own; covered by TokenCeilingTest}
