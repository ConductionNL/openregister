---
status: done
---

# Orphan Auth Remediation

## Purpose

Hydra gate 6 (`orphan-auth`) flags public authorization/validation methods
(`is*/requires?*/validate*/authorize*/check*/ensure*/verify*/assert*`) that are
DEFINED but have zero callers on any live path. A defined-but-uncalled auth
method is identical to having no check at all (OWASP A01:2021) OR is dead code
that falsely signals a second guard. This capability records how OpenRegister
resolves such findings: a duplicate of a proven live check is removed; a
non-authorization value-object predicate or a deliberately-deferred opt-in
validator is left in place and documented — never force-wired or force-deleted.

**Standards**: OWASP A01:2021 (Broken Access Control), CWE-863 (Incorrect
Authorization).

**OpenSpec changes**: [orphan-auth-remediation](../../changes/archive/2026-07-16-orphan-auth-remediation/) _(archived 2026-07-16)_

## Requirements

### Requirement: A dead validation method that duplicates a live enforcement point MUST be removed, and the live enforcement point MUST remain

An authorization or validation method that is DEFINED but has zero callers on
any live path is, at best, dead code and, at worst, a false signal that a guard
runs when it does not (OWASP A01:2021). When a newer or central mechanism
already enforces the same rule on the live call path, the orphan MUST be removed
together with any test that exclusively exercises it, and the superseding live
enforcement point MUST be preserved and stay covered. A method MUST NOT be
removed on the assumption of supersession — the superseding live path MUST be
identified (route/job + the executing check) before deletion.

- The audit-log read path MUST validate that the requested object belongs to the
  requested register/schema before returning per-object audit trails, and MUST be
  admin-gated. This enforcement lives in `LogService::getLogs()` (inline
  register/schema comparison) behind `AuditTrailController::objects` /
  `requireAdmin()`; the duplicate `AuditHandler::validateObjectOwnership()` MUST NOT
  exist as a second, uncalled copy.
- Destruction of an object under an active legal hold MUST be prevented
  fail-closed at execution time. This enforcement lives in
  `DestructionExecutionJob` (re-check `hasActiveLegalHold` → skip + notify) and in
  `DestructionService::findEligibleObjects()`; a separate uncalled pre-flight
  `validateDestructionList()` MUST NOT stand in as a phantom guard.
- The search-trail recording gate MUST be resolved through
  `SearchQueryHandler::getEffectiveRecordingMode()`; the duplicate
  `isSearchTrailsEnabled()` reader MUST NOT exist uncalled.
- Bulk schema-object validation exposed at `/api/objects/validate` MUST run
  through `ObjectService::validateAndSaveObjectsBySchema()`; the uncalled
  `ValidationHandler::validateSchemaObjects()` duplicate MUST NOT exist.

#### Scenario: Audit-log ownership is enforced on the live path after the duplicate is removed
- **WHEN** a non-matching register/schema is supplied for an object id to the audit-trail endpoint
- **THEN** `LogService::getLogs()` MUST refuse the object as not found (`DoesNotExistException`, because it looks the object up within the supplied register and schema through `findInRegisterSchemaTable()`) and MUST read no audit rows; the answer MUST NOT reveal that the object exists in another register or schema
- **AND** the endpoint MUST remain `requireAdmin()`-gated — independently of any `AuditHandler` method
- @e2e exclude {the refusal is a service-level lookup; its proof is `LogServiceTest::testGetLogsRefusesAnObjectOfAnotherSchemaAsNotFound`}

#### Scenario: Legal-hold destruction guard survives removal of the pre-flight duplicate
- **WHEN** an object acquires an active legal hold after being placed on an approved destruction list
- **THEN** `DestructionExecutionJob` MUST re-check the hold at execution time and skip the object (fail-closed), with no dependency on `validateDestructionList()`
- @e2e exclude a code-structure and background-job guarantee with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DestructionListRunBehaviourTest::testHeldObjectIsNeitherAuditedNorDeletedAndArchivistsAreNotified

#### Scenario: Removing a superseded orphan does not change runtime behaviour
- **WHEN** a validation method with zero `lib/`+`src/` callers and a proven superseding live check is deleted
- **THEN** the unit test suite result MUST be unchanged (same pass/err/fail counts), because no live path referenced the deleted method
- @e2e exclude a code-structure and background-job guarantee with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Architecture\OrphanAuthDuplicatesRemovedTest::testDuplicateIsGoneAndItsLiveCheckRemains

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
- @e2e exclude a code-wide property of two unwired validators, no screen of its own; asserted by phpunit:Service\Integration\IntegrationWiringTest::testTheRegistryRouterValidatorsLeavesControllersAndProvidersAreRegistered, phpunit:Service\Integration\PropertySemanticReferenceValidatorTest::testValidateAllNamesStringKeyedPropertiesAndSkipsNonArrays, phpunit:Service\Integration\PropertyReferenceTypeValidatorTest::testValidateAllStopsAtFirstInvalidProperty and phpunit:OCA\OpenRegister\Tests\Unit\Architecture\OrphanAuthDeferredValidatorsLeftInPlaceTest::testDeferredValidatorIsLeftInPlaceAndDocumented (both property-reference validators keep a public validateAll(), stay DI-registered, are named by no other lib class, and keep their recorded UNSURE verdict)
