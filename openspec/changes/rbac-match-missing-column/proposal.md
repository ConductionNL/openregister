# A match rule on a column the table lacks grants nothing

## Why

Registers can share a schema while their magic tables diverge: one table never
got a column for a property the schema declares. An authorization `match` rule
on that property was compiled into SQL that names the missing column, so the
whole query failed with a server error. On a public publications listing with
facets over two such tables, one diverged table turned the page into a 500
(openregister#11364, story openregister#17407).

## What changes

- The rule-key check (`RuleColumns::admits()`) also asks whether the queried
  table has the column a key renders to, for plain keys and for the root of a
  nested JSON path. The handler reads the columns through the mapper's own
  column cache (`MagicMapper::tableColumnSet()`), the same reader the facet
  handler uses.
- A grant whose key names a missing column compiles to `1 = 0`: it grants
  nothing on that table and still grants on a table that has the column.
- A conditional deny whose key names a missing column does not compile, so the
  list is denied (fail closed), never let through as `NOT (1 = 0)`.
- The raw-SQL list path and the QueryBuilder search path both read the rule
  through the same check, so they behave the same.
- A table whose columns could not be read is judged by the schema alone, as
  before, and a failed read is not cached, so the next query reads again. This
  avoids the earlier attempt's fault, where every failed read was cached and
  every conditional rule granted nothing.

- A scoped token's ceiling (`TokenCeiling`) reads the rule through the same
  check, so a token whose grant narrows by a column the table lacks reaches no
  row of that table (`1 = 0`) instead of failing the query (story
  openregister#17445, found while building this).

## Out of scope

- The backport to `stable2.1` asked for in #11364 is release work.
