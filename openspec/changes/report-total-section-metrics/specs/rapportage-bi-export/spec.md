## ADDED Requirements

### Requirement: A total section with a metric list renders it, and an unreadable metric is refused when the template is validated, before anything is read

A `total` report section that lists `metrics` SHALL render one table row with one cell per metric, and a
metric list with an expression the expression language cannot read SHALL be refused when the template is validated.

#### Scenario: A total section renders its metric list
- **GIVEN** a template with a section `{"type": "total", "metrics": [{"expression": "SUM(value)", "as": "v"}, ...]}`
- **WHEN** it renders as json
- **THEN** the section has one table row with one cell per metric, and its csv, xlsx, ods, html and pdf outputs carry the same figures

#### Scenario: A condition the expression language cannot read is refused when the template is validated, before anything is read
- **GIVEN** a metric `SUM(currentBalance, currentBalance>0)`
- **WHEN** the template is validated, before anything is read
- **THEN** it is refused with a message naming the expression, instead of failing only at render time
