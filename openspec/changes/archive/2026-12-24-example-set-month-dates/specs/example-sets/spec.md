## ADDED Requirements

### Requirement: A date may be anchored to a month (REQ-EXS-027)

`{{date:m<±n><±d>}}` and `{{datetime:m<±n><±d> HH:MM}}` SHALL fill the day `d` days after the first day of the month `n` months from the month the install day falls in (`n` and `d` each carry their sign). A weekday pin (`@<mon..sun>`) SHALL apply after the month day. A month without a signed day SHALL be malformed and refused as REQ-EXS-002 refuses every placeholder that does not resolve.

#### Scenario: A row in each of the last twelve months
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set with twelve rows dated `{{date:m-1+14}}` to `{{date:m-12+14}}`
- **WHEN** it is installed on 13 October 2026
- **THEN** the rows are dated 15 September 2026 back to 15 October 2025, one in each calendar month

#### Scenario: A month without a day
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set with a value `{{date:m-1}}`
- **WHEN** it is installed
- **THEN** the placeholder does not resolve and the set is refused

### Requirement: A placeholder may name a month (REQ-EXS-028)

`{{month:m<±n>}}` SHALL fill the month `n` months from the install day's month as `yyyy-mm`. A reference of another shape SHALL not resolve.

#### Scenario: The period of last month's invoice
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set whose invoice has `periodId` `{{month:m-1}}`
- **WHEN** it is installed on 13 October 2026
- **THEN** the invoice's `periodId` is `2026-09`
