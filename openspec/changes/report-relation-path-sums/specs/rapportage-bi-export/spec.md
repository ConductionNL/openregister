# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
A grouped section whose `groupBy` is a relation path MUST support the metrics `count`, `sum`, `avg`, `min` and `max`. For any metric but `count` the section MUST name a `field` of its own source objects; values of that field that are not a number MUST be left out. A section grouped by a relation path with another metric, without a `field`, or with a `field` that is itself a relation path MUST be refused before any object is read. The related objects MUST still be read in batches per relation with the reading user's rights, and an object whose related value is empty, missing or unreadable MUST be counted under the group `unknown`. A grouped section with a relation path and `columnBy` MUST give one value per group and column value.

#### Scenario: Sum per related value
- **GIVEN** ledger lines whose `accountRef` points to accounts that carry a `taskField`
- **AND** a grouped section with `groupBy: "accountRef.taskField"`, `metric: "sum"` and `field: "amount"`
- **WHEN** the template renders
- **THEN** every group MUST hold the sum of `amount` over the lines whose related account carries that task field
- **AND** lines with an empty, missing or unreadable relation MUST be summed under `unknown`

#### Scenario: Split by a column
- **GIVEN** the same section with `columnBy: "side"`
- **WHEN** the template renders
- **THEN** every group MUST have one sum per side, as a grouped section on a plain field does

#### Scenario: Rights
- **GIVEN** a reader who may read the lines but not some accounts
- **WHEN** the template renders
- **THEN** the lines of those accounts MUST count under `unknown`
- **AND** nothing of the hidden accounts MAY reach the output

#### Scenario: Still refused
- **GIVEN** a relation-path section with a metric other than count, sum, avg, min or max, without a `field`, or with a `field` that is itself a relation path
- **WHEN** the template is validated
- **THEN** it MUST be refused before anything is read, with a message naming the relation path
