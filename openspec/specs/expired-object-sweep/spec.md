# expired-object-sweep Specification

## Purpose

TBD - created by archiving change expired-object-sweep. Update Purpose after archive.

## Requirements

### Requirement: A schema opts in to expiry and says what it means (REQ-EXP-001)

A schema MAY declare `x-openregister.expiry` with an `action` of `delete`, `anonymise`, `archive` or `keep_indefinite`, the properties an anonymisation keeps, and optionally a property whose value overrides the action per object. OpenRegister MUST refuse a schema save with an unknown action or a kept property the schema does not have. For an opted-in schema, `@self.expires` on create or update MUST be stored as the object's expiry, and only a caller who may update the object MUST be able to set it.

#### Scenario: portaliq sets an expiry on a submission
- **WHEN** portaliq saves a completed submission with `@self.expires` 30 days ahead on the opted-in `portalIntakeSubmission` schema
- **THEN** the object's expiry holds that date
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Retention\ExpiryDeclarationTest::testAnOptedInSchemaStoresTheExpiry (the requested `@self.expires` is stored as the object's expiry on an opted-in schema, and an empty value clears it). portaliq's own submission save is portaliq's, not driven here

#### Scenario: a schema with a typo in its expiry
- **WHEN** a schema is saved with `expiry.action` `remove`
- **THEN** the save is refused naming the allowed actions
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\SchemaExpiryValidationTest::testAnUnknownActionIsRefused

### Requirement: A daily sweep deletes or anonymises expired objects (REQ-EXP-002)

OpenRegister MUST run a daily job that, for every opted-in schema, deletes or anonymises each object whose expiry has passed, according to the object's action. An anonymisation MUST empty every property outside the kept list, MUST remove the object's files and MUST clear the expiry. The job MUST skip an object under an active legal hold. Each action MUST write one audit entry, and each run MUST log per schema how many objects were deleted, anonymised, held and left for the next run.

#### Scenario: a failed submission is anonymised after 90 days
- **WHEN** the sweep runs and a failed submission with action `anonymise` expired yesterday
- **THEN** its answers are empty, its files are gone, its reference, binding, state and dates remain, and an audit entry `expiry.anonymised` is written
- @e2e exclude background job; covered by a PHPUnit DB test

#### Scenario: an unfinished draft is deleted after 30 days
- **WHEN** the sweep runs and a draft with action `delete` expired
- **THEN** the object is deleted and an audit entry `expiry.deleted` is written
- @e2e exclude background job; covered by a PHPUnit DB test

#### Scenario: an object under a legal hold is kept
- **WHEN** the sweep meets an expired object under an active legal hold
- **THEN** the object is untouched and counted as held
- @e2e exclude background job; covered by PHPUnit

#### Scenario: a schema that did not opt in
- **WHEN** the sweep runs and an object of a schema without `expiry` has a past `expires`
- **THEN** the sweep does not touch it
- @e2e exclude background job; covered by PHPUnit

### Requirement: Anonymisation takes the removed values out of the audit trail (REQ-EXP-004)

When the sweep anonymises an object, the values it empties MUST also leave the object's earlier audit entries (openregister#2743). Every property of every earlier diff of the object outside the kept list and `id` MUST be replaced by the redaction marker `[anonymised]` through the archival anonymisation primitive, one `archival.anonymise` entry MUST record the act (profile `expiry.anonymised`, actor `job:expiry-sweep`, the redacted entry ids and the chain verdict before the redaction), and the hash chain MUST be re-sealed from the first rewritten entry so `verifyChain()` stays valid. The redaction MUST run before the object is changed: when it cannot clear every removed value, nothing is rewritten, the object counts as failed and stays as it was for the next run.

#### Scenario: a name and a citizen service number leave the trail
- **GIVEN** a schema with `"expiry": {"action": "anonymise", "keep": ["reference"]}` and an object created and updated with `naam` "Jan Jansen" and `bsn` "123456782"
- **WHEN** the sweep anonymises it
- **THEN** the object keeps only `reference`, its earlier create and update entries hold `[anonymised]` where the name and number were and still name the properties, an `archival.anonymise` entry is written, and `GET /api/audit-trails/verify` reports `valid: true`
- @e2e exclude background job; covered by PHPUnit

#### Scenario: a redaction that cannot finish leaves the object alone
- **WHEN** a removed value would survive in an earlier entry under a property the redaction does not reach
- **THEN** no entry is rewritten, the object is not anonymised, the sweep counts it as failed and the next run takes it again
- @e2e exclude background job; covered by PHPUnit

### Requirement: The sweep can archive an expired object or keep it for good (REQ-EXP-005)

An expired object whose action is `archive` MUST get the archive marker with the system as archiver and a reason naming the retention sweep, MUST keep its data and files, MUST have its expiry cleared and MUST get one `expiry.archived` audit entry; from then on it refuses writes like any archived object and stays readable and listable through the archived lens. An expired object whose action is `keep_indefinite` MUST keep its data, MUST have its expiry cleared so no later run takes it, and MUST get one `expiry.kept` audit entry. An object's action field MAY say `destroy`, which MUST be read as `delete` (openregister#2743, a retention rule register's word). Each run's log line and the dry run MUST count archived and kept objects separately.

#### Scenario: a journal entry is archived after seven years
- **GIVEN** a schema with `"expiry": {"action": "archive"}` and an object whose expiry has passed
- **WHEN** the sweep runs
- **THEN** the object is archived by `system`, its data is unchanged, a write to it is refused, it no longer appears in the working list but does with `_archived=only`, and an audit entry `expiry.archived` is written
- @e2e exclude background job; covered by PHPUnit

#### Scenario: a financial statement is kept for good
- **GIVEN** an object whose action field says `keep_indefinite` and whose expiry has passed
- **WHEN** the sweep runs
- **THEN** the object's data is unchanged, its expiry is empty, an audit entry `expiry.kept` is written and the next run does not take it
- @e2e exclude background job; covered by PHPUnit

#### Scenario: a rule register says destroy
- **WHEN** an expired object's action field says `destroy`
- **THEN** the sweep deletes it as for `delete`
- @e2e exclude background job; covered by PHPUnit

### Requirement: An administrator can see what the next sweep would do (REQ-EXP-003)

OpenRegister MUST offer a dry run that reports, per opted-in schema, how many objects the next sweep would delete, anonymise, archive, keep and skip for a hold, without changing anything.

#### Scenario: a dry run before switching the sweep on
- **WHEN** an administrator runs `occ openregister:expiry:sweep --dry-run`
- **THEN** the counts per schema are printed and no object changes
- @e2e exclude an occ command with no screen of its own; asserted by phpunit:Command\ExpirySweepCommandTest::testADryRunWritesNothing (the command exits 0, prints the per-schema counts and "Dry run: nothing was changed.", and the store never deletes, anonymises or audits)
