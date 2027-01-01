## MODIFIED Requirements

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
