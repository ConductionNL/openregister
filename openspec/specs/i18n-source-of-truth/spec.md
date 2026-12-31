---
status: done
---

# i18n-source-of-truth Specification

## Purpose
Tracks which language is the canonical source for each translatable property so derived translations can be flagged when the source changes. Schemas and individual objects declare a `sourceLanguage`, every projected translation row records it, and editing a source value automatically flips approved derived translations to `outdated`. Exposes source-language and out-of-date query filters, an opt-in `_translationMeta` render envelope, and an `X-Source-Language` response header for at-a-glance "is this the original?" detection.
## Requirements
### Requirement: Schemas MUST be able to declare a `sourceLanguage` per translatable property

Schemas MUST accept `sourceLanguage: <bcp47>` on any property where `translatable: true`. The validator MUST reject `sourceLanguage` on properties without `translatable: true`. If a translatable property omits `sourceLanguage`, OR MUST treat the register's `defaultLanguage` (first element of `Register.languages`, falling back to `nl`) as the source language for that property.

#### Scenario: Schema declares sourceLanguage on a translatable property
- GIVEN a schema body `{"properties": {"title": {"type": "string", "translatable": true, "sourceLanguage": "nl"}}}`
- WHEN the schema is saved
- THEN the persisted schema MUST retain `sourceLanguage: "nl"` on the `title` property
- @e2e exclude schema-definition validation with no screen of its own (the schema editor has no sourceLanguage field); PHPUnit PropertyValidatorHandlerTest::testSourceLanguageOnTranslatableProperty and ::testSourceLanguageWithRegionSuffix; an API check is Newman's job, Playwright tests the UI only

#### Scenario: Schema rejects sourceLanguage on a non-translatable property
- WHEN a schema body `{"properties": {"code": {"type": "string", "sourceLanguage": "nl"}}}` is POSTed
- THEN OR MUST return `400 Bad Request`
- AND the response body MUST include `error.invalidProperty: 'code'` and `error.reason: 'sourceLanguage requires translatable: true'`
- @e2e exclude schema-definition validation with no screen of its own; PHPUnit PropertyValidatorHandlerTest::testSourceLanguageRejectedOnNonTranslatableProperty (and the invalid-BCP47 and empty variants)

#### Scenario: Translatable property without sourceLanguage falls back to register default
- GIVEN a register with `defaultLanguage = "nl"`
- AND a schema with `{"title": {"translatable": true}}` (no `sourceLanguage`)
- WHEN an object is created with `title: {nl: "Hallo", en: "Hello"}`
- THEN the projected Translation rows MUST have `source_language = "nl"` for both rows
- @e2e exclude server-side resolution chain with no screen; PHPUnit TranslationProjectionServiceSourceLanguageTest::testRegisterDefaultFallback and ::testHardcodedNlFallback, plus SourceLanguageResolutionTableTest::testBothSidesResolveTheSameLanguage

### Requirement: Objects MAY override `sourceLanguage` per property via `_translationMeta`

Objects MAY include `_translationMeta.<property>.sourceLanguage = "<bcp47>"` in their body. When an object provides `_translationMeta`, the system SHALL honor a per-property `sourceLanguage` override, overriding the schema default for that single object's property. When absent, the schema/register fallback chain SHALL apply.

#### Scenario: Object overrides sourceLanguage for a single property
- GIVEN a schema declaring `title.sourceLanguage = "nl"`
- WHEN an object is POSTed with `{"title": {"nl": "x", "en": "y"}, "_translationMeta": {"title": {"sourceLanguage": "en"}}}`
- THEN the projected Translation rows MUST have `source_language = "en"`
- AND `_translationMeta.title.sourceLanguage = "en"` MUST be persisted on the object body
- @e2e exclude server-side resolution of _translationMeta with no screen (the record form does not edit _translationMeta); PHPUnit TranslationProjectionServiceSourceLanguageTest::testObjectLevelOverrideWins

### Requirement: The `openregister_translations` table MUST include a `source_language` column

The migration MUST add `source_language VARCHAR(16) NOT NULL DEFAULT ''` to `openregister_translations`. A back-fill MUST set every existing row's `source_language` to the register's `default_language` (or `'nl'` when missing). After back-fill, a follow-up migration MUST drop the default value so new rows are forced to set the column explicitly.

#### Scenario: Existing translation rows are back-filled
- GIVEN `openregister_translations` contains 100 rows from before this change, each with empty `source_language`
- AND every row's parent register has `default_language = "nl"`
- WHEN the migration runs
- THEN all 100 rows MUST have `source_language = "nl"` after the back-fill
- AND `php occ openregister:translations:backfill-source-language` re-run MUST be a no-op (returns "0 rows updated")
- @e2e exclude a migration back-fill with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\TranslationMapperGoldenTest::testMatchesGolden (the 'backfill per register' cases set each register's default language on its empty rows; seen red with the register defaults dropped; the occ re-run being a no-op is not asserted here)

### Requirement: `TranslationProjectionService` MUST populate `source_language` on every projected row

The projector MUST resolve `source_language` for each property using the lookup chain: `_translationMeta.<prop>.sourceLanguage` (object) → schema `properties.<prop>.sourceLanguage` → `Register.defaultLanguage` → `'nl'`. Every projected Translation row MUST have a non-empty `source_language` after the change ships.

#### Scenario: Projection respects the resolution chain
- GIVEN a register `defaultLanguage = "nl"`
- AND a schema with `title.sourceLanguage = "fr"`
- AND an object body `{"title": {"fr": "Bonjour", "en": "Hello"}, "_translationMeta": {"title": {"sourceLanguage": "en"}}}`
- WHEN `TranslationProjectionService::project()` runs
- THEN both projected rows for `title` MUST have `source_language = "en"` (object-level override wins)
- @e2e exclude server-side projection with no screen; PHPUnit TranslationProjectionServiceSourceLanguageTest::testObjectLevelOverrideWins and SourceLanguageResolutionTableTest::testBothSidesResolveTheSameLanguage

### Requirement: `TranslationStatusService` MUST flip derived rows to `outdated` on source-value change

The system MUST expose `TranslationStatusService::markDerivedTranslationsOutdated(string $objectUuid, string $property, string $sourceLanguage): int` that updates every Translation row WHERE `object_uuid = $objectUuid AND property = $property AND language != $sourceLanguage` AND `status IN ('approved', 'human_reviewed', 'machine_translated')` to `status = 'outdated'`. The method MUST return the count of rows updated. A row already in `outdated` or `draft` status MUST NOT be re-flipped.

#### Scenario: Source value change flips approved derived rows to outdated
- GIVEN an object with `title.sourceLanguage = "nl"` and an approved English translation
- WHEN `markDerivedTranslationsOutdated('obj-uuid', 'title', 'nl')` is called
- THEN the English translation row MUST have `status = "outdated"`
- AND the Dutch source row MUST be unchanged
- AND the method MUST return `1` (one row flipped)
- @e2e exclude service-level status flip with no screen (no UI shows translation row status); PHPUnit TranslationStatusServiceOutdatedTest::testFlipsDerivedRowsAndReturnsCount

#### Scenario: Already-outdated rows are not re-flipped
- GIVEN an English translation row already in `status = "outdated"`
- WHEN `markDerivedTranslationsOutdated('obj-uuid', 'title', 'nl')` is called
- THEN the row MUST remain `outdated`
- AND the method MUST NOT include this row in the returned count
- @e2e exclude service-level status flip with no screen; PHPUnit TranslationStatusServiceOutdatedTest::testFlipsDerivedRowsAndReturnsCount (the update is scoped to approved, human_reviewed and machine_translated) and TranslationValuesTest::testTheOutdatedStatusKeepsItsStoredValue

### Requirement: `SaveObject` MUST trigger the outdated flip on source-value change

When persisting an object update, `SaveObject` MUST detect changes to a translatable property's source-language value (compare old vs new for the resolved source language) and MUST call `markDerivedTranslationsOutdated($uuid, $property, $sourceLang)` for each such change. Edits to non-source-language values MUST NOT trigger the flip.

#### Scenario: Editing the Dutch source flips English translation to outdated
- GIVEN an object with `title = {"nl": "Hallo", "en": "Hello"}`, `sourceLanguage = "nl"`, English row `status = "approved"`
- WHEN the object is PATCHed with `title.nl = "Welkom"`
- THEN the English translation row MUST have `status = "outdated"` after persist
- AND a `TranslationStatusChanged` event MUST have been emitted
- @e2e exclude the outdated flag has no screen (no UI lists translation row status); PHPUnit SaveObject/OutdatedTranslationsTest::testFlagsOnlyASourceChange (source change flagged); an API PATCH check is Newman's job

#### Scenario: Editing the English translation does NOT flip status
- GIVEN the same starting state
- WHEN the object is PATCHed with `title.en = "Welcome"`
- THEN the English row MUST stay `status = "approved"` (or be the row being edited)
- AND no rows MUST have been flipped to outdated
- @e2e exclude the outdated flag has no screen; PHPUnit SaveObject/OutdatedTranslationsTest::testFlagsOnlyASourceChange (a non-source edit is not flagged)

### Requirement: `TranslationController` MUST expose source-language query filters

The translation search endpoint MUST accept three new query parameters: `?sourceLanguage=<bcp47>` (filter to rows whose source language matches), `?isOutOfDate=true` (filter to `status = "outdated"`), `?compareToSource=true` (return both source and translation values per matched row, side-by-side).

#### Scenario: Filter translations by source language
- GIVEN 5 Translation rows: 3 with `source_language = "nl"`, 2 with `source_language = "en"`
- WHEN `GET /api/translations/search?sourceLanguage=nl` is called
- THEN the response MUST contain exactly 3 rows
- AND every row's `source_language` MUST equal `"nl"`
- @e2e exclude query filter on GET /api/translations/search with no screen using it; PHPUnit TranslationControllerA24GoldenTest::testSearchPassesFiltersAndClampsTheLimit (sourceLanguage passed through); an API check is Newman's job, Playwright tests the UI only

#### Scenario: Filter translations to outdated only
- GIVEN 10 rows, 3 of which have `status = "outdated"`
- WHEN `GET /api/translations/search?isOutOfDate=true` is called
- THEN the response MUST contain exactly 3 rows
- AND every row's `status` MUST equal `"outdated"`
- @e2e exclude query filter on GET /api/translations/search with no screen using it; PHPUnit TranslationControllerA24GoldenTest::testSearchPassesFiltersAndClampsTheLimit (isOutOfDate parsing) and TranslationValuesTest::testAnOutOfDateSearchNarrowsToTheOutdatedStatus

#### Scenario: Compare to source returns side-by-side values
- GIVEN an object with `title.nl = "Welkom"` and `title.en = "Hello"` (out of date)
- WHEN `GET /api/translations/search?compareToSource=true&objectUuid=...` is called
- THEN each returned row MUST include both `value` (the row's value, e.g. "Hello") and `sourceValue` (the source-language value, e.g. "Welkom")
- @e2e exclude query option on GET /api/translations/search with no screen using it; PHPUnit TranslationControllerA24GoldenTest::testSearchComparesToSourceWhenAsked

### Requirement: `RenderObject` MUST attach `_meta.languageMeta` when `?_translationMeta=true` is passed

When the request includes `?_translationMeta=true`, `RenderObject` MUST add `_meta.languageMeta.<property>` to the response body for every translatable property that was rendered. The envelope MUST contain: `served` (the language actually returned), `sourceLanguage` (the canonical source for the property), `isSource` (boolean — true iff `served === sourceLanguage`), `status` (the translation row's status, or `"source"` for the source-language row).

#### Scenario: Render with translation metadata
- GIVEN an object with `title = {"nl": "Welkom", "en": "Hello"}`, `sourceLanguage = "nl"`
- WHEN `GET /api/objects/{r}/{s}/{id}?_lang=en&_translationMeta=true` is called
- THEN the response body MUST include `_meta.languageMeta.title = {served: "en", sourceLanguage: "nl", isSource: false, status: "approved"}`
- @e2e exclude a response-body envelope behind ?_translationMeta=true that no screen requests; PHPUnit RenderObjectLanguageMetaGoldenTest::testEnvelopePerPropertyWithSidecarStatus and RenderObjectLanguageMetaTest::testTruthyValuesAttachEnvelope

#### Scenario: Render without `_translationMeta` omits the envelope
- GIVEN the same object
- WHEN `GET /api/objects/{r}/{s}/{id}?_lang=en` is called (no `_translationMeta`)
- THEN the response body MUST NOT contain `_meta.languageMeta`
- @e2e exclude a response-body envelope no screen requests; PHPUnit RenderObjectLanguageMetaTest::testFalseyValuesSkipEnvelope

### Requirement: Responses MUST set `X-Source-Language` header

For any endpoint returning object content, OR MUST set the `X-Source-Language` response header to the canonical source language for the object's primary translatable property (or, when an object has multiple translatable properties with different source languages, the most common one across the object). The header is informational; clients use it for at-a-glance "is this the original?" detection.

#### Scenario: Single-source object exposes source language
- GIVEN an object whose translatable properties all declare `sourceLanguage = "nl"`
- WHEN any endpoint returning that object is called
- THEN the response MUST include header `X-Source-Language: nl`
- @e2e exclude {a response header with no screen of its own; asserted by phpunit:Middleware\LanguageMiddlewareBehaviourTest::testResponseCarriesLanguageFallbackAndSourceHeaders (an object read answers X-Source-Language with the object's source language) and newman:openregister-i18n-source-of-truth 'X-Source-Language response header present' (Newman API Test Suite green on main 51701139)}

#### Scenario: Mixed-source object exposes the dominant language
- GIVEN an object with 2 translatable properties: `title.sourceLanguage = "nl"`, `description.sourceLanguage = "nl"`, `notes.sourceLanguage = "en"`
- WHEN any endpoint returning that object is called
- THEN the response MUST include header `X-Source-Language: nl` (2 of 3)
- @e2e exclude a response header with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\TranslationMapperGoldenTest::testMatchesGolden (the dominant-source-language cases take the most-counted language; seen red with the count ordered ascending) and LanguageMiddlewareBehaviourTest::testResponseCarriesLanguageFallbackAndSourceHeaders (the header)
