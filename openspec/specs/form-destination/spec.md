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

#### Scenario: A property a listener fills is not reported

- **GIVEN** schema `case` requiring `identifier`, marked `x-openregister.serverSet: true`
- **WHEN** a mapping without `identifier` is validated
- **THEN** no finding names `identifier`

### Requirement: The validator MUST report a binding the destination property cannot take

The validator SHALL report a field or fixed value into a property the schema lacks as `property-unknown`, unless the schema's configuration sets `additionalProperties: true`; a field into a read-only property as `property-read-only`; a type or format that cannot produce the property's as `type-mismatch` or `format-mismatch`; a free-text field into an enum as `enum-unconstrained`; and a choice option outside the enum as `enum-value-unknown`.

#### Scenario: A field into a read-only property is reported

- **GIVEN** schema `case` with a read-only property `closedAt`
- **WHEN** a mapping binds a form field to `closedAt`
- **THEN** the validator returns a finding, property `closedAt`, code `property-read-only`

#### Scenario: An unknown property is reported unless the schema allows extras

- **GIVEN** schema `case` without `notes`, and its configuration without `additionalProperties`
- **WHEN** a mapping binds a field to `notes`
- **THEN** the validator returns `property-unknown` for `notes`
- **AND** with `additionalProperties: true` in the schema's configuration, it returns no finding for `notes`

### Requirement: The validator MUST report bounds and fixed values the property refuses

The validator SHALL report a field bound looser than the property's, or missing a bound the property sets, as `constraint-looser`, and a fixed value the property refuses as `fixed-value-invalid`.

#### Scenario: A looser bound is reported

- **GIVEN** a property `title` with `maxLength: 80`
- **WHEN** a mapping binds a text field without a `maxLength`, or with `maxLength: 200`, to it
- **THEN** the validator returns `constraint-looser` for `title`
- **AND** a fixed value of 120 characters for `title` is reported as `fixed-value-invalid`

### Requirement: The validator MUST judge the destination against the form's audience

A form for a `public` or `authenticated` audience into a schema whose authorization does not grant that audience create SHALL be reported as `destination-not-public`. A binding for the `portal-system` audience (a portal writing for the organisation, not as the visitor) SHALL NOT be judged against the create rule, which stays closed to a direct API call (decision (b), dossiq#7098). A schema whose configuration sets `staging: true` SHALL be reported as `destination-is-staging`.

#### Scenario: A portal binding that writes for the organisation may target a closed destination

- **GIVEN** a destination schema whose create rule names only staff groups
- **WHEN** its mapping is judged for the `portal-system` audience
- **THEN** no `destination-not-public` finding is returned, while the same mapping for the `public` audience still gets one
- **AND** a staging destination is still reported as `destination-is-staging`

### Requirement: Task forms and form authors MUST be judged by the same validator

`TaskFormReader::validate` SHALL delegate to `FormDestinationValidator`, so flow task forms and object forms are judged by one service. `POST /api/forms/validate` SHALL return `{ accepted, findings }` for an author; a mapping with findings is not accepted, from the first release (Q9, Ruben, 10 October 2026: no report-only release).

#### Scenario: A flow task form uses the same service

- **GIVEN** a user-task step whose form names a read-only property
- **WHEN** the step is saved
- **THEN** the refusal comes from `FormDestinationValidator`, and `TaskFormReader` delegates to it

#### Scenario: An author's check names the findings

- **GIVEN** a mapping that leaves a required property unmapped
- **WHEN** an author posts it to `POST /api/forms/validate`
- **THEN** the answer is `accepted: false` with the `required-unmapped` finding

### Requirement: A submit MUST create the destination in one request and return its reference

`FormSubmitService::submit(destination, mapping, payload, subject, idempotencyKey, scope)` and `submitAll(writes, payload, subject, idempotencyKey, scope)` SHALL map the payload through the mapping, so only mapped fields and fixed values reach the object. They SHALL validate it with the destination's full validator whatever its hard-validation flag (server-filled properties excused from `required`), then create the object under the subject's RBAC; an anonymous submit is saved unowned.

#### Scenario: A schema without hard validation is still validated

- **GIVEN** a destination schema with hard validation off
- **WHEN** a payload missing a required property is submitted
- **THEN** the response is 422 with a `required` finding and nothing is created

### Requirement: A submit MUST NOT choose the uuid of the object it writes

Without a mapping, the payload minus `_` and `@` keys and minus `id` and `uuid` SHALL be the object. An `id` or `@self.id` SHALL be dropped from the object whatever the mapping says. The only way for a submit to name an existing object SHALL be the draft id.

#### Scenario: A payload id does not become the object's uuid

- **GIVEN** a payload carrying `id` and `@self.id` set to the uuid of an existing object
- **WHEN** it is submitted without a draft id
- **THEN** a new object is created under its own uuid and the existing object is unchanged

### Requirement: A submit MUST answer with the reference and the confirmation fields

A successful submit SHALL return `reference` (the property marked `x-openregister.reference: true`, else the uuid), `id`, `receivedAt` (the object's created moment), a `confirmation` map of every property marked `x-openregister.confirmation: true`, read after every create listener ran, and `objects[]` listing each write.

#### Scenario: The response carries the listener-computed fields

- **GIVEN** a destination whose `termStartsAt` is set by an `ObjectCreatingEvent` listener and marked `x-openregister.confirmation: true`
- **WHEN** a valid payload is submitted
- **THEN** the response is 201 and `confirmation.termStartsAt` holds the listener's value

### Requirement: A refused submit MUST say why with its status

A refused payload SHALL answer 422 `{ message, findings }`; a subject not allowed to create 403; an unknown destination 404; an unreachable destination 503 "try again later" with nothing created (Q3).

#### Scenario: An unreachable destination creates nothing

- **GIVEN** a destination whose register cannot be written at the moment
- **WHEN** a valid payload is submitted
- **THEN** the response is 503 "try again later" and no object exists for the submit

### Requirement: A repeated idempotency key MUST repeat the first answer or be refused

A submit repeated with the same idempotency key by the same subject with the same payload within 24 hours SHALL repeat the first answer and create nothing. The same key from another subject, with another payload, or while the first is still being written SHALL answer 409. Without a locking provider the key is not reserved; the store SHALL log that once per process.

#### Scenario: A repeated idempotency key repeats the answer

- **GIVEN** a submit with key `k1` that created object 7
- **WHEN** the same key is submitted again within 24 hours by the same subject with the same payload
- **THEN** the response repeats object 7's reference and no object is created

#### Scenario: A key is not reserved on an instance without a locking provider

- **GIVEN** an instance whose locking provider is the no-op one (no memory cache configured for locking)
- **WHEN** two submits with the same key run at the same time
- **THEN** the key is not reserved, so both can write; the stored answer still repeats for every retry after the first submit finished, and the store logs once per process that a locking cache (`memcache.locking`) closes this gap

#### Scenario: A repeated key from somebody else, or with another payload, is refused

- **GIVEN** a submit with key `k1` that created object 7
- **WHEN** another subject, or the same subject with another payload, submits key `k1` within 24 hours
- **THEN** the response is 409, carries nothing of object 7's answer, and no object is created

#### Scenario: A parallel retry with the same key is refused

- **GIVEN** a submit with key `k1` that is still being written
- **WHEN** the same key arrives again before it finishes
- **THEN** the second request is answered 409 and only one object is created

### Requirement: A form stored in OpenRegister MUST be submittable over a public route

`POST /api/forms/{formId}/submit` SHALL wrap the submit with `#[PublicPage]`, `#[AnonRateLimit]`, `#[UserRateLimit]` and `#[BruteForceProtection]` (ADR-082). An unknown, unpublished or destination-less form SHALL answer one identical 404 and register a brute-force attempt. A filled honeypot field `_hp` SHALL answer 202 and store nothing. A form whose `audience` is not `public` SHALL answer 401 to an anonymous visitor.

#### Scenario: An unknown and an unpublished form answer alike

- **GIVEN** an unpublished form and a form id that does not exist
- **WHEN** both are submitted to
- **THEN** both answer the same 404 and each registers a brute-force attempt

#### Scenario: A filled honeypot stores nothing

- **WHEN** a published public form is submitted with `_hp` filled
- **THEN** the answer is 202 and no object is created

### Requirement: A form stored in OpenRegister MUST be recognised by its body

A form stored in OpenRegister SHALL be any object whose body carries `status: published` (or `published: true`) and either `destination: { register, schema }` or `writes[]`, and optionally `mapping` and `audience`.

#### Scenario: A published object with a destination is a form

- **GIVEN** an object with `status: published` and `destination: { register, schema }`
- **WHEN** a valid payload is submitted to `POST /api/forms/{id}/submit`
- **THEN** the destination object is created

### Requirement: A submit writing several objects MUST commit all or none

The service SHALL validate every write before the first. When a write is refused after earlier writes succeeded, it SHALL delete those earlier writes before responding, and SHALL audit both the create and the delete.

#### Scenario: A refused second write deletes the first

- **GIVEN** writes `organisation` then `contact`, where `contact` breaks a uniqueness rule
- **WHEN** submitted
- **THEN** the response is 422 naming the `contact` finding, and the organisation no longer exists

### Requirement: Upload tokens MUST hold bytes only and expire

`POST /api/forms/{formId}/uploads` SHALL accept one file and the destination `property` it is for, check it against that property's file rules (`maxSize` in bytes or `fileConfiguration.maxSize` in MB, `allowedTypes` or `fileConfiguration.allowedMimeTypes`, read as the save path reads them), and return `{ token, expiresAt }`. A property without `maxSize` SHALL be capped at 20 MiB (`FormUploadStore::DEFAULT_MAX_BYTES`), because the endpoint is a public page; a declared limit is kept.

#### Scenario: An oversized file is refused at upload

- **GIVEN** a destination file rule of 10 MB
- **WHEN** a 12 MB file is uploaded
- **THEN** the response is 422 and no token is issued

### Requirement: An upload token MUST be claimed only once its write succeeded

A submit SHALL claim tokens by a payload value `{ "uploadToken": "<token>" }` for the property the token was issued for, and only after its last write succeeded, so a refused submit leaves the files for the retry. A draft save SHALL claim its tokens the same way once the draft is written, because the files then sit on the draft.

#### Scenario: A refused submit leaves the token for the retry

- **GIVEN** a payload with an upload token and a missing required property
- **WHEN** it is submitted, refused 422, then corrected and submitted again with the same token
- **THEN** the second submit is accepted and the file sits on the created object

### Requirement: A token claimed for a draft MUST keep serving that draft for 24 hours

A token claimed for a draft SHALL leave a record of its form, property and draft for 24 hours. A later autosave or the final submit of that draft that still carries the token SHALL be satisfied by it (the property stays as the draft stores it) instead of refused 422. A token claimed by another draft, issued for another property or form, expired, or never issued stays unknown.

#### Scenario: An autosave repeating a claimed token is accepted

- **GIVEN** a draft whose first save claimed token `t1` for property `attachment`
- **WHEN** a later autosave of the same draft still carries `t1`
- **THEN** the save is accepted and `attachment` keeps the stored file
- **AND** another draft carrying `t1` is refused 422

### Requirement: Unclaimed upload tokens MUST be purged hourly

Unclaimed tokens SHALL be deleted after 24 hours by an hourly background job that logs its count, a zero included.

#### Scenario: The purge logs what it removed

- **GIVEN** one token older than 24 hours and one issued an hour ago, neither claimed
- **WHEN** the hourly purge runs
- **THEN** the old token and its bytes are gone, the new one remains, and the log names a count of 1

### Requirement: Saving a schema MUST re-check the forms that submit into it

When a schema's properties or required list are saved, OpenRegister SHALL dispatch `FormDestinationDependentsEvent` with the proposed definition, each owning app adds its published forms, and the validator SHALL run for each, from the first release (Q9).

#### Scenario: The owning apps' forms are judged against the proposed definition

- **GIVEN** two published forms into `ticket`, one mapping `priority` and one not
- **WHEN** a save proposes `priority` as required
- **THEN** the validator runs for both forms and only the second has a `required-unmapped` finding

### Requirement: A schema save MUST unpublish the forms it breaks by default

With the owning app's default setting (`formDestinationBreak: unpublish`), after the save each broken form SHALL be unpublished through its owning app, its author notified (`form_unpublished`), and the save response SHALL list each affected form with its outcome and findings under `affectedForms`.

#### Scenario: A new required property unpublishes a form that lacks it

- **GIVEN** a published form into `ticket` without `priority`, and the default setting
- **WHEN** `priority` becomes required
- **THEN** the form is unpublished, the response names it, and its author is notified

### Requirement: An owning app MUST be able to refuse a schema save that breaks its forms

An owning app whose setting `formDestinationBreak` is `refuse` SHALL block a save that breaks one of its forms with 409 listing the forms, and nothing is unpublished (Q7).

#### Scenario: A refusing app blocks the save

- **GIVEN** a published form into `ticket` without `priority`, owned by an app set to `refuse`
- **WHEN** `priority` is made required through the schema API
- **THEN** the save answers 409 naming the form, the schema is unchanged and the form stays published

### Requirement: Every writer of a schema MUST re-check the forms that submit into it

A schema written by the configuration importer, the import endpoint or the AI and MCP tools has no response to refuse, so the broken forms SHALL be unpublished and their authors notified there too; an owning app's `refuse` setting SHALL be logged as not honourable. The schema API judges the forms itself and SHALL claim its own save, so no form is unpublished twice.

#### Scenario: A schema import that adds a required property unpublishes a form that lacks it

- **GIVEN** a published form into `ticket` without `priority`
- **WHEN** a configuration import makes `priority` required on `ticket`
- **THEN** the form is unpublished and its author is notified, as for an edit through the schema API

### Requirement: A create refusal MUST use the per-property error shape

`ObjectsController::create` SHALL answer a validation failure through the same handler update and patch use, so the body is the same `{ status, message, errors: [{ property, message }] }` and the status is the same (400 today; moving all three to 422 is question Q-openregister-F1).

#### Scenario: Create and update refuse alike

- **GIVEN** an object payload missing a required property
- **WHEN** it is sent to create and, for an existing object, to update
- **THEN** both answers carry the property in `errors[]` with the same status

### Requirement: An object MUST be able to carry the explicit lifecycle status `draft`

Object metadata SHALL carry a stored `@self.status` with at least the values `draft` and `active` (decision 180). An object without the field SHALL keep its status deduced from its dates, as today. Saving an object in `draft` SHALL run every schema rule except `required`. A form's draft save SHALL create or update its destination object in `draft`.

#### Scenario: A draft without required data is saved
- **GIVEN** schema `case` requiring `description`
- **WHEN** a form saves a draft with no `description`
- **THEN** the object exists with `@self.status` `draft` and no `receivedAt`

#### Scenario: A type-invalid draft is refused
- **GIVEN** a property `preferredDate` of format date-time
- **WHEN** a draft is saved with `preferredDate` holding a phone number
- **THEN** the save is refused with a `format-mismatch` finding and nothing is stored

#### Scenario: An object without the field reads as today
- **GIVEN** an object created before this change, with no stored status
- **WHEN** it is read
- **THEN** its status is deduced from its dates exactly as before

### Requirement: An object MUST leave `draft` only through a submit or its owner's activation

Moving an object from `draft` to `active` SHALL go through `FormSubmitService` or through the owner's activation (decision 216, change `draft-owner-activation-and-lifetime`), SHALL run full validation, and SHALL fire the create-time effects that count as receipt (reference, `receivedAt`, listeners marked as receipt listeners). A plain save SHALL NOT move an object out of `draft`.

#### Scenario: Leaving draft runs full validation and stamps receipt
- **GIVEN** a draft that now holds every required property
- **WHEN** it is submitted
- **THEN** `@self.status` becomes `active`, `receivedAt` is set, and the response carries the reference and confirmation fields

### Requirement: A draft MUST be able to be owned by a scope value

A draft's owner SHALL be either a Nextcloud user or a scope value `<scope>:<reference>`, such as `portal:<subjectRef>` for a resident signed in at a portal without a Nextcloud account (decision 195). A scope is lower case letters, digits and hyphens; the whole value SHALL fit the owner column (64 characters). A Nextcloud user id cannot hold a colon, so a scope value never names a user. The owner value carries no app or procedure logic (decision 182).

#### Scenario: A portal subject saves, reads and sends its own draft
- **GIVEN** a caller asserting owner `portal:subject-1`
- **WHEN** it saves a draft, reads it back by id, finds it by destination, and sends it
- **THEN** the draft is stored with owner `portal:subject-1` and status `draft`, each read answers its data, and the send moves it to `active`

#### Scenario: A malformed scope value is refused
- **WHEN** an owner is built from an empty reference, a scope with upper case or a colon, or a value longer than 64 characters
- **THEN** it is refused before anything is read or written

### Requirement: A scope-owned draft MUST be reachable only by its owner

A draft owned by a scope value SHALL be found, read, saved and sent only by a caller asserting that same owner; every other caller, a signed-in user included, SHALL get the same 404 an unknown draft id gets. The draft clause in the read RBAC and the draft lens on lists SHALL keep such a draft out of every list, as they keep any draft to its owner.

#### Scenario: Anyone else gets 404
- **GIVEN** a draft owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-2`, or a signed-in user, reads, saves or sends it by id
- **THEN** each answers 404 and the draft is unchanged

### Requirement: The owner assertion MUST authorise a draft's writes, in process only

The owner assertion SHALL be the authorisation for every write of that draft, its start included: starting it SHALL NOT need the destination schema to allow public create, because the in-process caller vouches for its subject. A fresh submit without a draft SHALL stay under the destination's RBAC. No controller SHALL build an owner assertion or forward an explicit owner to a save, so a request cannot authorise its own draft.

#### Scenario: A scope-owned draft starts where the public may not create
- **GIVEN** a destination schema that does not let the public create
- **WHEN** an in-process caller asserting owner `portal:subject-1` saves a first draft, and later sends it
- **THEN** the draft is stored with that owner and the send moves it to `active`
- **AND** an anonymous submit without a draft into the same destination still answers 403

#### Scenario: A request cannot name the owner
- **WHEN** a draft save or a submit arrives over HTTP with `_owner` or `@self.owner` in its body
- **THEN** the service is handed the session user only, and neither key reaches the payload

### Requirement: A draft MUST be able to be discarded by its owner

The owner of a draft SHALL be able to discard it (decisions 180 and 195). Only an object in status `draft` whose stored owner is exactly the asserted owner SHALL be discarded; a sent object, someone else's draft, an unknown id and an unknown destination SHALL answer "not found" and remove nothing. A discarded draft SHALL be deleted permanently, since it holds unsent answers and nothing refers to it.

#### Scenario: The owner discards its draft
- **GIVEN** a draft owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-1` discards it
- **THEN** the object is gone, not soft-deleted

#### Scenario: Anything else is left alone
- **GIVEN** a draft owned by `portal:subject-2` and an active object owned by `portal:subject-1`
- **WHEN** a caller asserting `portal:subject-1` discards either
- **THEN** both answer "not found" and both objects remain

### Requirement: A list MUST hide drafts unless asked

An object list or search SHALL leave out objects in status `draft` by default (decision 201), whoever asks and by whichever path: an administrator and an app's service listing with RBAC off get the same work list. The caller's own drafts SHALL stay in the list. Counts and facets SHALL follow the same lens as the rows. Reading one object by id is not a list and is unchanged (decision 182: generic by construction).

#### Scenario: A work list leaves drafts out
- **GIVEN** schema `case` with one active object and one draft owned by somebody else
- **WHEN** an app's service lists `case` with RBAC off, or an administrator lists it
- **THEN** the list, its total and its facets hold the active object only

#### Scenario: The owner still sees their own drafts
- **GIVEN** a draft owned by the signed-in caller
- **WHEN** the caller lists the schema without `_drafts`
- **THEN** their draft is in the list beside the objects that are not drafts

### Requirement: The `_drafts` parameter MUST choose which drafts a list shows

Following `_archived`: absent or false SHALL be the work list, `_drafts=true` drafts alone, `_drafts=any` drafts beside the rest, `_drafts=none` every draft left out including the caller's own (decision 216); an unrecognised value SHALL read as the work list. A filter on `@self[status]` without the parameter SHALL decide. Asking for drafts SHALL NOT widen what the read RBAC lets the caller reach.

#### Scenario: The filter shows them
- **WHEN** the list is asked with `_drafts=true`, with `_drafts=any`, or with `@self[status]=draft`
- **THEN** it answers drafts alone, drafts beside the rest, and the drafts the status filter names, each within what the caller may read

#### Scenario: A typo does not widen the list
- **WHEN** the list is asked with `_drafts=al`
- **THEN** it answers the work list without drafts

### Requirement: The form destination check MUST refuse from the first release

Form save, journey save and schema save SHALL refuse on a finding from the first release that ships the validator. There SHALL be no report-only mode (decision 181).

#### Scenario: A form with one finding is not saved
- **GIVEN** a form with one `required-unmapped` finding
- **WHEN** it is saved
- **THEN** the save is refused and the finding is returned
