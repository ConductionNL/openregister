# Tasks: erasure-uses-anonymisation-profile

- [x] 1.1 Write this OpenSpec change.
- [ ] 1.2 Inject `AnonymisationService` and the profile lookup into `DataSubjectRequestService`.
- [ ] 1.3 `pseudonymise()` applies the profile to declared properties, then scrubs the rest with the marker.
- [ ] 1.4 PHPUnit test: the same property through an erasure and through `AnonymisationRun::plan()` gives the same value (`@spec` REQ-AAO-005).
- [ ] 1.5 PHPUnit test: a schema without a profile keeps `[erased]`.
- [ ] 1.6 The scenario carries its `@e2e exclude` line pointing at the PHPUnit test.
