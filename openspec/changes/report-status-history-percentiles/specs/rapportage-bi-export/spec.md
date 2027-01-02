## ADDED Requirements

### Requirement: A status history section may take the median and P90 of the time per status

A status history section MUST accept `median` and `p90` as its metric. Both read the visit durations of each group, in the section's `durationUnit`, and interpolate between the two nearest ranks as the spreadsheet PERCENTILE.INC rule does.

#### Scenario: Median per status
- GIVEN status history rows for several cases
- WHEN a grouped section asks for the `median` of the time per status
- THEN each status gets the median of its visit durations, not their average

#### Scenario: P90 per status
- GIVEN the same rows
- WHEN a section asks for `p90`
- THEN each status gets the 90th percentile of its visit durations, computed by the PERCENTILE.INC rule

#### Scenario: A status with one visit
- GIVEN a status that was reached once
- WHEN a section asks for its `median` or `p90`
- THEN the value equals that visit's duration
