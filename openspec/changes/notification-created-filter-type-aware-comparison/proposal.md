## Why

The two notification trigger paths read one clause shape but compare values
differently (#12241). A `created` rule casts both sides to text, so a missing
field reads as `''`. A `scheduled` rule compares with `===`. Ruben decided on
8 Dec 2026: take a census first, then converge on a type-aware comparison.

The census (`tests/fixtures/notifications/created-filter-census-2026-12-09.json`)
holds every `created` filter in the fleet: 20 entries in 8 apps, read from each
app's development branch on 9 Dec 2026. `CreatedFilterCensusReplayTest` replays
them:

- **Strict comparison changes five rules.** Four `notIn [""]` rules would start
  firing for every new object without the field: dossiq `caseHandoffIntake`
  (every new case) and `termResumedAfterPause`, shillinq `handoffReceived` on
  Contract and ARInvoice. filinq `signingRequested` (`equals ""`) would stop
  firing. These rules all mean "the field is empty" and rely on a missing
  field reading as `''`.
- **A type-aware comparison changes nothing.** Every filtered field is
  declared `string` or not declared at all, and every filter value is a
  string.
- **Two learniq rules never fire.** `Enrolment.selfSignedUp` and
  `signUpRequested` use the scheduled map shape (`{"source": "self",
  "lifecycle": "active"}`). The `created` matcher reads only `field`, so
  they select nothing today.

## What Changes

- One comparison for both paths, typed by the filtered property's declared
  JSON Schema type, else the filter value's own type: a `string` field reads
  a missing or null value as `''` and a scalar as its text; an
  `integer`/`number` field compares numbers; a `boolean` field compares
  booleans. On the scheduled side this changes two decidiq clauses that
  compare to `null` (they also match `""`); see tasks 2.2.
- The `created` path accepts the scheduled map shape and combinators, so the
  learniq rules fire as their authors meant. The learniq owner is told before
  that lands, because those two rules start to send.
- The `scheduled` path gets the same census replay against the type-aware
  comparison before it switches (its 171-filter census of 5 Dec 2026).

## Impact

- `lib/Notifications/Service/Notification/NotificationTriggerMatcher.php`
  (`createdFilterMatches`), `ScheduledFilterEvaluator`.
- No app has to change a rule for the `created` half. learniq gets two rules
  that start firing.
