## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates

A grouped section that counts MAY set `minGroupSize` (a whole number of 1 or more). Every writer renders the hidden figure as given, `< N`.

#### Scenario: Small group hidden
- **GIVEN** a grouped counting section with `minGroupSize: 5` and a group of 3
- **WHEN** the template renders
- **THEN** that group's figure is `< 5` and the group is marked `suppressed`, not a number

#### Scenario: No recovery by subtraction
- **GIVEN** exactly one group below `minGroupSize` in a section
- **WHEN** it renders
- **THEN** the smallest other counted group is hidden as well, so the hidden value cannot be derived

#### Scenario: The option is refused where it cannot work
- **GIVEN** `minGroupSize` on a section that sums, on a pivot, status history, series, total or metric, beside `share`, `other` or `currentValue`, or with a value that is not a whole number of 1 or more
- **WHEN** the template runs
- **THEN** it is refused with a message naming the option

#### Scenario: Small groups are hidden after ordering
- **GIVEN** a grouped counting section with `minGroupSize` and `orderBy`
- **WHEN** it runs
- **THEN** the groups are ordered first and the small ones are hidden last, so no hidden figure is used in the ordering output
