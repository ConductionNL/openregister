## ADDED Requirements

### Requirement: A grouped report section MUST support several metrics
A grouped section MAY list several metrics (`metrics`) and MUST then answer as a table with the groups as rows and one column per metric. A section that lists a metric the engine does not know, a metric without its field, or an empty list MUST be refused before anything is read.

#### Scenario: Several metrics per group
- GIVEN a grouped section with COUNT, AVG of a duration and SUM of an amount
- WHEN it renders
- THEN each group is one row with one column per metric, in the order configured

#### Scenario: A malformed metric list
- GIVEN a grouped section that lists an unknown metric or a sum without its field
- WHEN the template is generated
- THEN it is refused before anything is read
