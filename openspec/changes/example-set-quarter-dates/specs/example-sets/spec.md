## ADDED Requirements

### Requirement: A date may be anchored to a quarter (REQ-EXS-026)

`{{date:q<±n><±d>}}` and `{{datetime:q<±n><±d> HH:MM}}` SHALL fill the day `d` days after the first day of the quarter `n` quarters from the quarter the install day falls in (`n` and `d` each carry their sign), so a set can place rows in "the last full quarter" whatever day it is installed. A weekday pin (`@<mon..sun>`, REQ-EXS-019) SHALL apply after the quarter day. A quarter without a signed day SHALL be malformed, and refused as REQ-EXS-002 refuses every placeholder that does not resolve.

#### Scenario: A row in the last full quarter
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php
- **GIVEN** an install on 2026-10-13
- **WHEN** a value is `{{date:q-1+14}}`
- **THEN** it SHALL be `2026-07-15`
