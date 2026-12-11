# Example-set dates anchored to a quarter

## Why

`{{date:n}}` counts days from the install day, so a set cannot say "in the last full quarter": whether day -60 falls in that quarter or the one before depends on the day the set is installed. Boards that report per quarter cannot be seeded reliably. Dossiq's process analysis page compares the last full quarter with the one before (board DqProcessAnalysis, "Derde kwartaal 2026, 15 klachten"), and the Zuiddrecht set has to seed about 15 complaint cases in the one and 8 in the other (dossiq change `complaint-patterns-read-complaint-cases` task 2.2).

## What changes

- `{{date:q<±n><±d>}}` and `{{datetime:q<±n><±d> HH:MM}}`: the day `d` days after the first day of the quarter `n` quarters from the install day's own quarter. `q-1+0` is the first day of the last full quarter, `q-2+45` a day in the middle of the quarter before it, `q+0+3` the fourth day of the current quarter. A weekday pin (`@mon`, REQ-EXS-019) applies after the quarter day, as it does after a day offset.
- Both signs are required, so `q-114` is refused as malformed rather than read one way or the other.
- Nothing else changes: every existing placeholder resolves exactly as before.

## Impact

- `lib/Service/ExampleSet/ExampleSetMoment.php`; `tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php`.
- Spec `example-sets`: ADDED REQ-EXS-026.
