## ADDED Requirements

### Requirement: A calculated metric sums a field over the rows that meet a condition

A `metric` section's expression MUST accept `SUM`, `AVG`, `MIN` and `MAX` with a field and a condition (`field='value'` or `field!='value'`), so `SUM(amount, side='credit') - SUM(amount, side='debit')` is one metric. No part of an expression is evaluated as code.

#### Scenario: Conditional sum
- **GIVEN** rows with `amount` and `side` (`debit` or `credit`)
- **WHEN** a metric section has the expression `SUM(amount, side='credit') - SUM(amount, side='debit')`
- **THEN** its value is the credit amounts minus the debit amounts, to the configured decimals

#### Scenario: Per group
- **GIVEN** the same metric with `groupBy`, a plain field or a relation path
- **WHEN** it renders
- **THEN** every group has its own signed value, and a side without rows adds 0

#### Scenario: Unconditional SUM is unchanged
- **GIVEN** an expression `SUM(amount)`
- **WHEN** it renders
- **THEN** it sums every row
