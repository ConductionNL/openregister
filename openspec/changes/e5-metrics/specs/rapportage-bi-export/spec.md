# rapportage-bi-export Delta: e5-metrics

## MODIFIED Requirements

### Requirement: The system must support configurable report templates

A grouped section of a report template MAY list `metrics`. Each group is then one row with one value per metric, in the listed order. Every other part of this requirement is unchanged.

#### Scenario: Several metrics per group
- **GIVEN** a grouped section with COUNT, AVG of a duration and SUM of an amount in `metrics`
- **WHEN** it runs
- **THEN** each group is one row with one value per metric, in the order configured

#### Scenario: An unknown metric is refused
- **GIVEN** a `metrics` entry that is not count, sum, avg, min or max
- **WHEN** the template is validated
- **THEN** validation names the entry and refuses the template
