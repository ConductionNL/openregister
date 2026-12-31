# form-and-journey-registry Specification

## Purpose

TBD - created by archiving change capability-rows-verified-a. Update Purpose after archive.

## Requirements

### Requirement: An outsider fills in a published form and a record is created

A form whose journey declares `access: anonymous` SHALL be reachable on a public address that
needs no account. A visitor who fills it in and submits it SHALL create a record in the schema
the journey writes to. The visitor SHALL see a confirmation, and SHALL NOT see other records.

#### Scenario: A resident reports a broken lamp post
- **GIVEN** a form `melding-openbare-ruimte` whose journey declares `access: anonymous` and writes to schema `melding`
- **WHEN** a visitor without an account opens the form's public address, fills it in and submits it
- **THEN** a `melding` record holds the submitted answers
- **AND** the visitor sees a confirmation and no other record

#### Scenario: A form that needs an account stays closed
- **GIVEN** a form whose journey declares an access other than `anonymous`
- **WHEN** a visitor without an account opens its public address
- **THEN** the form is not shown and nothing is written

### Requirement: A form body MUST validate through the canonical manifest validator

A `form` object's `config` SHALL be validated on write by the same
`validateManifestV2()` path an app manifest is validated by. A separate or
subset schema for form bodies MUST NOT exist.

#### Scenario: The validator rejects what it rejects in a manifest

- **GIVEN** a form config whose field declares `validation: { minLength: 2 }`
- **WHEN** the object is written
- **THEN** the write is rejected with the same error the manifest validator
  emits for that input
- @e2e exclude {no screen: a form body is judged on write by FormBodyValidator through FormBodyValidationListener, openregister has no form editor page in src/; asserted by FormBodyValidationListenerTest::testTheValidatorRejectsWhatItRejectsInAManifest}

#### Scenario: A valid manifest form page is a valid form body

- **GIVEN** a `type: "form"` page config taken from a shipping app manifest
- **WHEN** it is written as a form body
- **THEN** the write succeeds
- @e2e exclude {no screen: a form body is judged on write by FormBodyValidator through FormBodyValidationListener, openregister has no form editor page in src/; asserted by FormBodyValidationListenerTest::testAValidManifestFormPageIsAValidFormBody}

### Requirement: A journey MUST declare steps, branching, writes and access

A `journey` SHALL declare an ordered `steps[]` of `form` | `review` |
`confirmation` | `payment`; optional per-step `next` rules whose conditions
`$ref` the canonical `$defs.visibleWhen`; optional per-step `writes[]` of
`{ register, schema, mapping }`; and a required `access` of `anonymous` |
`authenticated` | `minTrust`. A `payment` step (ADR-085 Decision 8) SHALL
name the app that owns the money in `provider` and, in `subject`, the name
(`as`, else `write<index>`) of a write a step before it makes; it MAY declare
a `gate` of `required` (the default) or `optional`; it SHALL NOT carry an
`amount`, `currency`, `fee` or `price`, because the amount is the provider's
published fee schedule.

#### Scenario: A branching rule using an unknown operator is rejected on write

- **GIVEN** a `next` rule declaring `op: "contains"`
- **WHEN** the journey is written
- **THEN** the write is rejected naming the accepted operators
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAnUnknownNextOperatorIsRefusedNamingTheAcceptedOnes}

#### Scenario: A write mapping is validated against the target schema

- **GIVEN** a `writes[]` entry whose mapping names a property absent from the
  target schema
- **WHEN** the journey is written
- **THEN** the write is rejected naming the property and the target schema
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAnUnknownWritePropertyIsRefusedNamingPropertyAndSchema and FormBodyValidatorTest::testAnUnknownWritesPropertyIsRefused}

#### Scenario: A journey with no declared access is rejected

- **GIVEN** a journey object with no `access`
- **WHEN** it is written
- **THEN** the write is rejected — access is never inferred
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAJourneyWithoutAccessIsRefused and JourneyValidationListenerTest::testAJourneyWithoutAccessIsRefusedOnUpdate}

#### Scenario: A payment step after the write of its subject is accepted

- **GIVEN** a step writing `{ ..., as: "aanvraag" }` and a later step
  `{ type: "payment", provider: "shillinq", subject: "aanvraag", gate: "required" }`
- **WHEN** the journey is written
- **THEN** it is saved
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAPaymentStepAfterItsSubjectsWriteIsAccepted}

#### Scenario: A payment step without an earlier-written subject is rejected

- **GIVEN** a `payment` step whose `subject` no step before it writes
- **WHEN** the journey is written
- **THEN** the write is rejected naming the step, the subject and the writes
  made before it — nothing is charged before there is something to charge for
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAPaymentStepNeedsASubjectAnEarlierStepWrites}

#### Scenario: A payment step with an amount of its own is rejected

- **GIVEN** a `payment` step declaring `amount: 125`
- **WHEN** the journey is written
- **THEN** the write is rejected — the amount is the provider's fee schedule
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAPaymentStepCarriesNoAmount}

#### Scenario: A payment step with an unknown gate is rejected

- **GIVEN** a `payment` step declaring `gate: "always"`
- **WHEN** the journey is written
- **THEN** the write is rejected naming `required, optional`
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyAuthoringValidatorTest::testAPaymentStepGateIsRequiredOrOptional}

### Requirement: A saved journey MUST be its draft objects and MUST commit a step all or none

Amended by `form-destination-validator` (decision 179, ADR-117; decision 180).
There SHALL be no `journeyRun` object holding answers. A saved journey SHALL be
its `writes[]` destination objects in lifecycle status `draft`, owned by the
filer. Objects SHALL leave `draft`, or be created, only when a step declaring
`writes[]` is submitted, through `FormSubmitService`, all or none, in declared
order, with a later entry able to reference an earlier entry's id. Where this
change still names `journeyRun` (declaration, resume, retention), that text is
superseded by decision 180 and is rewritten when this change is built.

#### Scenario: Advancing without a writes step activates nothing

- **GIVEN** a journey advanced past two steps and saved, neither step declaring
  `writes[]` as submitted
- **WHEN** the target registers are queried
- **THEN** any object for this journey is in status `draft`, and no
  `journeyRun` object exists
- @e2e exclude {no screen: a step's writes are committed server-side by JourneyRunService and FormSubmitService behind the public journey run API, no page in src/ drives a journey run; asserted by JourneyRunServiceTest::testAStepWithoutWritesWritesNothing and JourneyRunServiceTest::testSavingPartWaySavesADraftOfTheFirstDestination}

#### Scenario: A dependent write receives the preceding write's id

- **GIVEN** a step declaring an organisation write followed by a contact write
  whose mapping references the organisation's id
- **WHEN** the step commits
- **THEN** the contact carries the organisation's id
- @e2e exclude {no screen: a step's writes are committed server-side by JourneyRunService and FormSubmitService behind the public journey run API, no page in src/ drives a journey run; asserted by FormSubmitServiceTest::testALaterWriteReferencesAnEarlierWritesId and FormWriteReferencesTest::testAReferenceToAnEarlierWriteBecomesItsId}

#### Scenario: A partial failure leaves nothing behind

- **GIVEN** a step whose second write is refused after the first succeeded
- **WHEN** the step is submitted
- **THEN** the first object is deleted before the response, and the filer sees
  the second write's findings

#### Scenario: An answer for a field the current step does not declare is refused

- **GIVEN** a run at step one
- **WHEN** an answer is submitted for a field belonging to step three
- **THEN** it is refused — the client does not choose which fields are in scope
- @e2e exclude {no screen: journey runs are driven only through the public /api/journeys/{journeyId}/runs endpoints that a leaf app's portal renders, no page in src/ calls them; asserted by JourneyRunServiceTest::testAnAnswerForALaterStepsFieldIsRefused and JourneyRunControllerTest::testAnOutOfStepAnswerIsRefused}

### Requirement: A run MUST be resumable without becoming an oracle

A run SHALL be resumable by account for an authenticated filer and by an
unguessable single-purpose token for an anonymous one. A token presented
against a run it does not belong to, and a token for a run that does not exist,
SHALL produce indistinguishable responses.

#### Scenario: An anonymous filer resumes on a new device

- **GIVEN** an anonymous run two steps in, and its resume token
- **WHEN** the token is presented from a session-less client
- **THEN** the run resumes at the recorded step with the recorded answers
- @e2e exclude {no screen: journey runs are driven only through the public /api/journeys/{journeyId}/runs endpoints that a leaf app's portal renders, no page in src/ calls them; asserted by JourneyRunControllerTest::testAnAnonymousFilerResumesWithTheToken}

#### Scenario: A mismatched token and an unknown run look identical

- **GIVEN** a valid token for run A and an identifier for run B
- **WHEN** they are presented together
- **THEN** the response is identical to the response for a wholly unknown run
- @e2e exclude {no screen: journey runs are driven only through the public /api/journeys/{journeyId}/runs endpoints that a leaf app's portal renders, no page in src/ calls them; asserted by JourneyRunControllerTest::testAMismatchedTokenAndAnUnknownRunLookIdentical}

#### Scenario: An app's own signed-in subject keeps its run without a token

- **GIVEN** an app whose subjects are not Nextcloud users (a portal resident signed in with DigiD) that asserts the run's owner in-process, as it does for a draft outside a journey
- **WHEN** it saves a run of a journey with access `authenticated`, and later resumes without a token
- **THEN** the run is that owner's, no resume token is minted, and the resume finds that owner's newest run
- **AND** the HTTP endpoint never asserts an owner, so a session-less request stays anonymous, and a `minTrust` journey still refuses the asserted owner
- @e2e exclude {no screen: the owner is asserted in-process by the leaf app calling JourneyRunService, never over HTTP, and no page in src/ drives a journey run; asserted by JourneyRunServiceTest::testAnAssertedOwnerSavesAsSignedInWithoutAToken and JourneyRunServiceTest::testAnAssertedOwnerResumesItsOwnRun and JourneyRunServiceTest::testAMinTrustJourneyStillRefusesAnAssertedOwner and FormsControllerTest::testNoControllerAssertsADraftOwner}

### Requirement: Anonymous submission MUST be throttled and MUST stamp no ownership

A journey declaring `access: anonymous` SHALL be startable and submittable with
no session. Its writes SHALL NOT stamp subject or organisation ownership. Its
endpoints SHALL be rate-limited.

#### Scenario: An anonymous write carries no owner

- **GIVEN** a completed anonymous journey
- **WHEN** the written object is inspected
- **THEN** it carries no subject or organisation ownership stamp
- @e2e exclude {no screen: journey runs are driven only through the public /api/journeys/{journeyId}/runs endpoints that a leaf app's portal renders, no page in src/ calls them; asserted by JourneyRunControllerTest::testAnAnonymousWriteCarriesNoOwner and FormSubmitServiceAccessGoldenTest::testAnAnonymousSubmitSavesUnderRbacUnowned}

#### Scenario: Excess anonymous submissions are refused

- **GIVEN** an anonymous journey
- **WHEN** submissions from one source exceed the configured rate
- **THEN** further submissions are refused
- **AND** the refusal is confirmed by two independent discriminators, because
  an absent success is not by itself evidence that throttling fired

### Requirement: Named formats MUST replace the app-local validator forks

OpenRegister SHALL provide `email`, `website` and `nl-phone` named formats
alongside the existing `bsn`, `iso8601-datetime` and `user` formats,
referenceable by name from a form field. They SHALL enforce identically whether
reached through the UI or directly through the API.

#### Scenario: The API rejects what the UI rejects

- **GIVEN** a value the client-side check rejects for `nl-phone`
- **WHEN** the same value is submitted directly to the API
- **THEN** it is rejected with the named-format error
- @e2e exclude {no screen: the WHEN bypasses every page by posting the value straight to the object API, where ValidateObject judges the named format server-side; asserted by ValidateObjectFormatRefusalTest::testTheApiRefusesWhatTheFormClientRefuses}

#### Scenario: A rejected value never reaches the target register

- **GIVEN** a `writes[]` step whose input fails a named format
- **WHEN** the step commits
- **THEN** no object is written
- @e2e exclude a journey step commits through the form submit with no screen of its own; asserted by phpunit:Service\Form\FormSubmitServiceTest::testAValueFailingANamedFormatIsNeverWritten (a value failing its property's uuid format is refused with a 422 finding on that property, and nothing is saved; JourneyRunStore::commit submits a step's writes through this service)

### Requirement: Expired runs MUST be purged, and the purge MUST report its work

A `journeyRun` SHALL carry a retention period. A background job SHALL delete
expired runs, including any staged uploads, and SHALL report the number
deleted.

#### Scenario: A purge run reports a count

- **WHEN** the retention job executes
- **THEN** it reports the number of runs deleted
- **AND** a run that deletes nothing is distinguishable from a job that never
  executed
- @e2e exclude {no screen: expired drafts and staged uploads are swept by the DraftExpiryJob and FormUploadPurgeJob background jobs, which log their counts, no page in src/ triggers or shows them; asserted by DraftExpiryJobTest::testAZeroIsLogged and FormUploadPurgeJobTest::testItRunsHourlyAndLogsBothCounts}

#### Scenario: A purge failure is not swallowed

- **GIVEN** a deletion that fails
- **WHEN** the job executes
- **THEN** the failure is surfaced, not caught and discarded
- @e2e exclude {no screen: expired drafts and staged uploads are swept by the DraftExpiryJob and FormUploadPurgeJob background jobs, which log their counts, no page in src/ triggers or shows them; asserted by DraftExpiryJobTest::testAFailingSweepSurfaces and FormUploadPurgeJobTest::testAFailingPurgeSurfaces}

#### Scenario: Staged uploads do not outlive their run

- **GIVEN** an expired run carrying an uploaded file
- **WHEN** the job executes
- **THEN** the file is deleted with the run
- @e2e exclude a background sweep with no screen of its own; covered by tests/Unit/Service/Form/FormUploadPurgeTest.php::testExpiredTokensAndOldOrphanedBytesGoLiveTokensAndYoungOrphansStay (phpunit)

### Requirement: A form link MAY open an existing record for change (REQ-FJR-008)

A journey MAY declare `mode: update` with a target schema. It SHALL then be started only from an access link whose subject is one object of that schema and whose capabilities include `edit`. The run SHALL be prefilled with the object's current values for the fields the journey declares, and its submit SHALL update that object through the same save path, validation and audit as any other update. Fields the journey does not declare SHALL be neither shown nor changed. An expired or revoked link SHALL answer as REQ-ABL-003 says.

#### Scenario: A resident corrects their own request through a link

- **GIVEN** an object `aanvraag` with `telefoon: 0612345678` and an access link on it with the `edit` capability for a journey that declares `telefoon`
- **WHEN** the link is opened without an account and `telefoon` is changed to `0687654321` and submitted
- **THEN** the object holds `0687654321`
- **AND** the audit trail records the update with the link as the actor

#### Scenario: A field outside the journey is untouched

- **GIVEN** the same link and journey, and an object field `status` the journey does not declare
- **WHEN** a client submits `status: afgehandeld` through the run
- **THEN** the answer is refused and `status` keeps its value
- @e2e exclude a client posting a field the form never shows cannot be staged from the form screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Form\LinkUpdateRunTest::testAFieldOutsideTheJourneyIsRefusedAndNothingIsSaved (`status: afgehandeld` is refused with 422 and the finding `out-of-journey` for `status`, and the object is never saved)

### Requirement: A journey write MAY repeat per list item, each item to its own target (REQ-FJR-009)

Filed by buildiq `forms-multi-product-request` (REQ-BQMP-001, REQ-BQMP-002). A
`writes[]` entry MAY carry `forEach`, an earlier list answer; the run SHALL
commit it once per item in list order, `item.<key>` reading the item's fields.
`targetBy` and `targets` SHALL send each item to `{register, schema, typeValue}`
of its own value. Save SHALL refuse an unmapped value or a mapping property one
target lacks, naming value and property.

#### Scenario: Two products, each on its own case type, under one bundle

- **GIVEN** a journey whose last step declares a bundle write to `aanvraagbundel` and a write with `forEach: producten`, `targetBy: product` and targets `parkeervergunning` → schema `zaak`, type `PV` and `afvalcontainer` → schema `zaak`, type `AC`
- **WHEN** a resident submits `producten` with one parking permit and one waste container
- **THEN** one `aanvraagbundel` object and two `zaak` objects exist, each `zaak` holds the bundle's id, one has type `PV` and the other `AC`
- **AND** the response reports both items with their written ids
- @e2e exclude {no screen: a step's writes are committed server-side by JourneyRunService and FormSubmitService behind the public journey run API, no page in src/ drives a journey run; asserted by JourneyRunServiceTest::testEachProductIsWrittenToItsOwnTargetUnderTheBundle and JourneyRepeatingCommitTest::testEachItemGoesToItsOwnValuesTargetWithItsTypeValue}

#### Scenario: A product without a target is refused at save

- **GIVEN** a product list whose values are `parkeervergunning` and `afvalcontainer` and a repeating write whose `targets` maps only `parkeervergunning`
- **WHEN** the journey is saved
- **THEN** the save is refused with a finding naming `afvalcontainer`
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyRepeatingWriteCheckTest::testAProductWithoutATargetIsRefusedAtSave}

#### Scenario: A field missing on one target is named

- **GIVEN** a repeating write whose mapping writes `kenteken`, and the target schema for `afvalcontainer` without that property
- **WHEN** the journey is saved
- **THEN** the save is refused with a finding naming `afvalcontainer` and `kenteken`
- @e2e exclude {no screen: journey definitions are validated on write by JourneyAuthoringValidator through JourneyValidationListener, openregister has no journey editor page in src/; asserted by JourneyRepeatingWriteCheckTest::testAFieldMissingOnOneTargetIsNamed}

### Requirement: Repeated items MAY hang under one bundle and MUST commit and retry per item (REQ-FJR-010)

Filed by buildiq `forms-multi-product-request` (REQ-BQMP-003). One non-repeating
entry MAY carry `bundle: true`; it SHALL commit first, items MAY reference it with
`{ "$write": "<as>" }`, and a refused bundle SHALL write no item. Each item SHALL
commit all or none on its own. The response SHALL report each item's outcome by
list index. A resubmit SHALL write only items without a committed object.

#### Scenario: A failed item is retried without duplicating the others

- **GIVEN** a submitted step whose first item was written and whose second item was refused
- **WHEN** the filer corrects the second item and submits the step again
- **THEN** the second item is written, the first item still exists exactly once, and the bundle exists exactly once
- @e2e exclude {no screen: a step's writes are committed server-side by JourneyRunService and FormSubmitService behind the public journey run API, no page in src/ drives a journey run; asserted by JourneyRunServiceTest::testAResubmitWritesOnlyTheRefusedItem and JourneyRepeatingCommitTest::testAResubmitKeepsWhatThisRunWroteAndWritesOnlyWhatIsMissing}

### Requirement: A form field may answer a definition of an extending form

When the destination schema declares `x-openregister-extends-form.values` with
mode `array` on one of its properties, a form field or a fixed value that
names no top-level property MUST be accepted and its answer MUST be stored as a `{nameKey, valueKey}`
entry in the declared array property. Schemas without such a declaration MUST
keep refusing an unknown property.

#### Scenario: A business reports a move through the portal

- GIVEN a case schema whose `caseType` declares values `{mode: array, arrayKey: properties, nameKey: name, valueKey: value}`
- AND a form bound to it with fixed `caseType` and a field mapped to `nieuwePostcode`
- WHEN the binding is validated
- THEN no `property-unknown` finding is raised for `nieuwePostcode`
- WHEN the form is submitted with `nieuwePostcode = 3812PL`
- THEN the created case carries `{name: nieuwePostcode, value: 3812PL}` in `properties`

#### Scenario: A schema without the declaration is unchanged

- GIVEN a schema without a values declaration and without additional properties
- WHEN a field is mapped to a property the schema does not have
- THEN the binding gets a `property-unknown` finding, as before
- @e2e exclude {no screen: a form binding is judged server-side by FormDestinationValidator, no page in src/ edits or validates a form binding; asserted by FormDestinationValidatorTest::testAnUnknownPropertyIsReportedUnlessExtrasAreAllowed and ExtendingFormValuesTest::testASchemaWithoutADeclarationHasNoReader}

#### Scenario: A fixed value answers a definition

- GIVEN the same case schema and a binding whose fixed values carry `kvkNummer`
- WHEN the binding is validated
- THEN no `property-unknown` finding is raised for `kvkNummer`
- AND the submitted case carries `{name: kvkNummer, value: <the fixed value>}` in `properties`
- @e2e exclude {no screen: a form binding is judged server-side and the answer folds into the case on submit; asserted by FormDestinationValidatorDestinationBehaviourTest::testAFixedValueAnswersADefinitionOfAnExtendingSchema (no `property-unknown` for the fixed `kvkNummer`) and ExtendingFormValuesTest::testAnswersFoldIntoTheArrayAsText (the answer folds into `properties` as `{name, value}`)}
