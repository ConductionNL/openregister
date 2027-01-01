# confidentiality-classification Specification

## Purpose

A schema-declarative confidentiality classification primitive: a per-object tier, an optional
legal-ground reference, and an optional timed release, enforced through OpenRegister's existing
row-level-security evaluation chain instead of app-hand-rolled access checks.

## Requirements

### Requirement: Schemas MUST be able to declare a confidentiality classification via `x-openregister-confidentiality`
A schema MUST be able to declare `x-openregister-confidentiality` with a non-empty ordered `tiers`
list (least to most restrictive), a `tierProperty` naming a declared schema property, and a
`clearance` map from tier to required RBAC group whose every key is in `tiers`. A tier absent from
`clearance` MUST inherit the requirement of the nearest less restrictive tier that declares one; the
least restrictive tier, when absent, requires none.

#### Scenario: Valid annotation is accepted
- **GIVEN** a schema `besluit` with property `confidentialityTier` (string) and
  `x-openregister-confidentiality: {"tiers": ["public", "confidential"], "tierProperty":
  "confidentialityTier", "clearance": {"confidential": "raadsleden"}}`
- **WHEN** the schema is saved
- **THEN** the annotation MUST be accepted with no validation error
- @e2e exclude the schema editor has no confidentiality field, the block is schema JSON saved over the API; asserted by phpunit:ConfidentialityAnnotationValidatorTest::testAValidAnnotationIsAccepted and ConfidentialitySaveCheckTest::testAValidBlockLogsNothing

#### Scenario: tierProperty must reference a declared property
- **GIVEN** a schema whose `x-openregister-confidentiality.tierProperty` names a property not
  present in the schema's `properties`
- **WHEN** the schema is saved
- **THEN** the annotation MUST be rejected with an error naming the undeclared property
- @e2e exclude the schema editor has no confidentiality field, the block is schema JSON saved over the API; asserted by phpunit:ConfidentialityAnnotationValidatorTest::testAnUndeclaredTierPropertyIsNamed; gap: the save is not refused; a faulty block is logged at error and fails closed (ConfidentialitySaveCheckTest::testAFaultyBlockIsLoggedAtErrorNamingSchemaAndFaultAndStillSaves)

#### Scenario: clearance tier must be a member of tiers
- **GIVEN** a schema whose `clearance` map contains a key not present in `tiers`
- **WHEN** the schema is saved
- **THEN** the annotation MUST be rejected with an error naming the unknown tier
- @e2e exclude the schema editor has no confidentiality field, the block is schema JSON saved over the API; asserted by phpunit:ConfidentialityAnnotationValidatorTest::testAClearanceTierOutsideTiersIsNamed; gap: the save is not refused; a faulty block is logged at error and fails closed (ConfidentialitySaveCheckTest::testAFaultyBlockIsLoggedAtErrorNamingSchemaAndFaultAndStillSaves)

#### Scenario: A tier absent from clearance inherits the next-less-restrictive requirement
- **GIVEN** `tiers: ["public", "internal", "confidential"]` and `clearance: {"confidential":
  "raadsleden"}` (no entry for `internal`)
- **WHEN** the derived rule is evaluated for an object at tier `internal`
- **THEN** the effective clearance requirement for `internal` MUST be the same as `public`'s (no
  clearance required), because `internal` has no explicit entry and inherits from the
  next-less-restrictive tier
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testATierWithoutClearanceInheritsTheLessRestrictiveRequirement

### Requirement: Schemas MUST be able to declare an optional legal-ground reference and timed release
`x-openregister-confidentiality` MAY declare `groundProperty` and `releaseAtProperty`, each naming a
declared schema property. `groundProperty`'s value MUST NOT be interpreted or validated by
OpenRegister beyond existence of the property — its content (free text, enum, or `$ref`) is the
declaring schema's concern. `releaseAtProperty`, when declared, MUST name a property of `format:
date-time`.

#### Scenario: groundProperty content is opaque to OpenRegister
- **GIVEN** schema `besluit` declares `groundProperty: "confidentialityGround"` and an object has
  `confidentialityGround: "Gemeentewet art. 25"`
- **WHEN** the object is validated and saved
- **THEN** OpenRegister MUST accept the value without interpreting or constraining its content

#### Scenario: releaseAtProperty must be a date-time property
- **GIVEN** a schema declares `releaseAtProperty: "confidentialityReleaseAt"` naming a property of
  type `string` with no `date-time` format
- **WHEN** the schema is saved
- **THEN** the annotation MUST be rejected with an error naming the property and the required format
- @e2e exclude the schema editor has no confidentiality field, the block is schema JSON saved over the API; asserted by phpunit:ConfidentialityAnnotationValidatorTest::testAReleasePropertyMustBeADateTime; gap: the save is not refused; a faulty block is logged at error and fails closed (ConfidentialitySaveCheckTest::testAFaultyBlockIsLoggedAtErrorNamingSchemaAndFaultAndStillSaves)

### Requirement: Read access to a classified object MUST require tier clearance or a met release condition
For a schema declaring `x-openregister-confidentiality`, a read of an object MUST be denied unless
(a) the caller's group meets the effective clearance for the object's tier, (b) a declared
`releaseAtProperty` holds a value at or before now, or (c) the caller is the owner or an admin
(unchanged bypass). Lists and searches MUST evaluate this in the SQL query, and it MUST be ANDed with
the schema's authored `authorization.read` rules, so it only narrows what they admit.

#### Scenario: An unset or unknown tier reads as the least restrictive tier
- **GIVEN** a `besluit` object whose `tierProperty` value is unset, or is not one of `tiers`
- **WHEN** a caller reads it
- **THEN** its tier MUST be the least restrictive tier in `tiers`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testTheLeastRestrictiveTierAnUnsetTierAndAnUnknownTierAreOpen

#### Scenario: Read denied below clearance and before release
- **GIVEN** schema `besluit` as in the valid-annotation scenario, and object `besluit-1` with
  `confidentialityTier: "confidential"` and no `confidentialityReleaseUntil` set
- **AND** user `pieter` is NOT in group `raadsleden`
- **WHEN** `pieter` reads or lists `besluit-1`
- **THEN** `besluit-1` MUST NOT be visible to `pieter`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testReadIsRefusedBelowClearanceAndBeforeRelease

#### Scenario: Read allowed with sufficient clearance
- **GIVEN** the same object as above
- **AND** user `jan` IS in group `raadsleden`
- **WHEN** `jan` reads or lists `besluit-1`
- **THEN** `besluit-1` MUST be visible to `jan`
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testReadIsAdmittedWithClearance

#### Scenario: Read allowed once the release condition is met, regardless of clearance
- **GIVEN** schema `besluit` additionally declares `releaseAtProperty: "confidentialityReleaseUntil"`
- **AND** object `besluit-2` has `confidentialityTier: "confidential"` and
  `confidentialityReleaseUntil` set to a timestamp in the past
- **AND** user `pieter` is NOT in group `raadsleden`
- **WHEN** `pieter` reads or lists `besluit-2`
- **THEN** `besluit-2` MUST be visible to `pieter` (the release condition satisfied the rule
  regardless of clearance)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testAPastReleaseAdmitsRegardlessOfClearance

#### Scenario: An unmet future release condition does not grant access
- **GIVEN** object `besluit-3` has `confidentialityTier: "confidential"` and
  `confidentialityReleaseUntil` set to a timestamp in the future
- **AND** user `pieter` is NOT in group `raadsleden`
- **WHEN** `pieter` reads or lists `besluit-3`
- **THEN** `besluit-3` MUST NOT be visible to `pieter`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testAFutureReleaseDoesNotAdmit

#### Scenario: Owner and admin bypass apply unchanged
- **GIVEN** object `besluit-1` (tier `confidential`, no release set)
- **WHEN** the object's owner, or a Nextcloud admin-group user, reads `besluit-1`
- **THEN** `besluit-1` MUST be visible regardless of the caller's group clearance
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Confidentiality\ConfidentialityReadGateTest::testTheOwnerAndAnAdministratorPass

#### Scenario: List/search pagination reflects only classification-accessible objects
- **GIVEN** 10 `besluit` objects at tier `confidential`, of which 3 have a past `releaseAtProperty`
  value and 7 do not
- **AND** user `pieter` is NOT in group `raadsleden`
- **WHEN** `pieter` lists `besluit` objects
- **THEN** exactly the 3 released objects MUST appear
- **AND** the pagination `total` MUST reflect 3, not 10, and no post-fetch PHP filtering MUST be
  used to reach that count
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Db\MagicMapper\MagicRbacConfidentialityTest::testBelowClearanceOnlyReleasedRowsOfTheTierAreListedAndCounted and ::testTheQueryBuilderPathAndsTheTerm (the term is in the query, so no PHP post-filter)

#### Scenario: The query-level rule narrows the authored read rules
- **GIVEN** the `besluit` schema declares an authored `authorization.read` rule and an `x-openregister-confidentiality` block
- **WHEN** a caller lists `besluit` objects
- **THEN** the classification rule MUST be applied through the same query-level mechanism `row-field-level-security`'s conditional rules use
- **AND** an object MUST be listed only when the authored read rule admits it and the classification rule admits it, both applied in the query
- **AND** the confidentiality block MUST never widen what the authored read rules admit
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Db\MagicMapper\MagicRbacConfidentialityTest::testTheBlockNeverWidensTheSchemasAuthorization

### Requirement: A malformed confidentiality annotation MUST fail closed, not silently permit access
Unlike the other advisory `x-openregister-*` annotations, a schema whose
`x-openregister-confidentiality` fails validation MUST NOT be read as having no rule. Every object
with a non-empty `tierProperty` value MUST be read-denied until the annotation is corrected, and the
failure MUST be logged at `error` level, not `warning`, naming the schema and the defect.

#### Scenario: An invalid annotation denies read rather than granting it
- **GIVEN** a schema declares `x-openregister-confidentiality` with a `clearance` key not present in
  `tiers` (an invalid annotation)
- **WHEN** an object on that schema with a non-empty `tierProperty` value is read by a caller who is
  neither the owner nor an admin
- **THEN** the read MUST be denied
- **AND** an `error`-level log entry MUST record the schema slug and the specific validation defect
- @e2e exclude a read decision with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Confidentiality\ConfidentialityReadGateTest::testAnInvalidBlockFailsClosedAndLogsAnError

#### Scenario: A schema with no confidentiality annotation is unaffected
- **GIVEN** a schema that does not declare `x-openregister-confidentiality`
- **WHEN** any object on that schema is read
- **THEN** this capability MUST NOT alter the read outcome in any way
- @e2e exclude a read decision with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Confidentiality\ConfidentialityReadGateTest::testASchemaWithoutTheBlockIsUnaffected

### Requirement: The resolved classification MUST be exposed on render as `@self.confidentiality`
When a schema declares `x-openregister-confidentiality`, a rendered object MUST include
`@self.confidentiality` with the resolved `tier`, the raw `ground` and `releaseAt` values of the
declared properties, and a `released` boolean (true when a declared release condition is met). The
mirror MUST be present for every caller who can see the object, with no restriction beyond the
object-level read gate.

#### Scenario: Render mirror reflects an unreleased classified object
- **GIVEN** object `besluit-1` (tier `confidential`, ground `"Gemeentewet art. 25"`, no release set)
- **WHEN** user `jan` (group `raadsleden`) reads `besluit-1`
- **THEN** the rendered response MUST include `@self.confidentiality: {"tier": "confidential",
  "ground": "Gemeentewet art. 25", "releaseAt": null, "released": false}`
- @e2e exclude no OpenRegister screen shows @self.confidentiality (the Metadata tab lists identity, location, ownership and lifecycle only); asserted by phpunit:RecordAnnotationsConfidentialityTest::testAnUnreleasedObjectMirrorsItsTierAndGround

#### Scenario: Render mirror reflects a released object
- **GIVEN** object `besluit-2` (tier `confidential`, `releaseAtProperty` in the past)
- **WHEN** any caller with read access renders `besluit-2`
- **THEN** `@self.confidentiality.released` MUST be `true`
- @e2e exclude no OpenRegister screen shows @self.confidentiality (the Metadata tab lists identity, location, ownership and lifecycle only); asserted by phpunit:RecordAnnotationsConfidentialityTest::testTheReleaseFlagFollowsTheReleaseDate
