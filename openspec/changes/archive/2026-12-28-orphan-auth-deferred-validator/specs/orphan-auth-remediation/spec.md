## MODIFIED Requirements

### Requirement: A non-authorization value-object predicate flagged by orphan-auth MUST NOT be force-wired or force-deleted

The orphan-auth verb regex (`is*/validate*/…`) also matches value-object and
format predicates and deliberately-deferred opt-in validators that are not
access controls. Such a finding MUST be triaged as a documented seam/unsure and
LEFT in place: it MUST NOT be deleted merely to satisfy the gate (that removes
tested public API), and it MUST NOT be wired into a mutating path unless a real,
currently-unprotected action requires it (that is speculative feature work with
regression risk). The verdict and reasoning MUST be recorded with `file:line`
evidence.

#### Scenario: A deferred opt-in marker validator is left in place, documented
- **GIVEN** `PropertyReferenceTypeValidator` and `PropertySemanticReferenceValidator` in `lib/Service/Integration/`, both registered in DI by `IntegrationServiceWiring` and neither called from the schema-save path, whose docblocks defer wiring them into schema create and update
- **WHEN** orphan-auth flags their `validate()` or `validateAll()` (the latter shared through `PropertyReferenceValidationTrait`)
- **THEN** the methods MUST be left in place with a recorded UNSURE/deferred verdict and a follow-up note, NOT force-wired or force-deleted
- **AND** both validators MUST stay registered and `validateAll()` MUST keep refusing an invalid property by name, so wiring them later needs no new code
- @e2e exclude a code-wide property of two unwired validators, no screen of its own; asserted by phpunit:Service\Integration\IntegrationWiringTest::testTheRegistryRouterValidatorsLeavesControllersAndProvidersAreRegistered, phpunit:Service\Integration\PropertySemanticReferenceValidatorTest::testValidateAllNamesStringKeyedPropertiesAndSkipsNonArrays and phpunit:Service\Integration\PropertyReferenceTypeValidatorTest::testValidateAllStopsAtFirstInvalidProperty
