## ADDED Requirements

### Requirement: A boolean filter counts what the list endpoint counts

An aggregation filter on a property the schema types as `boolean` SHALL read
the values `true`, `false`, `1` and `0` (as the query string carries them) as
booleans, on the native path and on the PHP path alike, so that a figure equals
the `total` the list endpoint answers for the same filter. On MySQL and SQLite
a boolean SHALL bind as `1`/`0`; on Postgres as `true`/`false`. Values of other
properties, other text and the null checks SHALL be left as they came.

#### Scenario: A stat tile filtered on a boolean shows the list's count

- **GIVEN** a schema with a boolean property `isFinalStatus` and 12 objects with `isFinalStatus` false assigned to the user
- **WHEN** a client asks `GET /api/objects/aggregations/{register}/{schema}/value?metric=count&filter[assignee]=admin&filter[isFinalStatus]=false`
- **THEN** the value is 12
- **AND** `GET /api/objects/{register}/{schema}?assignee=admin&isFinalStatus=false` answers a total of 12

#### Scenario: true does not match the false rows on MySQL

- **GIVEN** a MySQL install where 4 of 19 objects have `isFinalStatus` true
- **WHEN** a client asks the count with `filter[isFinalStatus]=true`
- **THEN** the value is 4

### Requirement: An ungrouped figure runs as SQL on every supported database

An ungrouped figure (one `value`, or a `values` map of several metrics) SHALL
run as one SQL statement per metric on Postgres, MySQL and SQLite, as the
grouped and time-bucket shapes do. The PHP path SHALL remain the answer for an
unknown platform and for a filter or metric the native SQL cannot express.

#### Scenario: A count on MariaDB is a COUNT statement

- **GIVEN** a MariaDB install with 4,864 objects in a schema
- **WHEN** a client asks `GET /api/objects/aggregations/{register}/{schema}/value?metric=count`
- **THEN** the answer carries `backend: mysql` and the value 4864
- **AND** no object is read into PHP to compute it
