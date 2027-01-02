## ADDED Requirements

### Requirement: A status history section may score the bottleneck per status

A status history section MUST accept `bottleneck` as its metric. The score of a group is the median of its visit durations in hours times its number of visits. A grouped section that asks for it and names no `orderBy` MUST list the groups with the highest score first. Durations on a working clock are working hours.

#### Scenario: Bottleneck score per status
- GIVEN median hours and visit counts per status in a grouped status history section
- WHEN the section asks for the `bottleneck` metric
- THEN each status scores its median hours times its visits, ordered highest first

#### Scenario: On a working clock
- GIVEN a section with a working clock
- WHEN it asks for `bottleneck`
- THEN the median hours in the score are working hours
