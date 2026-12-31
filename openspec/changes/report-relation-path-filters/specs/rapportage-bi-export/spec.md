# Delta: rapportage-bi-export

## ADDED Requirements

### Requirement: A section filters and dates its rows through a relation path
A filter key of a template's data source or of a section, and a template's `dateField`, MAY be a relation path `<relation>.<field>`. Such a key MUST NOT be sent to the database filter. The section's rows MUST be read with the remaining filter, their relation paths filled once per relation with the reading user's rights, and a row MUST be left out when its related value does not meet the filter, when its related date falls outside the period, or when its relation is empty, points to a missing object or to one the reader may not read. A relation-path filter MUST accept a value, a list of values, or the operators `eq`, `ne`, `gt`, `gte`, `lt`, `lte` and `in`; any other operator MUST be refused, naming the path.

#### Scenario: Filter by a related field
- **GIVEN** sales lines whose `transaction` points to transactions with a `status`, and a section with `filters: {"transaction.status": "settled"}`
- **WHEN** the template renders
- **THEN** only the lines whose related transaction is settled MUST be counted or summed
- **AND** a line with an empty, missing or unreadable relation MUST be left out

#### Scenario: Date by a related field
- **GIVEN** the same lines and a template with `dateField: "transaction.settledAt"`
- **WHEN** the template renders for a period
- **THEN** a line MUST count in the period by its related transaction's date
- **AND** a line whose related object has no such date MUST be left out
- **AND** a `series` section MUST count the lines per interval of the related date, with every interval of the period present

#### Scenario: Combined with a relation-path groupBy
- **GIVEN** a grouped section with `groupBy: "person.department"`, `metric: "sum"`, `field: "amount"`, `filters: {"transaction.status": "settled"}` and `dateField: "transaction.settledAt"`
- **WHEN** the template renders
- **THEN** every group MUST hold the summed amounts of settled transactions in the period, per department, with each relation read once per section

#### Scenario: Rights and refusals
- **GIVEN** a reader who may not read some transactions, or a filter with an operator other than eq, ne, gt, gte, lt, lte or in
- **WHEN** the template renders
- **THEN** the lines of unreadable transactions MUST be left out and nothing of them MAY reach the output
- **AND** the unsupported operator MUST be refused with a message naming the path
