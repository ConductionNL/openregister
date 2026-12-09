## 1. Census (entry criterion of #12241)

- [x] 1.1 Read every `created` `trigger.filter` in the fleet's `lib/Settings/**` from each app's development branch into `tests/fixtures/notifications/created-filter-census-2026-12-09.json`, with the declared type of each filtered field
- [x] 1.2 `CreatedFilterCensusReplayTest`: replay the census through today's matcher, a strict comparison and a type-aware comparison; name every rule whose selection changes (strict: 5, type-aware: 0) and the map-shaped rules that select nothing (learniq: 2)

## 2. Converge the comparison

- [ ] 2.1 Type-aware comparison in one place, used by `createdFilterMatches` and `ScheduledFilterEvaluator`; the property type comes from the schema the rule is declared on
- [ ] 2.2 Replay the scheduled census (`scheduled-filter-census-2026-12-05.json`) against the type-aware comparison and name every scheduled rule whose selection changes; fix those in their own app first
- [x] 2.3 The `created` path parses the scheduled map shape and `all`/`any` through `ScheduledFilterParser`; tell the learniq owner first that `selfSignedUp` and `signUpRequested` start to fire
  - A `created` filter without a `field` key goes to `ScheduledFilterEvaluator` (fails closed when it does not parse); the clause shape keeps its text comparison until 2.1. `NotificationTriggerMatcherCreatedMapShapeTest`. learniq told in COORDINATOR-QUEUE (9 Dec 2026).
  - Found while testing: inside `all`/`any` the parser takes only `{field, operator, value}` clauses. decidiq `implementationSilent` (scheduled) nests map entries in `any`/`all`, so it does not parse and has never fired. NOTE to the decidiq owner.
- [ ] 2.4 Unit tests per type (string missing/null/'' , integer vs numeric text, boolean vs '1'/'true')
