## 1. Census (entry criterion of #12241)

- [x] 1.1 Read every `created` `trigger.filter` in the fleet's `lib/Settings/**` from each app's development branch into `tests/fixtures/notifications/created-filter-census-2026-12-09.json`, with the declared type of each filtered field
- [x] 1.2 `CreatedFilterCensusReplayTest`: replay the census through today's matcher, a strict comparison and a type-aware comparison; name every rule whose selection changes (strict: 5, type-aware: 0) and the map-shaped rules that select nothing (learniq: 2)

## 2. Converge the comparison

- [ ] 2.1 Type-aware comparison in one place, used by `createdFilterMatches` and `ScheduledFilterEvaluator`; the property type comes from the schema the rule is declared on, else from the filter value's own JSON type
  - [x] created half: `FilterValueComparison` reads both sides of a `{field, operator, value|values}` clause as the declared type (passed by the dispatcher as `_types` from the rule's schema), else as the filter value's type; a value that cannot be read as the type is compared as text, as before. The census replay shows 0 created rules change.
  - [ ] scheduled half: `ScheduledFilterEvaluator` leaves use the same comparison (changes decidiq `behandelingApproachingUnscheduled` only, see 2.2)
- [x] 2.2 Read the scheduled filters against the type-aware comparison and name every scheduled rule whose selection changes; fix those in their own app first
  - Read 9 Dec 2026 from the same 19 development heads as the created census: 103 scheduled rules with a filter. Only clauses with `equals`/`notEquals`/`in`/`notIn` (or a bare scalar or list) can change.
  - A field the schema does not declare takes its type from the filter value. With that rule the four `true` clauses on undeclared fields (integriq `job-overdue` `isEnabled`, shillinq `onOverdue` `isOverdue`, `onProfileEndingSoon` `isEndingSoon`, `filingDeadlineApproaching` `deadlineApproaching`) select exactly what `===` selects today.
  - Changes: decidiq `behandelingApproachingUnscheduled` (`agendaItem equals null`) would also match an object whose field holds `""`, because a string field reads null, missing and `""` as one empty value. (decidiq `implementationSilent` has the same clause but does not parse at all, see 2.3.) The rule means "not set yet", so this is the intended reading; decidiq is told before 2.1 lands.
  - Found: larpinq `event-reminder` declares `{"field": "startDate"}` in the map shape, which reads as a field called `field` equal to `startDate`, so the rule never selects an event. NOTE to the larpinq owner.
- [x] 2.3 The `created` path parses the scheduled map shape and `all`/`any` through `ScheduledFilterParser`; tell the learniq owner first that `selfSignedUp` and `signUpRequested` start to fire
  - A `created` filter without a `field` key goes to `ScheduledFilterEvaluator` (fails closed when it does not parse); the clause shape keeps its text comparison until 2.1. `NotificationTriggerMatcherCreatedMapShapeTest`. learniq told in COORDINATOR-QUEUE (9 Dec 2026).
  - Found while testing: inside `all`/`any` the parser takes only `{field, operator, value}` clauses. decidiq `implementationSilent` (scheduled) nests map entries in `any`/`all`, so it does not parse and has never fired. NOTE to the decidiq owner.
- [x] 2.4 Unit tests per type (string missing/null/'' , integer vs numeric text, boolean vs '1'/'true'): `NotificationTriggerMatcherTypeAwareTest` (15 cases)
