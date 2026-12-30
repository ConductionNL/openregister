---
status: done
---

# skos-concept-registers Specification

## Purpose


OpenRegister ships canonical SKOS `conceptScheme` + `concept` schemas in a bundled `vocabulary` register, an idempotent URI-keyed SKOS/CSV importer, bundled TOOI Woo value-list seeds (17 informatiecategorieën + documenthandelingen), and a public concept-resolution API. Vocabularies are register data and are OpenRegister-owned (ADR-022); leaf apps (opencatalogi TOOI/DCAT, softwarecatalog GEMMA, decidesk ORI) consume this capability. Introduced by change `skos-concept-registers` (2026-07-23), driven by NL-SBB becoming mandatory for Federatief Datastelsel participants per 1 Jan 2026.

## Requirements

### Requirement: Canonical conceptScheme and concept schemas (SKOS-001)

OpenRegister MUST ship canonical `conceptScheme` and `concept` schemas in a
vocabulary register definition. `conceptScheme` MUST carry at minimum: `uri`
(unique, required), `title`, `publisher`, `version`, `source` (where the
scheme was imported from). `concept` MUST carry at minimum: `uri` (unique
within the register, required), `prefLabel` (multilingual object keyed by
BCP-47 language tag, `nl` required), `altLabel` (multilingual, optional),
`definition`, `notation`, `inScheme` (relation to a `conceptScheme` in the
canonical relation dialect), and `broader`/`narrower`/`related` relations to
sibling concepts. Every property MUST carry a human-friendly English `title`
and `description` (schema-property-titles gate). Reads MUST be public;
writes MUST be admin-gated.

#### Scenario: concept round-trips with hierarchy intact
@e2e exclude a storage rule (broader, narrower and inScheme of a concept resolve per the canonical relation dialect on object read) with no screen of its own

- GIVEN a scheme with concepts A (broader of B) and B,
- WHEN B is fetched via the objects API,
- THEN B's `broader` MUST resolve to A per the canonical relation dialect,
- AND A's `narrower` MUST list B,
- AND B's `inScheme` MUST resolve to the scheme object.


### Requirement: Idempotent SKOS import keyed on URI (SKOS-002)

The system MUST provide an import service that ingests a concept scheme from
a SKOS serialization (Turtle, RDF/XML or JSON-LD) or a CSV value-list and
upserts concepts **keyed on their URI**: re-importing the same source MUST
NOT create duplicates, MUST update changed labels/definitions in place, and
MUST report counts (created/updated/unchanged). Concepts present in the
register but absent from the re-imported source MUST be flagged (deprecated
marker), never hard-deleted, so leaf references cannot dangle.

#### Scenario: re-import is a no-op on unchanged source
@e2e exclude an import rule (a URI-keyed re-import of an unchanged source reports 0 created, 0 updated); no screen exists yet for vocabulary import

- GIVEN a scheme imported from a TOOI value list,
- WHEN the identical source is imported again,
- THEN the report MUST show 0 created, 0 updated,
- AND the concept count in the register MUST be unchanged.


#### Scenario: removed concept is deprecated, not deleted
@e2e exclude an import rule (a concept absent from the re-imported source is marked deprecated, not deleted, and still resolves by URI); no screen exists yet for vocabulary import

- GIVEN a scheme whose re-imported source no longer contains concept X,
- WHEN the import completes,
- THEN X MUST remain retrievable with a deprecated marker set,
- AND resolution of X by URI MUST still succeed.


### Requirement: Bundled TOOI seed vocabularies (SKOS-003)

OpenRegister MUST bundle the Woo-critical TOOI value lists
(informatiecategorieën, documentsoorten, and the overheidsorganisatie scheme
identifiers) as import fixtures and seed them into the vocabulary register on
install/repair, so a fresh instance can serve DiWoo/DCAT vocabulary lookups
without network access. Seeding MUST reuse the idempotent importer (SKOS-002)
and therefore MUST be safe to run repeatedly.

#### Scenario: fresh install serves the 17 informatiecategorieën
@e2e exclude a seed-data rule (the repair step seeds the 17 TOOI informatiecategorieën into the vocabulary register) with no screen of its own

- GIVEN a fresh install after the repair step ran,
- WHEN the informatiecategorie scheme's concepts are listed,
- THEN all 17 Woo informatiecategorieën MUST be present with TOOI URIs and
  Dutch prefLabels.


### Requirement: Concept resolution API (SKOS-004)

The system MUST expose public read endpoints to (a) resolve a single concept
by exact URI, (b) resolve by `(scheme, notation)` pair, and (c) list a
scheme's concepts with paginated label search (matching `prefLabel`/`altLabel`
in any language). Responses MUST use the standard objects envelope. Unknown
URIs MUST return HTTP 404 with the standard error shape, never an empty 200.

#### Scenario: resolve by URI
@e2e exclude an HTTP contract (GET /api/vocabulary/concept by exact TOOI URI returns prefLabel and inScheme) with no screen of its own

- GIVEN the seeded TOOI informatiecategorie scheme,
- WHEN a concept is requested by its exact TOOI URI,
- THEN the concept object MUST be returned with prefLabel and inScheme.


#### Scenario: label search within a scheme
@e2e exclude an HTTP contract (label search on GET /api/vocabulary/concepts in the paginated envelope) with no screen of its own

- GIVEN the seeded scheme,
- WHEN concepts are listed with a label query matching one concept's Dutch prefLabel,
- THEN exactly the matching concepts MUST be returned in the standard
  paginated envelope.


### Requirement: A concept carries its own fields and its own validity window (REQ-CLH-001)

A concept scheme MAY declare the shape of its concepts, and concepts SHALL
then be validated against that shape on import and on save. A concept MAY
carry `validFrom` and `validUntil`. Outside its window a concept SHALL NOT
be offered as an option and SHALL still resolve on read with its label, so
objects that already hold it stay readable. A write of an out-of-window
concept SHALL be refused with 422 naming the concept and the window. A
scheme MAY declare an exclusive group, and an object holding two concepts
of one group SHALL be refused.

#### Scenario: a retired value keeps working on old records

- **GIVEN** a concept whose `validUntil` has passed and an object saved with it last year
- **WHEN** the object is read and the property's options are read
- **THEN** the object still resolves the concept with its label
- **AND** the options do not offer it
- @e2e exclude a save-time guard and an options read with no screen of their own; asserted by phpunit:Service\Vocabulary\CodedValueGuardTest::testARetiredValueIsAbsentFromTheOptionsAndStillResolves

#### Scenario: a retired value cannot be written today

- **GIVEN** the same concept
- **WHEN** a new object is saved with it
- **THEN** the save fails with 422 naming the concept and its window
- @e2e exclude a save-time guard with no screen of its own; asserted by phpunit:Service\Vocabulary\CodedValueGuardTest::testARetiredValueCannotBeWrittenToday (422, the concept and its window) and ::testTheSameValueIsAcceptedInsideItsWindow

#### Scenario: a list item carries its own fields
@e2e exclude an import rule (a concept missing a field its scheme declares is reported invalid, naming the field); no screen exists yet for vocabulary import

- **GIVEN** a scheme declaring concepts with `bewaartermijn` and `grondslag`
- **WHEN** a concept is imported without `grondslag`
- **THEN** the import reports that concept as invalid, naming `grondslag`

#### Scenario: two concepts of one exclusive group are refused

- **GIVEN** a scheme with concepts `spoed` and `regulier` in one exclusive group
- **WHEN** an object is saved holding both
- **THEN** the save fails with 422 naming the group and both concepts
- @e2e exclude a save-time guard with no screen of its own; asserted by phpunit:Service\Vocabulary\CodedValueGuardTest::testTwoConceptsOfOneExclusiveGroupAreRefused (names the property and both concepts) and Service\Vocabulary\CodedValueRefusalsExclusiveGroupTest::testEachBranchMatchesTheGolden

### Requirement: A property uses the hierarchy, the context and the weights (REQ-CLH-002)

A coded property MAY declare a branch of the scheme as its source and MAY
require a leaf concept, and its options SHALL then be returned as a tree.
A filter on a branch SHALL match objects holding any narrower concept,
resolved at query time with a bounded depth. A coded property MAY bind its
option subset to the value of another property or to a declared context
key. A concept MAY carry a weight, and a multi-valued coded property MAY
declare a score rolled up from the weights of the concepts it holds,
evaluated by the calculation engine.

#### Scenario: filtering by a branch finds the leaves

- **GIVEN** a scheme where `vergunning` is broader of `kapvergunning` and objects holding the narrower concept
- **WHEN** the object list is filtered on the branch `vergunning`
- **THEN** the objects holding `kapvergunning` are returned

#### Scenario: one property serves two case types with different values

- **GIVEN** a property whose option subset is bound to the value of `zaaktype`
- **WHEN** the options are read for `zaaktype: bezwaar` and for `zaaktype: melding`
- **THEN** each read returns only its own subset
- @e2e exclude an options read with no screen of its own; asserted by phpunit:Service\Vocabulary\CodedValueGuardTest::testOnePropertyServesTwoCaseTypesWithDifferentValues

#### Scenario: a leaf rule refuses a broader value
@e2e exclude a validation rule (422 naming the concept when a leaf-only property is saved with a concept that has narrower concepts) with no screen of its own

- **GIVEN** a property declaring leaf concepts only
- **WHEN** an object is saved with a concept that has narrower concepts
- **THEN** the save fails with 422 naming the concept

#### Scenario: the weights roll up to a score
@e2e exclude a computation (a multi-valued coded property rolls its concept weights up into a score on object read) with no screen of its own

- **GIVEN** a multi-valued coded property with weights 3 and 5 on the concepts held, and a declared rolled-up score
- **WHEN** the object is read
- **THEN** the score reads 8

### Requirement: A code-list value is retired, never deleted out from under its records (REQ-CLH-006)

A concept the product itself defines SHALL NOT be deletable, and a concept
any object still holds SHALL NOT be deletable. Both refusals SHALL name the
validity window as the way to retire the value instead, and the second SHALL
name how many objects hold it. A concept nothing holds, and that the product
does not define, SHALL stay deletable.

#### Scenario: a system-defined value cannot be deleted

- **GIVEN** a concept marked as system-defined
- **WHEN** it is deleted through the objects API
- **THEN** the delete is refused and the message points at the validity window
- @e2e exclude the refusal is asserted below the objects API, with no screen of its own: phpunit:Service\Vocabulary\ConceptDeleteGuardTest::testASystemDefinedValueCannotBeDeleted (the guard flags it and its message points at the validity window)

#### Scenario: a value in use cannot be deleted, and the refusal names the count

- **GIVEN** a concept and objects holding it
- **WHEN** it is deleted through the objects API
- **THEN** the delete is refused naming how many objects hold it
- @e2e exclude the refusal is asserted below the objects API, with no screen of its own: phpunit:Service\Vocabulary\ConceptDeleteGuardTest::testAValueInUseIsCountedOnlyWhereItCouldBeHeld (the count) and Service\Vocabulary\ConceptDeleteGuardRefusalTest::testInUseMessageNamesWhereTheValueIsHeld (the message names the total)

#### Scenario: a value nothing holds stays deletable

- **GIVEN** a concept no object holds and the product does not define
- **WHEN** it is deleted
- **THEN** the delete succeeds
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Listener\ConceptDeleteGuardListenerDeletingTest::testAnUnheldValueIsDeletable

### Requirement: A coded property takes its allowed values from a concept scheme (REQ-MSR-003)

A schema property MAY name a concept scheme by its URI. The property's allowed values SHALL then be the concepts of that scheme, read from the vocabulary register at save time rather than copied into the schema. A create or update holding a value that is not a concept of the scheme SHALL be refused, naming the property and the scheme. Adding a concept to the scheme SHALL make it allowed on every property that names the scheme without a schema edit.

#### Scenario: A value from the scheme is accepted
- **GIVEN** a property `categorie` that names the scheme `https://identifier.overheid.nl/tooi/set/scw_woo_informatiecategorieen`
- **WHEN** a client saves a concept of that scheme in `categorie`
- **THEN** the save succeeds
- @e2e exclude {asserted by CodedValueValidationListenerTest; task 2.3}

#### Scenario: A value outside the scheme is refused
- **GIVEN** the same property
- **WHEN** a client saves `onbekend` in `categorie`
- **THEN** the save is refused and the message names `categorie` and the scheme
- @e2e exclude {asserted by CodedValueValidationListenerTest; task 2.3}

#### Scenario: A new concept is usable at once
- **GIVEN** an administrator adds a concept to the scheme
- **WHEN** a client saves that concept in `categorie`
- **THEN** the save succeeds without any change to the schema
- @e2e exclude {asserted by CodedValueValidationListenerTest; task 2.3}

### Requirement: A property can take its values from a concept scheme

A string or string-array property MAY declare `x-openregister-concepts`
with `scheme`, `store` (`uri` or `notation`) and `allowDeprecated`. Schema
save SHALL refuse it beside `enum`. On object save the value SHALL be a
concept of the scheme in the declared form, a deprecated concept SHALL be
refused unless allowed, and the error SHALL name the scheme.

#### Scenario: A URI outside the scheme is refused
@e2e exclude a validation rule (422 naming the property and the scheme when a URI outside the x-openregister-concepts scheme is saved) with no screen of its own

- **GIVEN** a property with `x-openregister-concepts: {scheme: "https://example.org/themes"}` and a save with a URI the scheme does not hold
- **WHEN** the object is saved
- **THEN** the response is 422 naming the property and the scheme

#### Scenario: a new concept is accepted without a schema save
@e2e exclude a validation rule (a concept added to the scheme is accepted on object save without a schema save) with no screen of its own

- **GIVEN** the same property and a concept added to the scheme a minute ago
- **WHEN** an object is saved with it
- **THEN** the save succeeds

### Requirement: Options and labels are served for the form and the reader

The schema read SHALL expose, for such a property, a bounded list of
options `{value, label, notation}` with labels in the negotiated language
and a count, and object reads SHALL carry the concept label under
`@self.labels.<property>` when `_extend` asks for it. Facets on the property
SHALL group by concept and show labels.

#### Scenario: a form renders a select without knowing SKOS
@e2e exclude an HTTP contract (schema read with Accept-Language: nl carries the property options with Dutch labels) with no screen of its own

- **GIVEN** a scheme of twelve concepts with Dutch and English labels
- **WHEN** the schema is read with `Accept-Language: nl`
- **THEN** the property carries twelve options with Dutch labels

### Requirement: A choice property must have a source of values

A property that offers a choice SHALL have a source for its values: a
non-empty `enum`, or an `x-openregister-concepts` declaration. A schema
save declaring a choice property with an empty `enum` and no scheme SHALL
fail with HTTP 422, naming the property, rather than creating a field that
can never be filled correctly.

#### Scenario: an empty choice is refused at schema save
@e2e exclude a validation rule (422 naming the property on schema save of a choice with an empty enum and no scheme); no screen exists yet for declaring an enum on a property

- **GIVEN** a property declared as a choice with an empty `enum` and no concept scheme
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the property

#### Scenario: a scheme is a valid source
@e2e exclude a validation rule with no screen of its own; asserted by phpunit:Service\Schemas\PropertyValidatorHandlerTest::testAConceptSchemeWithoutAnEnumIsAValidSource (a property naming a scheme in `x-openregister-concepts` with no `enum` passes the save-time property check)

- **GIVEN** the same property with `x-openregister-concepts` naming a scheme and no `enum`
- **WHEN** the schema is saved
- **THEN** the save succeeds
