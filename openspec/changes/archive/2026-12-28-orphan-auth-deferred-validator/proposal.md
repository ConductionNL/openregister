# The deferred-validator scenario of orphan-auth-remediation names its validators

## Why

The scenario "A deferred opt-in marker validator is left in place, documented"
described its subject only in general terms, so nothing linked it to code or a
test and it stayed uncovered. The story that found this (#18749) assumed
`PropertyReferenceTypeValidator` and `PropertySemanticReferenceValidator` had
lost `validateAll()`. They have not: it moved into
`PropertyReferenceValidationTrait`, which both use. Both are still registered in
DI and still not called from the schema-save path, so the scenario still holds.

## What changes

- The scenario names the two validators, the trait and the wiring class, and
  says what must stay true: both registered, `validateAll()` still refusing an
  invalid property by name.
- It links the tests that pin that: `IntegrationWiringTest` for the
  registration, and the `validateAll()` tests of both validators.

No code changes.

## Refs

- Story: ConductionNL/openregister#18749
