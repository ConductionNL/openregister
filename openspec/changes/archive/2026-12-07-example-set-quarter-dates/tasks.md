# Tasks: example-set-quarter-dates

## 1. Quarter-anchored dates

- [x] 1.1 `ExampleSetMoment` reads `q<±n><±d>` (optionally `@weekday`) for `date:` and `datetime:` placeholders: the first day of the quarter `n` quarters from the install day's, moved `d` days; a quarter without a signed day is malformed (`tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php`: last full quarter, the one before, the current one, across a year end, with a weekday and a time, install on the first and the last day of a year).
