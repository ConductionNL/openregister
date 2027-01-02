## ADDED Requirements

### Requirement: A relation-dated series sums a field per bucket and splits it by a column

A `series` section whose `dateField` or filter reads a relation path MUST accept `metric` (`count`, `sum`, `avg`, `min`, `max`) with a plain `field`, and `columnBy`. Every bucket of the period is present; a bucket without rows is 0 for count and sum, and empty for avg, min and max.

#### Scenario: Sum per month through a relation date
- **GIVEN** rows with an `amount`, each linked to a parent whose date dates it
- **WHEN** a series with `interval: month`, a relation-path `dateField`, `metric: sum` and `field: amount` renders over a period
- **THEN** every month holds the sum of the amounts of the rows its parent dates in that month, and a month without rows is 0

#### Scenario: Split by a column
- **GIVEN** the same section with `columnBy` and a relation-path filter
- **WHEN** it renders
- **THEN** every bucket holds one value per column value in the section's `pivot` and `table`, and a sum bucket's total equals the sum of its columns

#### Scenario: Count stays as it is
- **GIVEN** a relation-dated series without a metric and without `columnBy`
- **WHEN** it renders
- **THEN** it counts per bucket exactly as before
