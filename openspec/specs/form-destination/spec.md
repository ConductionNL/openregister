# form-destination Specification

## Purpose

A form submits into the object a person works on, a case, a ticket or whatever its destination schema holds, never into an intake beside it. OpenRegister judges a form's mapping against that destination schema when the form is built, creates the destination in one request when it is submitted, holds uploaded files as short-lived tokens until the submit claims them, keeps forms valid when their destination schema changes, and lets an owner keep an unfinished submission as a draft.

## Requirements

### Requirement: OpenRegister MUST judge a form's mapping against its destination schema

`FormDestinationValidator::validate(mapping, schema, options)` SHALL return one finding per problem, each `{ field?, property, code, message }`. The mapping is `{ fields: [ { field, property, type?, format?, options?, maxLength?, minLength?, maximum?, minimum?, pattern? } ], fixed: { property: value } }`. A required property with no field, fixed value, `default`, `computed` or `x-openregister.serverSet` marker SHALL be reported as `required-unmapped`.

#### Scenario: A required property with no source is reported

- **GIVEN** schema `case` requiring `title` and `caseType`
- **AND** a mapping covering `title` only
- **WHEN** the validator runs
- **THEN** it returns one finding, property `caseType`, code `required-unmapped`
- @e2e exclude covered by tests/Unit/Service/Form/FormDestinationValidatorTest.php::testARequiredPropertyWithNoSourceIsReported (phpunit)

#### Scenario: A property a listener fills is not reported

- **GIVEN** schema `case` requiring `identifier`, marked `x-openregister.serverSet: true`
- **WHEN** a mapping without `identifier` is validated
- **THEN** no finding names `identifier`
- @e2e exclude a save-time check with no screen of its own; asserted by phpunit:Service\Form\FormDestinationValidatorTest::testAServerSetDefaultedOrComputedPropertyIsNotReported

### Requirement: The validator MUST report a binding the destination property cannot take

The validator SHALL report a field or fixed value into a property the schema lacks as `property-unknown`, unless the schema's configuration sets `additionalProperties: true`; a field into a read-only property as `property-read-only`; a type or format that cannot produce the property's as `type-mismatch` or `format-mismatch`; a free-text field into an enum as `enum-unconstrained`; and a choice option outside the enum as `enum-value-unknown`.

#### Scenario: A field into a read-only property is reported

- **GIVEN** schema `case` with a read-only property `closedAt`
- **WHEN** a mapping binds a form field to `closedAt`
- **THEN** the validator returns a finding, property `closedAt`, code `property-read-only`
- @e2e exclude validator with no screen of its own (a form author's tool calls POST /api/forms/validate); PHPUnit FormDestinationValidatorTest::testAFieldIntoAReadOnlyPropertyIsReported and FormDestinationValidatorDestinationBehaviourTest::testEachMappedFieldIsJudgedAgainstItsProperty

#### Scenario: An unknown property is reported unless the schema allows extras

- **GIVEN** schema `case` without `notes`, and its configuration without `additionalProperties`
- **WHEN** a mapping binds a field to `notes`
- **THEN** the validator returns `property-unknown` for `notes`
- **AND** with `additionalProperties: true` in the schema's configuration, it returns no finding for `notes`
- @e2e exclude validator with no screen of its own; PHPUnit FormDestinationValidatorTest::testAnUnknownPropertyIsReportedUnlessExtrasAreAllowed and FormDestinationValidatorDestinationBehaviourTest::testWithExtrasAllowedOnlyAFieldWithoutAPropertyIsUnknown; Newman openregister-api-timetrackerlinks-analyticslinks ('33 forms / validate')

### Requirement: The validator MUST report bounds and fixed values the property refuses

The validator SHALL report a field bound looser than the property's, or missing a bound the property sets, as `constraint-looser`, and a fixed value the property refuses as `fixed-value-invalid`.

#### Scenario: A looser bound is reported

- **GIVEN** a property `title` with `maxLength: 80`
- **WHEN** a mapping binds a text field without a `maxLength`, or with `maxLength: 200`, to it
- **THEN** the validator returns `constraint-looser` for `title`
- **AND** a fixed value of 120 characters for `title` is reported as `fixed-value-invalid`
- @e2e exclude validator with no screen of its own; PHPUnit FormDestinationValidatorTest::testAConstraintLooserThanThePropertyIsReported, FormFieldRulesTest::testLooserConstraints and FormFieldRulesTest::testFixedValueFit (a 120-character fixed value into maxLength 80 is refused)

### Requirement: The validator MUST judge the destination against the form's audience

A form for a `public` or `authenticated` audience into a schema whose authorization does not grant that audience create SHALL be reported as `destination-not-public`. A binding for the `portal-system` audience (a portal writing for the organisation, not as the visitor) SHALL NOT be judged against the create rule, which stays closed to a direct API call (decision (b), dossiq#7098). A schema whose configuration sets `staging: true` SHALL be reported as `destination-is-staging`.

#### Scenario: A portal binding that writes for the organisation may target a closed destination

- **GIVEN** a destination schema whose create rule names only staff groups
- **WHEN** its mapping is judged for the `portal-system` audience
- **THEN** no `destination-not-public` finding is returned, while the same mapping for the `public` audience still gets one
- **AND** a staging destination is still reported as `destination-is-staging`
- @e2e exclude validator with no screen of its own; PHPUnit FormDestinationValidatorDestinationBehaviourTest::testAPortalSystemBindingMayTargetADestinationClosedToThePublic and ::testAPortalSystemBindingStillMayNotTargetAStagingSchema

### Requirement: Task forms and form authors MUST be judged by the same validator

`TaskFormReader::validate` SHALL delegate to `FormDestinationValidator`, so flow task forms and object forms are judged by one service. `POST /api/forms/validate` SHALL return `{ accepted, findings }` for an author; a mapping with findings is not accepted, from the first release (Q9, Ruben, 10 October 2026: no report-only release).

#### Scenario: A flow task form uses the same service

- **GIVEN** a user-task step whose form names a read-only property
- **WHEN** the step is saved
- **THEN** the refusal comes from `FormDestinationValidator`, and `TaskFormReader` delegates to it
- @e2e exclude a save-time check with no screen of its own; asserted by phpunit:Service\Task\TaskFormReaderTest::testTheStepSaveRefusalComesFromTheFormDestinationValidator

#### Scenario: An author's check names the findings

- **GIVEN** a mapping that leaves a required property unmapped
- **WHEN** an author posts it to `POST /api/forms/validate`
- **THEN** the answer is `accepted: false` with the `required-unmapped` finding
- @e2e exclude POST /api/forms/validate has no OpenRegister screen; PHPUnit FormsControllerTest::testValidateRefusesAMappingWithFindings and FormDestinationValidatorTest::testARequiredPropertyWithNoSourceIsReported; an API check is Newman's job

### Requirement: A submit MUST create the destination in one request and return its reference

`FormSubmitService::submit(destination, mapping, payload, subject, idempotencyKey, scope)` and `submitAll(writes, payload, subject, idempotencyKey, scope)` SHALL map the payload through the mapping, so only mapped fields and fixed values reach the object. They SHALL validate it with the destination's full validator whatever its hard-validation flag (server-filled properties excused from `required`), then create the object under the subject's RBAC; an anonymous submit is saved unowned.

#### Scenario: A schema without hard validation is still validated

- **GIVEN** a destination schema with hard validation off
- **WHEN** a payload missing a required property is submitted
- **THEN** the response is 422 with a `required` finding and nothing is created
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testASchemaWithoutHardValidationIsStillValidated (phpunit)

### Requirement: A submit MUST NOT choose the uuid of the object it writes

Without a mapping, the payload minus `_` and `@` keys and minus `id` and `uuid` SHALL be the object. An `id` or `@self.id` SHALL be dropped from the object whatever the mapping says. The only way for a submit to name an existing object SHALL be the draft id.

#### Scenario: A payload id does not become the object's uuid

- **GIVEN** a payload carrying `id` and `@self.id` set to the uuid of an existing object
- **WHEN** it is submitted without a draft id
- **THEN** a new object is created under its own uuid and the existing object is unchanged
- @e2e exclude submit API outcome, no screen; PHPUnit FormSubmitServiceTest::testAPayloadIdNeverPicksTheUuidOfASubmit and FormSubmitServiceAccessGoldenTest::testAPayloadNeverNamesTheObjectItWrites; an API check is Newman's job

### Requirement: A submit MUST answer with the reference and the confirmation fields

A successful submit SHALL return `reference` (the property marked `x-openregister.reference: true`, else the uuid), `id`, `receivedAt` (the object's created moment), a `confirmation` map of every property marked `x-openregister.confirmation: true`, read after every create listener ran, and `objects[]` listing each write.

#### Scenario: The response carries the listener-computed fields

- **GIVEN** a destination whose `termStartsAt` is set by an `ObjectCreatingEvent` listener and marked `x-openregister.confirmation: true`
- **WHEN** a valid payload is submitted
- **THEN** the response is 201 and `confirmation.termStartsAt` holds the listener's value
- @e2e exclude needs an owning app's ObjectCreatingEvent listener and is a response field; PHPUnit FormSubmitServiceTest::testTheResponseCarriesTheListenerComputedFields

### Requirement: A refused submit MUST say why with its status

A refused payload SHALL answer 422 `{ message, findings }`; a subject not allowed to create 403; an unknown destination 404; an unreachable destination 503 "try again later" with nothing created (Q3).

#### Scenario: An unreachable destination creates nothing

- **GIVEN** a destination whose register cannot be written at the moment
- **WHEN** a valid payload is submitted
- **THEN** the response is 503 "try again later" and no object exists for the submit
- @e2e exclude needs a database that refuses writes mid-request, which a browser cannot cause; PHPUnit FormSubmitServiceTest::testAnOutageIsATryAgainLaterAndLeavesNothing and FormSubmitRefusalsTest::testAnythingElseIsALogged503

### Requirement: A repeated idempotency key MUST repeat the first answer or be refused

A submit repeated with the same idempotency key by the same subject with the same payload within 24 hours SHALL repeat the first answer and create nothing. The same key from another subject, with another payload, or while the first is still being written SHALL answer 409. Without a locking provider the key is not reserved; the store SHALL log that once per process.

#### Scenario: A repeated idempotency key repeats the answer

- **GIVEN** a submit with key `k1` that created object 7
- **WHEN** the same key is submitted again within 24 hours by the same subject with the same payload
- **THEN** the response repeats object 7's reference and no object is created
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testARepeatedIdempotencyKeyRepeatsTheAnswer (phpunit)

#### Scenario: A key is not reserved on an instance without a locking provider

- **GIVEN** an instance whose locking provider is the no-op one (no memory cache configured for locking)
- **WHEN** two submits with the same key run at the same time
- **THEN** the key is not reserved, so both can write; the stored answer still repeats for every retry after the first submit finished, and the store logs once per process that a locking cache (`memcache.locking`) closes this gap
- @e2e exclude two simultaneous submits and a log line, no screen; PHPUnit FormIdempotencyStoreBehaviourTest::testANoopLockingProviderIsWarnedAboutOncePerProcess and FormIdempotencyStoreTest::testANoopLockingProviderIsSaidOnceInTheLog

#### Scenario: A repeated key from somebody else, or with another payload, is refused

- **GIVEN** a submit with key `k1` that created object 7
- **WHEN** another subject, or the same subject with another payload, submits key `k1` within 24 hours
- **THEN** the response is 409, carries nothing of object 7's answer, and no object is created
- @e2e exclude Idempotency-Key handling is an API outcome, no screen; PHPUnit FormSubmitServiceTest::testAnIdempotencyKeyDoesNotHandTheAnswerToSomebodyElse and FormIdempotencyStoreTest::testAnotherBindingGetsNoAnswerOnlyAConflict; an API check is Newman's job

#### Scenario: A parallel retry with the same key is refused

- **GIVEN** a submit with key `k1` that is still being written
- **WHEN** the same key arrives again before it finishes
- **THEN** the second request is answered 409 and only one object is created
- @e2e exclude needs two requests in flight at once on one key, not a browser flow; PHPUnit FormSubmitServiceTest::testTwoConcurrentSubmitsWithOneKeyCreateOneObject and FormIdempotencyStoreTest::testAReservedKeyRefusesASecondRequestUntilReleased

### Requirement: A form stored in OpenRegister MUST be submittable over a public route

`POST /api/forms/{formId}/submit` SHALL wrap the submit with `#[PublicPage]`, `#[AnonRateLimit]`, `#[UserRateLimit]` and `#[BruteForceProtection]` (ADR-082). An unknown, unpublished or destination-less form SHALL answer one identical 404 and register a brute-force attempt. A filled honeypot field `_hp` SHALL answer 202 and store nothing. A form whose `audience` is not `public` SHALL answer 401 to an anonymous visitor.

#### Scenario: An unknown and an unpublished form answer alike

- **GIVEN** an unpublished form and a form id that does not exist
- **WHEN** both are submitted to
- **THEN** both answer the same 404 and each registers a brute-force attempt
- @e2e exclude a public submit route's status codes and brute-force attempts, no screen; PHPUnit FormDefinitionResolverTest::testEverythingElseIsTheSame404 and FormsControllerTest::testAnUnknownFormIsA404AndAnAttempt; Newman openregister-api-timetrackerlinks-analyticslinks ('submit: unknown form', 'submit: unpublished object is not a form')

#### Scenario: A filled honeypot stores nothing

- **WHEN** a published public form is submitted with `_hp` filled
- **THEN** the answer is 202 and no object is created
- @e2e exclude covered by tests/Unit/Controller/FormsControllerTest.php::testAFilledHoneypotStoresNothing (phpunit)

### Requirement: A form stored in OpenRegister MUST be recognised by its body

A form stored in OpenRegister SHALL be any object whose body carries `status: published` (or `published: true`) and either `destination: { register, schema }` or `writes[]`, and optionally `mapping` and `audience`.

#### Scenario: A published object with a destination is a form

- **GIVEN** an object with `status: published` and `destination: { register, schema }`
- **WHEN** a valid payload is submitted to `POST /api/forms/{id}/submit`
- **THEN** the destination object is created
- @e2e exclude submit API outcome, no screen; PHPUnit FormDefinitionResolverTest::testAPublishedFormResolves and FormsControllerTest::testASubmitAnswers201; Newman openregister-api-timetrackerlinks-analyticslinks ('submit: success as admin')

### Requirement: A submit writing several objects MUST commit all or none

The service SHALL validate every write before the first. When a write is refused after earlier writes succeeded, it SHALL delete those earlier writes before responding, and SHALL audit both the create and the delete.

#### Scenario: A refused second write deletes the first

- **GIVEN** writes `organisation` then `contact`, where `contact` breaks a uniqueness rule
- **WHEN** submitted
- **THEN** the response is 422 naming the `contact` finding, and the organisation no longer exists
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testARefusedSecondWriteDeletesTheFirst (phpunit)

### Requirement: Upload tokens MUST hold bytes only and expire

`POST /api/forms/{formId}/uploads` SHALL accept one file and the destination `property` it is for, check it against that property's file rules (`maxSize` in bytes or `fileConfiguration.maxSize` in MB, `allowedTypes` or `fileConfiguration.allowedMimeTypes`, read as the save path reads them), and return `{ token, expiresAt }`. A property without `maxSize` SHALL be capped at 20 MiB (`FormUploadStore::DEFAULT_MAX_BYTES`), because the endpoint is a public page; a declared limit is kept.

#### Scenario: An oversized file is refused at upload

- **GIVEN** a destination file rule of 10 MB
- **WHEN** a 12 MB file is uploaded
- **THEN** the response is 422 and no token is issued
- @e2e exclude an upload refusal asserted on the store; asserted by phpunit:Service\Form\FormUploadStoreTest::testAnOversizedFileIsRefused

### Requirement: An upload token MUST be claimed only once its write succeeded

A submit SHALL claim tokens by a payload value `{ "uploadToken": "<token>" }` for the property the token was issued for, and only after its last write succeeded, so a refused submit leaves the files for the retry. A draft save SHALL claim its tokens the same way once the draft is written, because the files then sit on the draft.

#### Scenario: A refused submit leaves the token for the retry

- **GIVEN** a payload with an upload token and a missing required property
- **WHEN** it is submitted, refused 422, then corrected and submitted again with the same token
- **THEN** the second submit is accepted and the file sits on the created object
- @e2e exclude upload token lifecycle over the API, no screen; PHPUnit FormSubmitServiceTest::testAnUploadTokenIsClaimedOnlyOnSuccess

### Requirement: A token claimed for a draft MUST keep serving that draft for 24 hours

A token claimed for a draft SHALL leave a record of its form, property and draft for 24 hours. A later autosave or the final submit of that draft that still carries the token SHALL be satisfied by it (the property stays as the draft stores it) instead of refused 422. A token claimed by another draft, issued for another property or form, expired, or never issued stays unknown.

#### Scenario: An autosave repeating a claimed token is accepted

- **GIVEN** a draft whose first save claimed token `t1` for property `attachment`
- **WHEN** a later autosave of the same draft still carries `t1`
- **THEN** the save is accepted and `attachment` keeps the stored file
- **AND** another draft carrying `t1` is refused 422
- @e2e exclude a leaf portal's autosave over the API, no OpenRegister screen; PHPUnit FormSubmitServiceTest::testAnAutosaveWithTheTokenItsDraftAlreadyClaimedIsAccepted and ::testATokenAnotherDraftClaimedIsStillRefused

### Requirement: Unclaimed upload tokens MUST be purged hourly

Unclaimed tokens SHALL be deleted after 24 hours by an hourly background job that logs its count, a zero included.

#### Scenario: The purge logs what it removed

- **GIVEN** one token older than 24 hours and one issued an hour ago, neither claimed
- **WHEN** the hourly purge runs
- **THEN** the old token and its bytes are gone, the new one remains, and the log names a count of 1
- @e2e exclude background job and log line, no screen; PHPUnit FormUploadPurgeJobTest::testItRunsHourlyAndLogsBothCounts and FormUploadStoreTest::testThePurgeCountsExpiredTokens

### Requirement: Saving a schema MUST re-check the forms that submit into it

When a schema's properties or required list are saved, OpenRegister SHALL dispatch `FormDestinationDependentsEvent` with the proposed definition, each owning app adds its published forms, and the validator SHALL run for each, from the first release (Q9).

#### Scenario: The owning apps' forms are judged against the proposed definition

- **GIVEN** two published forms into `ticket`, one mapping `priority` and one not
- **WHEN** a save proposes `priority` as required
- **THEN** the validator runs for both forms and only the second has a `required-unmapped` finding
- @e2e exclude a save-time check with no screen of its own; asserted by phpunit:Service\Form\FormDependentsCheckTest::testTheOwningAppsFormsAreJudgedAgainstTheProposedDefinition

### Requirement: A schema save MUST unpublish the forms it breaks by default

With the owning app's default setting (`formDestinationBreak: unpublish`), after the save each broken form SHALL be unpublished through its owning app, its author notified (`form_unpublished`), and the save response SHALL list each affected form with its outcome and findings under `affectedForms`.

#### Scenario: A new required property unpublishes a form that lacks it

- **GIVEN** a published form into `ticket` without `priority`, and the default setting
- **WHEN** `priority` becomes required
- **THEN** the form is unpublished, the response names it, and its author is notified
- @e2e exclude a save-time check with no screen of its own; asserted by phpunit:Service\Form\FormDependentsCheckTest::testANewRequiredPropertyUnpublishesTheFormThatLacksIt

### Requirement: An owning app MUST be able to refuse a schema save that breaks its forms

An owning app whose setting `formDestinationBreak` is `refuse` SHALL block a save that breaks one of its forms with 409 listing the forms, and nothing is unpublished (Q7).

#### Scenario: A refusing app blocks the save

- **GIVEN** a published form into `ticket` without `priority`, owned by an app set to `refuse`
- **WHEN** `priority` is made required through the schema API
- **THEN** the save answers 409 naming the form, the schema is unchanged and the form stays published
- @e2e exclude a save-time refusal with no screen of its own; asserted by phpunit:Controller\SchemasControllerFormRefusalTest::testARefusingAppBlocksTheSaveWith409NamingTheFormAndWritesNothing (control: testWithTheDefaultSettingTheSameChangeIsWritten)

### Requirement: Every writer of a schema MUST re-check the forms that submit into it

A schema written by the configuration importer, the import endpoint or the AI and MCP tools has no response to refuse, so the broken forms SHALL be unpublished and their authors notified there too; an owning app's `refuse` setting SHALL be logged as not honourable. The schema API judges the forms itself and SHALL claim its own save, so no form is unpublished twice.

#### Scenario: A schema import that adds a required property unpublishes a form that lacks it

- **GIVEN** a published form into `ticket` without `priority`
- **WHEN** a configuration import makes `priority` required on `ticket`
- **THEN** the form is unpublished and its author is notified, as for an edit through the schema API
- @e2e exclude needs an owning app's form; PHPUnit FormDestinationSchemaListenerTest::testAnImportThatAddsARequiredPropertyUnpublishesTheBrokenForms (unpublish and notify proven in FormDependentsCheckTest)

### Requirement: A create refusal MUST use the per-property error shape

`ObjectsController::create` SHALL answer a validation failure through the same handler update and patch use, so the body is the same `{ status, message, errors: [{ property, message }] }` and the status is the same (400 today; moving all three to 422 is question Q-openregister-F1).

#### Scenario: Create and update refuse alike

- **GIVEN** an object payload missing a required property
- **WHEN** it is sent to create and, for an existing object, to update
- **THEN** both answers carry the property in `errors[]` with the same status

### Requirement: An object MUST be able to carry the explicit lifecycle status `draft`

Object metadata SHALL carry a stored `@self.status` with at least the values `draft` and `active` (decision 180). An object without the field SHALL keep its status deduced from its dates, as today. Saving an object in `draft` SHALL run every schema rule except `required`. Moving an object from `draft` to `active` SHALL go through `FormSubmitService` or through the owner's activation (decision 216), SHALL run full validation, and SHALL fire the create-time effects that count as receipt (reference, `receivedAt`, listeners marked as receipt listeners). A plain save SHALL NOT move an object out of `draft`. A form's draft save SHALL create or update its destination object in `draft`.

#### Scenario: A draft without required data is saved
- **GIVEN** schema `case` requiring `description`
- **WHEN** a form saves a draft with no `description`
- **THEN** the object exists with `@self.status` `draft` and no `receivedAt`
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testADraftWithoutRequiredDataIsSaved (phpunit)

#### Scenario: A type-invalid draft is refused
- **GIVEN** a property `preferredDate` of format date-time
- **WHEN** a draft is saved with `preferredDate` holding a phone number
- **THEN** the save is refused with a `format-mismatch` finding and nothing is stored
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testATypeInvalidDraftIsRefused (phpunit)

#### Scenario: An object without the field reads as today
- **GIVEN** an object created before this change, with no stored status
- **WHEN** it is read
- **THEN** its status is deduced from its dates exactly as before
- @e2e exclude covered by tests/Unit/Db/ObjectEntityStatusTest.php::testAnObjectWithoutTheFieldReadsAsToday (phpunit)

#### Scenario: A plain save still cannot leave draft

- **GIVEN** a draft and its owner
- **WHEN** the owner saves it with PUT or PATCH and `@self.status` set to `active`
- **THEN** the save is refused and the object is still a draft
- @e2e exclude {a save rule with no screen of its own; asserted by phpunit:Service\Object\SaveObjectDraftStatusTest::testAnUpdateKeepsTheDraftAndCannotLeaveIt (on the save path PUT and PATCH share: @self.status active on a draft raises ValidationException and the object stays draft)}

### Requirement: An object MUST leave `draft` only through a submit or its owner's activation

Moving an object from `draft` to `active` SHALL go through `FormSubmitService` or through the owner's activation (decision 216, change `draft-owner-activation-and-lifetime`), SHALL run full validation, and SHALL fire the create-time effects that count as receipt (reference, `receivedAt`, listeners marked as receipt listeners). A plain save SHALL NOT move an object out of `draft`.

#### Scenario: Leaving draft runs full validation and stamps receipt
- **GIVEN** a draft that now holds every required property
- **WHEN** it is submitted
- **THEN** `@self.status` becomes `active`, `receivedAt` is set, and the response carries the reference and confirmation fields
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testLeavingDraftRunsFullValidationAndStampsReceipt (phpunit)

### Requirement: A draft MUST be able to be owned by a scope value

A draft's owner SHALL be either a Nextcloud user or a scope value `<scope>:<reference>`, such as `portal:<subjectRef>` for a resident signed in at a portal without a Nextcloud account (decision 195). A scope is lower case letters, digits and hyphens; the whole value SHALL fit the owner column (64 characters). A Nextcloud user id cannot hold a colon, so a scope value never names a user. The owner value carries no app or procedure logic (decision 182).

#### Scenario: A portal subject saves, reads and sends its own draft
- **GIVEN** a caller asserting owner `portal:subject-1`
- **WHEN** it saves a draft, reads it back by id, finds it by destination, and sends it
- **THEN** the draft is stored with owner `portal:subject-1` and status `draft`, each read answers its data, and the send moves it to `active`
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testAPortalSubjectSavesReadsFindsAndSendsItsOwnDraft (phpunit)

#### Scenario: A malformed scope value is refused
- **WHEN** an owner is built from an empty reference, a scope with upper case or a colon, or a value longer than 64 characters
- **THEN** it is refused before anything is read or written
- @e2e exclude value-object validation with no screen; PHPUnit DraftOwnerTest::testAMalformedScopeValueIsRefused and DraftOwnerScopeTest::testAnyOtherScopeIsRefused

### Requirement: A scope-owned draft MUST be reachable only by its owner

A draft owned by a scope value SHALL be found, read, saved and sent only by a caller asserting that same owner; every other caller, a signed-in user included, SHALL get the same 404 an unknown draft id gets. The draft clause in the read RBAC and the draft lens on lists SHALL keep such a draft out of every list, as they keep any draft to its owner.

#### Scenario: Anyone else gets 404
- **GIVEN** a draft owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-2`, or a signed-in user, reads, saves or sends it by id
- **THEN** each answers 404 and the draft is unchanged
- @e2e exclude an API answer asserted on the service; asserted by phpunit:Service\Form\FormSubmitServiceTest::testAnyoneElseGets404OnAPortalDraft

### Requirement: The owner assertion MUST authorise a draft's writes, in process only

The owner assertion SHALL be the authorisation for every write of that draft, its start included: starting it SHALL NOT need the destination schema to allow public create, because the in-process caller vouches for its subject. A fresh submit without a draft SHALL stay under the destination's RBAC. No controller SHALL build an owner assertion or forward an explicit owner to a save, so a request cannot authorise its own draft.

#### Scenario: A scope-owned draft starts where the public may not create
- **GIVEN** a destination schema that does not let the public create
- **WHEN** an in-process caller asserting owner `portal:subject-1` saves a first draft, and later sends it
- **THEN** the draft is stored with that owner and the send moves it to `active`
- **AND** an anonymous submit without a draft into the same destination still answers 403
- @e2e exclude covered by tests/Unit/Service/Form/FormSubmitServiceTest.php::testAScopeOwnedDraftStartsWhereThePublicMayNotCreate (phpunit)

#### Scenario: A request cannot name the owner
- **WHEN** a draft save or a submit arrives over HTTP with `_owner` or `@self.owner` in its body
- **THEN** the service is handed the session user only, and neither key reaches the payload
- @e2e exclude a property of the controllers' source and request handling, no screen; PHPUnit FormsControllerTest::testARequestCannotNameADraftsOwner and ::testNoControllerAssertsADraftOwner

### Requirement: A draft MUST be able to be discarded by its owner

The owner of a draft SHALL be able to discard it (decisions 180 and 195). Only an object in status `draft` whose stored owner is exactly the asserted owner SHALL be discarded; a sent object, someone else's draft, an unknown id and an unknown destination SHALL answer "not found" and remove nothing. A discarded draft SHALL be deleted permanently, since it holds unsent answers and nothing refers to it.

#### Scenario: The owner discards its draft
- **GIVEN** a draft owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-1` discards it
- **THEN** the object is gone, not soft-deleted
- @e2e exclude a leaf portal's in-process discard, no OpenRegister screen; PHPUnit DraftDiscardTest::testDiscardsTheOwnersDraft

#### Scenario: Anything else is left alone
- **GIVEN** a draft owned by `portal:subject-2` and an active object owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-1` discards either
- **THEN** both answer "not found" and both objects remain
- @e2e exclude a leaf portal's in-process discard, no OpenRegister screen; PHPUnit DraftDiscardTest::testRefusesEverythingThatIsNotTheOwnersDraft

### Requirement: A list MUST hide drafts unless asked

An object list or search SHALL leave out objects in status `draft` by default (decision 201), whoever asks and by whichever path: an administrator and an app's service listing with RBAC off get the same work list. The caller's own drafts SHALL stay in the list. The query parameter `_drafts` SHALL change it, following `_archived`: absent or false is the work list, `_drafts=true` (or `_drafts=only`, the mode's own name) is drafts alone, `_drafts=any` is drafts beside the rest, `_drafts=none` leaves out every draft including the caller's own (decision 216), and an unrecognised value SHALL read as the work list. A query that filters on the stored status (`@self[status]`) without the parameter has named its statuses, so that filter SHALL decide. Counts and facets SHALL follow the same lens as the rows. The lens is a default on what a list shows and SHALL NOT widen what a caller may read. Reading one object by id is not a list and is unchanged. Generic by construction (decision 182).

#### Scenario: A work list leaves drafts out
- **GIVEN** schema `case` with one active object and one draft owned by somebody else
- **WHEN** an app's service lists `case` with RBAC off, or an administrator lists it
- **THEN** the list, its total and its facets hold the active object only
- @e2e exclude query building with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerDraftLensTest::testTheUnionPathHidesDraftsByDefault

#### Scenario: The owner still sees their own drafts
- **GIVEN** a draft owned by the signed-in caller
- **WHEN** the caller lists the schema without `_drafts`
- **THEN** their draft is in the list beside the objects that are not drafts
- @e2e exclude query building with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerDraftLensTest::testTheUnionPathKeepsTheCallersOwnDrafts

#### Scenario: A work list without the caller's own drafts

- **GIVEN** a draft owned by the signed-in caller and an active object in the same schema
- **WHEN** the caller lists the schema with `_drafts=none`
- **THEN** the list holds the active object and not the caller's draft
- **AND** the same list without the parameter holds both
- @e2e exclude covered by tests/Unit/Service/Object/DraftListLensTest.php::testNoneLeavesOutTheCallersOwnDraftsToo and tests/Unit/Service/Object/DraftListLensTest.php::testTheOwnerKeepsTheirOwnDrafts (phpunit)

### Requirement: The `_drafts` parameter MUST choose which drafts a list shows

Following `_archived`: absent or false SHALL be the work list, `_drafts=true` (or `_drafts=only`) drafts alone, `_drafts=any` drafts beside the rest, `_drafts=none` every draft left out including the caller's own (decision 216); an unrecognised value SHALL read as the work list. A filter on `@self[status]` without the parameter SHALL decide. Asking for drafts SHALL NOT widen what the read RBAC lets the caller reach.

#### Scenario: The filter shows them
- **WHEN** the list is asked with `_drafts=true`, with `_drafts=any`, or with `@self[status]=draft`
- **THEN** it answers drafts alone, drafts beside the rest, and the drafts the status filter names, each within what the caller may read
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerDraftLensTest::testTheUnionPathShowsDraftsWhenAsked

#### Scenario: A typo does not widen the list
- **WHEN** the list is asked with `_drafts=al`
- **THEN** it answers the work list without drafts
- @e2e exclude covered by tests/Unit/Service/Object/DraftListLensTest.php::testTheParameterPicksTheLens (phpunit)

### Requirement: The form destination check MUST refuse from the first release

Form save, journey save and schema save SHALL refuse on a finding from the first release that ships the validator. There SHALL be no report-only mode (decision 181).

#### Scenario: A form with one finding is not saved
- **GIVEN** a form with one `required-unmapped` finding
- **WHEN** it is saved
- **THEN** the save is refused and the finding is returned

### Requirement: A draft's owner MUST be able to make it definitive through the object API

The owner of a draft SHALL be able to move it to `active` with `POST /api/objects/{register}/{schema}/{id}/activate` (decision 216). The action SHALL be explicit: no field on a PUT or PATCH does the same. The request MAY carry `object`, property values laid over the stored draft before it is judged; `@self` and `id` in it SHALL be ignored. The object SHALL then pass every rule of its schema, whatever the schema's hard-validation flag, with the same excusals the form submit applies (a property with a default, a computation or the `serverSet` marker). On success the object SHALL keep its id, SHALL be stored with `@self.status` `active`, `ObjectActivatedEvent` SHALL be dispatched with the moment of receipt, and the answer SHALL be the object with HTTP 200.

Only the owner SHALL be admitted: the object's stored owner is exactly the asserted owner (decision 195). Over HTTP the asserted owner is the signed-in user and the request cannot name another. An administrator is not the owner. In-process callers MAY assert a scope value through `DraftActivation`. The save SHALL run under RBAC for a user owner.

A refusal SHALL change nothing and SHALL answer `{ message, reason, findings }` with an HTTP error status that reaches the caller unchanged: 401 `not-signed-in`, 404 `not-found` (unknown, or not readable by the caller), 409 `not-a-draft`, 403 `not-the-owner`, 422 `invalid` with one finding `{ property, code, message }` per property. Generic by construction (decision 182): the caller names the register, the schema and the object, OpenRegister knows no app or procedure.

#### Scenario: The owner makes a complete draft definitive

- **GIVEN** a draft the signed-in user owns, holding every required property
- **WHEN** the user posts to its `activate` action
- **THEN** the answer is 200 with the same id and `@self.status` `active`
- **AND** `ObjectActivatedEvent` is dispatched once
- @e2e exclude covered by tests/Unit/Service/Object/DraftActivationTest.php::testTheOwnerMakesACompleteDraftDefinitive (phpunit)

#### Scenario: An incomplete draft is refused per field

- **GIVEN** a draft that misses the required properties `subject` and `channel`
- **WHEN** its owner activates it
- **THEN** the answer is 422 with `reason` `invalid` and a `required` finding for `subject` and one for `channel`
- **AND** the object is still a draft and no event is dispatched
- @e2e exclude covered by tests/Unit/Service/Object/DraftActivationTest.php::testAnIncompleteDraftIsRefusedPerField (phpunit)

#### Scenario: A stored empty value is a property nobody filled in

- **GIVEN** a stored draft whose table holds null for `channel`, for a property with a default and for a server-set property
- **WHEN** its owner activates it
- **THEN** the finding for `channel` has code `required`, not a wrong-type finding about null
- **AND** the property with a default and the server-set property get no finding
- @e2e exclude covered by tests/Unit/Service/Object/DraftActivationTest.php::testAStoredNullIsAPropertyNobodyFilledIn (phpunit)

#### Scenario: Somebody else is refused with a real error status

- **GIVEN** a draft owned by another user, readable by an administrator
- **WHEN** the administrator activates it
- **THEN** the caller receives HTTP 403, not 200, with `reason` `not-the-owner`
- **AND** the object is still a draft
- @e2e exclude an API status asserted on the controller; asserted by phpunit:Controller\ObjectDraftControllerTest::testARefusalKeepsItsStatus (case 'somebody else's draft')

#### Scenario: What the caller may not read does not exist

- **GIVEN** a draft the caller may not read, and an id that does not exist
- **WHEN** the caller activates either
- **THEN** both answer 404 with `reason` `not-found`
- @e2e exclude an HTTP contract (404) with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\ObjectDraftControllerTest::testWhatTheCallerMayNotReadAnswers404

#### Scenario: The register of another organisation does not hide the owner's draft
@e2e exclude unit; ObjectDraftControllerTest covers the lookup with mappers that answer as the real ones do, the Newman collection openregister-draft-activation runs after openregister-crud has switched multitenancy on

- **GIVEN** multitenancy is on, and an administrator made the register and the schema in their organisation
- **AND** a user of another organisation made a draft in them, which they can read
- **WHEN** that user activates it
- **THEN** the register and the schema are found as the object API finds them, and the draft's own read decides
- **AND** the answer is not 404

#### Scenario: A scope-value owner activates its own draft

- **GIVEN** a draft owned by `portal:subject-1`
- **WHEN** in-process code activates it asserting `portal:subject-1`
- **THEN** it becomes `active`
- **AND** the same call asserting `portal:subject-2` is refused with `not-the-owner`
- @e2e exclude covered by tests/Unit/Service/Object/DraftActivationTest.php::testAScopeValueOwnerActivatesItsOwnDraft (phpunit)

### Requirement: A draft MUST NOT be changed by somebody who cannot read it

A draft answers to its owner only, unless its schema shows drafts to others (`draftsVisible`). A save under RBAC whose own lookup does not find the object SHALL look the uuid up once more past the read rule, and SHALL refuse the write when it is a draft kept from the caller. So a PATCH, and a create that names the draft's id, cannot write over somebody else's draft or return its content. The refusal is `NotAuthorizedException`, delivered as 403. A save with RBAC off (an administrator, a job, a scope-value owner, decision 195) is judged by its caller, as before. A stored object that is not a draft, and a uuid nobody stored, are judged as before.

#### Scenario: A colleague cannot change a draft through PATCH
@e2e exclude unit; ObjectServiceDraftWriteTest covers the save with the mapper answering as the read rule does, the Newman collection openregister-draft-activation asserts the delivered refusal and the unchanged draft from a third account

- **GIVEN** a draft owned by one user, on a schema every signed-in user may create and update in
- **WHEN** another user, not an administrator, sends a PATCH to it, or a POST that names its id
- **THEN** the write is refused with 403
- **AND** the draft holds what its owner typed

#### Scenario: The rule is about drafts only

- **GIVEN** the same save on a uuid nobody stored, on a stored object that is not a draft, with RBAC off, and on a schema with `draftsVisible`
- **WHEN** it runs
- **THEN** each is judged as it was before this requirement
- @e2e exclude a save judged in-process with no screen of its own; asserted by phpunit:Service\ObjectServiceDraftWriteTest::testAChosenUuidNobodyStoredIsStillACreate (a uuid nobody stored), ::testAHiddenObjectThatIsNoDraftIsJudgedAsBefore (a stored object that is not a draft), ::testWithRbacOffTheCallerDecides (RBAC off) and ::testASchemaThatShowsItsDraftsKeepsItsOwnRules (a schema with `draftsVisible`)

### Requirement: A draft lifetime MUST default to thirty days, and a schema MUST be able to change it or opt out

A draft SHALL have a lifetime of 30 days unless its schema says otherwise (decisions 201 and 228). A schema SHALL be able to declare `draftLifetimeDays` in its configuration: a whole number of days, 1 or more, sets another lifetime; `false` opts out and the schema's drafts SHALL be kept. An absent key or `null` SHALL mean the default. The key SHALL survive a schema save, an import and an export, the value `false` included. Any other value (zero, a negative number, a fraction, `true`, text) SHALL be refused: it SHALL be stored as `false` and reported as a dropped key, so a typing error keeps drafts and never reads as "remove every draft now" or "remove after 30 days". A stored value nobody can read SHALL keep the drafts too.

#### Scenario: No setting means thirty days

- **GIVEN** schema `case` without `draftLifetimeDays`, a draft last changed 30 days and one second ago and a draft last changed exactly 30 days ago
- **WHEN** the cleanup runs
- **THEN** the first draft is removed and the second stays
- @e2e exclude a background sweep with no screen of its own; asserted by phpunit:Service\Object\DraftExpiryTest::testASchemaWithoutTheSettingGetsThirtyDays

#### Scenario: A schema opts out

- **GIVEN** schema `memo` with `draftLifetimeDays: false` and a draft last changed years ago
- **WHEN** the cleanup runs
- **THEN** the draft stays and the schema's drafts are not listed
- @e2e exclude a background sweep with no screen of its own; asserted by phpunit:Service\Object\DraftExpiryTest::testASchemaThatOptsOutKeepsItsDrafts

#### Scenario: The lifetime and the opt-out survive an import and an export

- **GIVEN** an app's register file with a schema that sets `configuration.draftLifetimeDays` to 7 and one that sets it to `false`
- **WHEN** the file is imported, the register is exported and the export is imported again
- **THEN** the first schema's draft lifetime is 7 and the second keeps its drafts, after each step
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Configuration\DraftLifetimeImportExportTest::testTheLifetimeSurvivesImportExportAndReimport

#### Scenario: A value that is no lifetime keeps the drafts

- **WHEN** a schema is saved with `draftLifetimeDays` 0, -7, 1.5, `true` or "a week"
- **THEN** the key is stored as `false`, it is reported as dropped, and the rest of the configuration is kept
- @e2e exclude a schema save rule with no screen of its own; asserted by phpunit:Db\SchemaFormConfigurationTest::testAnUnusableDraftLifetimeIsDroppedAndReported

### Requirement: One background job MUST remove drafts past their schema's lifetime

OpenRegister SHALL run one background job, declared where it declares its jobs (`appinfo/info.xml`), once a day (decision 216). For every schema that stores its own objects and has a draft lifetime, in every register that carries it, the job SHALL remove each object in status `draft` whose last change (`updated`, else `created`) is older than that lifetime. It SHALL remove nothing else: an object that is not a draft, a draft of a schema that opts out, and a draft without any date SHALL stay. A schema served from an object source SHALL NOT be asked for drafts. Removal SHALL go through the ordinary object delete (`ObjectService::deleteObject()`), so its guards apply and the draft's files go with it; a delete that path refuses SHALL be logged and counted, and the sweep SHALL carry on.

The work of one run SHALL be bounded (decision 228): at most 1,000 delete attempts per run, and at most 5,000 drafts read per register and schema, the store being asked for the drafts past their lifetime alone (last changed before the cutoff, or never changed and created before it) so that the rows read are expired rows. What is left, beyond the delete attempts and beyond the rows read, SHALL be counted as deferred and SHALL wait for the next run, so that expired = removed + refused + deferred. The job SHALL log one line per register and schema that held an expired draft (register, schema, lifetime, expired, removed, refused, deferred) and one line with the totals, a zero included, at a level the default log level shows (warning) whenever a draft was removed or refused, and SHALL surface a failure rather than report success. Generic by construction (decision 182): no app carries a draft cleanup of its own.

Because the default applies to drafts that exist at the upgrade, the first run after it removes drafts that were kept until then. The changelog and the release notes SHALL say so.

#### Scenario: An abandoned draft is removed

- **GIVEN** schema `ticket` with `draftLifetimeDays` 7, a draft last changed eight days ago and a draft changed yesterday
- **WHEN** the job runs
- **THEN** the first draft is deleted through the ordinary delete and the second stays
- **AND** the log holds a line for `ticket` with its counts
- @e2e exclude a background sweep with no screen of its own; asserted by phpunit:Service\Object\DraftExpiryTest::testAnExpiredDraftIsRemovedAndAYoungOneStays

#### Scenario: One run is bounded

- **GIVEN** 1,002 expired drafts over two schemas
- **WHEN** the job runs
- **THEN** 1,000 are removed and 2 are counted as deferred
- @e2e exclude covered by tests/Unit/Service/Object/DraftExpiryTest.php::testOneRunIsBounded (phpunit)

#### Scenario: The job is registered

- **WHEN** `appinfo/info.xml` is read
- **THEN** it declares exactly one background job that runs the draft expiry
- @e2e exclude {app metadata with no screen; asserted by phpunit:AppInfo\DraftExpiryJobRegisteredTest::testInfoXmlDeclaresExactlyOneDraftExpiryJob (the background-jobs list holds exactly one draft job, DraftExpiryJob, a TimedJob)}

### Requirement: An administrator MUST be able to see what the draft cleanup would remove

OpenRegister SHALL offer `occ openregister:drafts:expired` (decision 228). It SHALL list, per register and schema, how many drafts a run of the cleanup at that moment would remove and the lifetime that applies, and SHALL remove nothing. `--json` SHALL print the same counts as JSON. A schema that opts out SHALL NOT be listed. The command SHALL say how a schema keeps its drafts.

#### Scenario: A look before the first run after an upgrade

- **GIVEN** schema `case` without a setting, holding two drafts older than 30 days and one of three days
- **WHEN** an administrator runs `occ openregister:drafts:expired`
- **THEN** the output names `case` with 2 drafts and 30 days
- **AND** no draft is removed
- @e2e exclude an occ command with no screen of its own; asserted by phpunit:Command\DraftsExpiredCommandTest::testItListsTheCountPerSchemaAndRemovesNothing

### Requirement: A draft MUST be deletable on every schema, and its delete MUST be permanent

A draft is not yet a record (decisions 180 and 216): it holds unsent input, nothing refers to it, and it was never received. The ordinary object delete SHALL therefore admit an object stored in status `draft` on a schema that declares `x-openregister-archival`, where every other user delete is refused. It SHALL admit nothing else: an object in any other status, an object without a stored status, and an object the caller's lookup cannot reach SHALL be refused as before. Every other rule of the delete SHALL still apply (the caller's delete permission, append-only, referential integrity). Deleting a draft SHALL remove it permanently, with its files, on every schema: no tombstone of unsent input is kept. A saved object can never return to `draft`, so no record can be made deletable this way.

#### Scenario: A draft on an archival schema is removed for good

- **GIVEN** schema `ticket` with an `x-openregister-archival` block and a stored draft
- **WHEN** its owner, or the draft cleanup, deletes it
- **THEN** the delete is not refused and the object is removed permanently
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectServiceDraftDeleteTest::testADraftOnAnArchivalSchemaIsDeletedForGood

#### Scenario: A record on the same schema is still refused

- **GIVEN** the same schema and an object in status `active`, or without a stored status
- **WHEN** a user deletes it
- **THEN** the delete is refused with `SCHEMA_ARCHIVAL_IMMUTABLE`, as before
- **AND** the delete handler is not reached, so nothing is removed and nothing is recorded as removed
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectServiceDraftDeleteTest::testARecordOnAnArchivalSchemaIsStillRefused

#### Scenario: An ordinary delete stays a soft delete

- **GIVEN** a schema without an archival block and an object that is not a draft
- **WHEN** it is deleted
- **THEN** it is soft-deleted as before
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ObjectServiceDraftDeleteTest::testAnOrdinaryDeleteStaysSoft

### Requirement: Removing a draft MUST leave one audit-trail entry without its content

The permanent delete of an object in status `draft` SHALL write exactly one entry on OpenRegister's audit trail (decision 226), through the audit trail's own entry point (`AuditTrailMapper::createAuditTrailEntry()`), so it is hash-chained and shows where other audit entries show. The entry SHALL carry the action `draft.removed`, the actor, the moment, the register, the schema and the object's id and uuid. The actor SHALL be the signed-in user, or `job:<name>` when a job removed the draft (`job:DraftExpiryJob` for the cleanup). Beside its columns the entry SHALL say that the object was a draft (`status: draft`, `permanent: true`), the register's and the schema's slug, the job's name, and the draft's owner. The entry SHALL NOT hold any property value or property name of the draft. A permanent delete of an object that is not a draft SHALL NOT write this entry. When the entry cannot be written, the removal stands and the same facts SHALL be logged as an error, without the content.

The entries the draft's own saves wrote before the removal lose their values before this entry is written: see gdpr-data-subject-rights, requirement "A removed draft leaves no values in the audit trail" (openregister#4708).

#### Scenario: A user removes a draft

- **GIVEN** a draft on schema `ticket` holding a subject and an e-mail address
- **WHEN** its owner deletes it
- **THEN** the audit trail holds one entry `draft.removed` with the owner as actor, register `service`, schema `ticket` and the draft's id
- **AND** no column of the entry holds the subject, the e-mail address or their property names
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\Object\DraftRemovalRecordTest::testARemovedDraftLeavesOneEntryWithoutItsContent

#### Scenario: The cleanup removes a draft

- **GIVEN** a draft past its schema's lifetime
- **WHEN** the cleanup removes it
- **THEN** the entry's actor is `job:DraftExpiryJob`
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\Object\DraftRemovalRecordTest::testARemovalByAJobNamesTheJob

#### Scenario: A record leaves no draft entry

- **GIVEN** an object in status `active`
- **WHEN** it is permanently deleted
- **THEN** no `draft.removed` entry is written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\DraftRemovalRecordTest::testAPermanentDeleteOfARecordWritesNoDraftEntry

### Requirement: A draft MUST NOT notify anybody until it leaves draft

The notification rules a schema declares (`x-openregister-notifications`) SHALL NOT fire for an object stored in status `draft`: not its first save, not its later saves (decisions 180 and 216). When a draft leaves draft, through the form submit or the owner's activation, its `created` rules SHALL fire once, as if the object had been created at that moment; the save that left draft SHALL NOT also fire `updated` rules. An object created outright is announced as before.

#### Scenario: A half-typed object notifies nobody
@e2e exclude unit; AnnotationNotificationListenerTest covers the draft's create and update, with an object created outright as control

- **GIVEN** schema `ticket` with a `created` rule that notifies a group
- **WHEN** an agent's draft ticket is saved and saved again
- **THEN** nobody is notified

#### Scenario: Leaving draft announces it once
@e2e exclude unit; AnnotationNotificationListenerTest covers the activation and the update event that comes with it

- **GIVEN** the same draft
- **WHEN** its owner makes it definitive
- **THEN** the `created` rule fires once, with the object as it was sent

### Requirement: A schema MUST be able to keep the caller's own drafts out of its lists

A schema SHALL be able to declare `draftsListed: false` in its configuration (decision 216). Lists, searches, counts and facets of that schema SHALL then leave out every draft by default, the caller's own included, on every query path. A caller who asks (`_drafts=true`, `_drafts=any`, or a filter on `@self[status]`) SHALL still get the drafts the read RBAC lets them reach. A schema without the key, or with `true`, SHALL keep the caller's own drafts in its lists, as decision 201 set. The key SHALL survive a schema save, an import and an export. It is for a schema whose drafts are offered back on their own entry screen, so a half-typed entry never sits in a work list or its total.

#### Scenario: A work list of such a schema holds no half-typed entry

- **GIVEN** schema `ticket` with `draftsListed: false` and a draft the signed-in agent owns
- **WHEN** the agent lists the schema without `_drafts`
- **THEN** the draft is not in the list, its total or its facets
- **AND** with `_drafts=true` the list holds the draft
- @e2e exclude query building with no screen of its own; asserted by phpunit:Service\Object\DraftListLensTest::testASchemaCanKeepOwnDraftsOutOfItsLists and Db\MagicMapper\MagicSearchHandlerDraftLensTest::testASchemaKeepsOwnDraftsOutOnBothPaths (the facet handler reads the same buildWhereClause)
