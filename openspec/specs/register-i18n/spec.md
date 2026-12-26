---
status: done
---

# Register Internationalization

## Purpose

Implement multi-language content management for register objects so that translatable properties store per-language variants, APIs negotiate content language via Accept-Language headers, and the UI provides language-aware editing with completeness tracking. The system MUST support at minimum Dutch (NL, required) and English (EN, optional) to comply with Single Digital Gateway (SDG) Regulation (EU) 2018/1724 for cross-border EU service access, while the architecture MUST allow registers to configure any number of BCP 47 languages including RTL scripts. This spec covers data-level i18n for register object content -- it is distinct from the app UI string translations governed by `i18n-infrastructure`, `i18n-string-extraction`, `i18n-backend-messages`, and `i18n-dutch-translations` specs, which handle Nextcloud `IL10N` / `t()` / `$l->t()` for interface labels.

**Source**: Gap identified in cross-platform analysis; four competitors implement field-level i18n. SDG compliance requires English availability for cross-border services. ADR-005 mandates NL+EN as minimum languages for all Conduction apps.

## Requirements

### Requirement: Schema properties MUST support a translatable flag

Schema property definitions MUST accept a `translatable: true` attribute indicating the field supports multiple language versions. Properties without the flag (or with `translatable: false`) SHALL store a single value regardless of language context. The `translatable` attribute MUST be stored as part of the property definition in the schema's `properties` JSON and MUST be inspectable by `TranslationHandler::getTranslatableProperties()`.

#### Scenario: Define a translatable property


- **GIVEN** a schema `producten` with property `omschrijving` of type `string`
- **WHEN** the admin sets `translatable: true` on the `omschrijving` property definition
- **THEN** the schema's `properties` JSON SHALL contain `{"omschrijving": {"type": "string", "translatable": true}}`
- **AND** `TranslationHandler::getTranslatableProperties()` SHALL return `["omschrijving"]`
- @e2e exclude a backend schema-property rule with no screen of its own; asserted by phpunit:Service\Object\TranslatableFlagTest::testASinglePropertyMarkedTranslatableIsReturned (getTranslatableProperties returns [omschrijving])

#### Scenario: Non-translatable property remains unaffected


- **GIVEN** property `code` on schema `producten` with `translatable` not set (defaults to `false`)
- **WHEN** an object is created or rendered
- **THEN** the `code` property SHALL have a single value regardless of language
- **AND** `TranslationHandler` SHALL skip this property during normalization and resolution
- @e2e exclude a backend schema-property rule with no screen of its own; asserted by phpunit:Service\Object\TranslatableFlagTest::testAPlainPropertyIsLeftAloneOnRender (the plain code property keeps both language values while the translatable one resolves to a single value)

#### Scenario: Mark multiple properties as translatable


- **GIVEN** schema `producten` with properties `naam`, `omschrijving`, `categorie`, and `prijs`
- **WHEN** the admin marks `naam` and `omschrijving` as `translatable: true` but leaves `categorie` and `prijs` as non-translatable
- **THEN** `TranslationHandler::getTranslatableProperties()` SHALL return `["naam", "omschrijving"]`
- **AND** `categorie` and `prijs` SHALL behave as single-value properties
- @e2e exclude a backend schema-property rule with no screen of its own; asserted by phpunit:Service\Object\TranslatableFlagTest::testOnlyTheMarkedPropertiesAreReturned (naam and omschrijving returned, categorie and prijs left out) and testATruthyButNonBooleanFlagDoesNotCount

#### Scenario: Translatable flag on nested object properties


- **GIVEN** schema `producten` with a property `details` of type `object` containing sub-properties
- **WHEN** the admin marks `details` as `translatable: true`
- **THEN** the entire `details` object SHALL be stored per language as `{"nl": {...}, "en": {...}}`
- **AND** sub-properties SHALL NOT individually support the `translatable` flag (translation granularity is at the top-level property)
- @e2e exclude a backend schema-property rule with no screen of its own; asserted by phpunit:Service\Object\TranslatableFlagTest::testOnlyTheTopLevelPropertyCarriesTheFlag (only the top-level details is returned; a flag on a sub-property is ignored)

#### Scenario: Translatable flag in schema UI editor
- **GIVEN** the schema property editor in the OpenRegister admin UI
- **WHEN** the admin edits a string-type property
- **THEN** a toggle labeled `t('openregister', 'Translatable')` SHALL be visible
- **AND** toggling it SHALL set `translatable: true` in the property definition

### Requirement: Objects MUST store translations per translatable property as language-keyed JSON

Each translatable property MUST store its values as a JSON object keyed by BCP 47 language codes (e.g., `{"nl": "Paspoort aanvragen", "en": "Passport application"}`). This structure SHALL be stored within the existing `object` JSON column on the `ObjectEntity`, requiring no database schema changes. The `TranslationHandler::normalizeTranslationsForSave()` method SHALL wrap simple (non-array) values under the register's default language before persisting.

#### Scenario: Create object with multiple translations
- **GIVEN** schema `producten` with translatable property `omschrijving` and register configured with languages `["nl", "en"]`
- **WHEN** a user creates an object via `POST /api/objects/{register}/{schema}` with body `{"omschrijving": {"nl": "Aanvraag omgevingsvergunning", "en": "Environmental permit application"}}`
- **THEN** the stored object JSON SHALL contain `{"omschrijving": {"nl": "Aanvraag omgevingsvergunning", "en": "Environmental permit application"}}`
- @e2e exclude backend save normalisation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testCreateObjectWithMultipleTranslations

#### Scenario: Create object with only default language
- **GIVEN** a translatable property `omschrijving` and register default language `nl`
- **WHEN** a user creates an object with `{"omschrijving": "Paspoort aanvragen"}` (simple string value)
- **THEN** `TranslationHandler::normalizeTranslationsForSave()` SHALL wrap the value as `{"omschrijving": {"nl": "Paspoort aanvragen"}}`
- **AND** the object SHALL be created successfully
- @e2e exclude API save behaviour with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testCreateObjectWithOnlyDefaultLanguage

#### Scenario: Update a single language translation
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "en": "Passport application"}`
- **WHEN** a user sends `PUT /api/objects/{register}/{schema}/{id}` with `{"omschrijving": {"nl": "Paspoort aanvragen", "en": "Apply for passport"}}`
- **THEN** the English translation SHALL be updated to `"Apply for passport"`
- **AND** the Dutch translation SHALL remain `"Paspoort aanvragen"`
- @e2e exclude backend save normalisation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testUpdateASingleLanguageTranslation

#### Scenario: Default language value is required
- **GIVEN** a translatable property `omschrijving` and register default language `nl`
- **WHEN** a user creates an object with `{"omschrijving": {"en": "Passport application"}}` (missing Dutch)
- **THEN** `TranslationHandler::normalizeTranslationsForSave()` SHALL log a warning via `LoggerInterface`
- **AND** the object SHALL still be saved (non-blocking) but the missing default language SHALL be flagged
- @e2e exclude backend save normalisation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testDefaultLanguageValueIsRequired

#### Scenario: Non-translatable property ignores language keys
- **GIVEN** property `code` with `translatable: false`
- **WHEN** a user sends `{"code": {"nl": "ABC123"}}` in the request body
- **THEN** the value SHALL be stored as-is (treated as a regular object, not a translation map)
- **AND** `TranslationHandler` SHALL not modify this property
- @e2e exclude API save behaviour with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testNonTranslatablePropertyIgnoresLanguageKeys

### Requirement: The API MUST support language negotiation via Accept-Language header

API responses MUST return translatable property values in the language requested via the `Accept-Language` header (RFC 9110, Section 12.5.4). The `LanguageMiddleware` SHALL parse the header before any controller action and store the resolved language in the request-scoped `LanguageService`. The response SHALL include a `Content-Language` header indicating the served language. If the requested language is unavailable, the system SHALL follow the fallback chain and add an `X-Content-Language-Fallback: true` header.

#### Scenario: Request content in English
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "en": "Passport application"}`
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/{id}` with header `Accept-Language: en`
- **THEN** `LanguageMiddleware::beforeController()` SHALL parse the header and set `en` as the preferred language in `LanguageService`
- **AND** `TranslationHandler::resolveTranslationsForRender()` SHALL return `{"omschrijving": "Passport application"}`
- **AND** the response SHALL include header `Content-Language: en`
- @e2e exclude API content negotiation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testRequestContentInEnglish (rendered value, no fallback) and phpunit:Middleware\LanguageMiddlewareBehaviourTest::testNoFallbackAndNoKnownSourceAddNoExtraHeaders (Content-Language from the resolved language)

#### Scenario: Fallback to Dutch when translation missing
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen"}` (no English translation)
- **WHEN** the API receives a request with `Accept-Language: en`
- **THEN** the response SHALL return `{"omschrijving": "Paspoort aanvragen"}` (Dutch fallback)
- **AND** the response SHALL include headers `Content-Language: nl` and `X-Content-Language-Fallback: true`
- **AND** `LanguageService::isFallbackUsed()` SHALL return `true`
- @e2e exclude API content negotiation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testFallbackToDutchWhenTranslationMissing (Dutch value, isFallbackUsed) and phpunit:Middleware\LanguageMiddlewareBehaviourTest::testResponseCarriesLanguageFallbackAndSourceHeaders (Content-Language nl, X-Content-Language-Fallback true)

#### Scenario: Request all translations via query parameter
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "en": "Passport application"}`
- **WHEN** the API receives `GET /api/objects/{register}/{schema}/{id}?_translations=all`
- **THEN** `LanguageService::shouldReturnAllTranslations()` SHALL return `true`
- **AND** `TranslationHandler::resolveTranslationsForRender()` SHALL return the full language-keyed object: `{"omschrijving": {"nl": "Paspoort aanvragen", "en": "Passport application"}}`
- @e2e exclude API content negotiation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testRequestAllTranslationsViaQueryParameter

#### Scenario: Accept-Language with quality factors
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "de": "Reisepass beantragen"}`
- **WHEN** the API receives `Accept-Language: en-US,en;q=0.9,de;q=0.8,nl;q=0.7`
- **THEN** `LanguageService::parseAcceptLanguageHeader()` SHALL return `["en-US", "en", "de", "nl"]` sorted by quality
- **AND** `LanguageService::resolveLanguageForRegister()` SHALL match `de` (first available language in priority order)
- **AND** the response SHALL return `{"omschrijving": "Reisepass beantragen"}` with `Content-Language: de`
- @e2e exclude API content negotiation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testAcceptLanguageWithQualityFactors (parse order, de resolved and rendered) and phpunit:Middleware\LanguageMiddlewareBehaviourTest::testNoFallbackAndNoKnownSourceAddNoExtraHeaders (Content-Language de)

#### Scenario: List endpoint respects Accept-Language
- **GIVEN** multiple objects with translatable properties
- **WHEN** the API receives `GET /api/objects/{register}/{schema}` with `Accept-Language: en`
- **THEN** every object in the response array SHALL have its translatable properties resolved to English (or fallback)
- **AND** the `Content-Language` header SHALL reflect the primary language served
- @e2e exclude backend rendering with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testListEndpointRespectsAcceptLanguage

### Requirement: Fallback language chain MUST be configurable per register

Each register MUST define an ordered fallback chain for language resolution. When the requested language is unavailable for a property, the system SHALL try each language in the chain until a value is found. The default chain SHALL be: requested language, then register default language (`nl`), then first available translation. The register's `languages` array determines the available languages and the first element is the default.

#### Scenario: Configure register languages
- **GIVEN** register `producten` being created via `POST /api/registers`
- **WHEN** the admin sets `{"languages": ["nl", "en", "de"], ...}`
- **THEN** `Register::getLanguages()` SHALL return `["nl", "en", "de"]`
- **AND** `Register::getDefaultLanguage()` SHALL return `"nl"` (first element)
- **AND** only these three languages SHALL be available for translations in this register
- @e2e exclude register entity behaviour with no screen of its own; asserted by phpunit:Service\Object\RegisterLanguageScenarioTest::testConfigureRegisterLanguages

#### Scenario: Fallback chain resolution order
- **GIVEN** register with languages `["nl", "en", "de"]` and an object where property `naam` has `{"de": "Reisepass"}`
- **WHEN** a request arrives with `Accept-Language: en`
- **THEN** the system SHALL try `en` (not found), then `nl` (not found, register default), then `de` (found)
- **AND** the response SHALL return `"Reisepass"` with `X-Content-Language-Fallback: true`
- @e2e exclude API content negotiation with no screen of its own; asserted by phpunit:Service\Object\TranslationScenarioTest::testFallbackChainResolutionOrder and phpunit:Middleware\LanguageMiddlewareBehaviourTest::testResponseCarriesLanguageFallbackAndSourceHeaders (fallback header)

#### Scenario: Add a language to an existing register
- **GIVEN** register `producten` with languages `["nl", "en"]`
- **WHEN** the admin updates the register with `{"languages": ["nl", "en", "fr"]}`
- **THEN** French SHALL become available for translations
- **AND** existing objects SHALL NOT be modified (French values simply do not exist yet)

#### Scenario: Register with no languages configured falls back to Dutch
- **GIVEN** a register with `languages` set to `null` or `[]`
- **WHEN** `Register::getDefaultLanguage()` is called
- **THEN** it SHALL return `"nl"` as the hardcoded fallback
- **AND** all translatable properties SHALL be stored under `"nl"` by `TranslationHandler`
- @e2e exclude register entity behaviour with no screen of its own; asserted by phpunit:Service\Object\RegisterLanguageScenarioTest::testRegisterWithNoLanguagesConfiguredFallsBackToDutch

#### Scenario: Validate language codes
- **GIVEN** a register update request with `{"languages": ["nl", "invalid!!"]}`
- **WHEN** the system validates the language array
- **THEN** each language code MUST conform to BCP 47 / RFC 5646 pattern (`/^[a-z]{2,3}(-[a-zA-Z0-9]{2,8})*$/`)
- **AND** invalid codes SHALL be rejected with a `400 Bad Request` response
- @e2e exclude register update refusal with no screen of its own; asserted by phpunit:Controller\RegistersControllerTest::testUpdateRejectsInvalidLanguageCode, phpunit:Controller\RegistersControllerTest::testCreateRejectsInvalidLanguageCode and phpunit:Controller\Support\RegisterLanguageCodesTest

### Requirement: Nextcloud IL10N integration MUST translate app UI independently from object content

The app UI (labels, buttons, error messages, navigation) MUST use Nextcloud's `IL10N` / `@nextcloud/l10n` translation system per ADR-005. This is entirely separate from data-level i18n. UI strings follow the user's Nextcloud locale preference; object content follows the `Accept-Language` header or the language selected in the object editor.

#### Scenario: UI labels use IL10N
- **GIVEN** a PHP controller returning a success message
- **WHEN** the message is constructed
- **THEN** it SHALL use `$this->l10n->t('Object saved successfully')` (Nextcloud IL10N)
- **AND** the `l10n/nl.json` file SHALL contain `"Object saved successfully": "Object succesvol opgeslagen"`
- **AND** the UI label language depends on the Nextcloud user's locale, NOT the register's configured languages

#### Scenario: Schema property display names use IL10N
- **GIVEN** a schema with property `omschrijving` displayed in the object edit form
- **WHEN** the property label is rendered in the UI
- **THEN** the label SHALL use `t('openregister', 'Description')` for the UI label
- **AND** the property's data content SHALL follow the register's language configuration (separate concern)

#### Scenario: Admin UI for register language configuration
- **GIVEN** the register settings form in the admin panel
- **WHEN** the admin views the language configuration section
- **THEN** all UI labels (e.g., "Default language", "Available languages", "Add language") SHALL use `t()` and be available in NL and EN
- **AND** the language codes themselves (nl, en, de) SHALL be displayed with their native names (Nederlands, English, Deutsch)

#### Scenario: Error messages in API responses follow user locale
- **GIVEN** a Dutch-locale user performing an invalid operation via the UI
- **WHEN** the controller returns an error
- **THEN** the error message SHALL be in Dutch via `$this->l10n->t()`
- **AND** this is independent of the object's content language

### Requirement: The UI MUST provide a language-aware object editor with translation status

> **Update 2026-12-08:** `TranslationFieldEditor` IS mounted now: the record form
> (`ViewObject`) renders a translatable property as one labelled row per register
> language, in register order, with `dir`/`lang` per row. There is still no tab strip,
> no missing-translation badge and no side-by-side mode, so "tab" in the scenarios
> below reads as "language row"; tab order and the Dutch-UI scenario are asserted by
> `tests/e2e/ci/register-i18n-field-editor.spec.ts`. The note below is history.
>
> **NOT DELIVERED as of 2026-08-09 — the components exist but nothing mounts them.**
>
> `TranslationFieldEditor`, `TranslationCompletenessBadge` and `BulkTranslateDialog`
> each have **zero imports** outside their own `.spec.js`, and `TranslationStatusChip`
> is reachable only through `TranslationFieldEditor`, which is itself unmounted. The
> Pinia store and the REST surface underneath them are live and tested; what is
> missing is a host that renders them in the object edit form.
>
> None of the five scenarios below can currently be performed by a user: there are no
> language tabs, no missing-translation badge, and no side-by-side mode.
>
> This was recorded as complete in `openspec/changes/archive/2026-05-01-register-i18n/tasks.md`
> because the components were built. The boxes have been unticked. The sibling
> requirement "Admin UI MUST provide register language management" IS delivered —
> `RegisterLanguagesEditor` is mounted in `RegisterSideBar` — which is what makes the
> difference visible.
>
> The components are deliberately kept: they are the only implementation of this
> requirement, and deleting them would make this spec less true, not more.

The object edit form MUST display language tabs for translatable properties, allowing users to switch between languages. Non-translatable properties SHALL remain visible regardless of the selected language tab. The editor MUST indicate translation completeness per language.

#### Scenario: Edit translations via language tabs
- **GIVEN** an object with schema having translatable properties `naam` and `omschrijving`, and register languages `["nl", "en"]`
- **WHEN** the user opens the object edit form
- **THEN** language tabs labeled "NL" and "EN" SHALL be displayed above the translatable fields
- **AND** switching tabs SHALL show/edit the translation for that language
- **AND** non-translatable fields (e.g., `code`, `prijs`) SHALL remain visible and editable regardless of selected tab

#### Scenario: Indicate missing translations with badge
- **GIVEN** an object with Dutch content for all translatable properties but no English translations
- **WHEN** the user views the language tabs
- **THEN** the "EN" tab SHALL show a warning badge (e.g., orange dot or count indicator)
- **AND** hovering the badge SHALL show a tooltip: `t('openregister', '%n field needs translation', '%n fields need translation', count)`

#### Scenario: Side-by-side translation editing
- **GIVEN** an object with translatable property `omschrijving` and register languages `["nl", "en"]`
- **WHEN** the user activates "side-by-side" mode in the language editor
- **THEN** the Dutch value SHALL be displayed read-only on the left
- **AND** the English input field SHALL be displayed on the right for editing
- **AND** this layout SHALL help translators see the source text while entering translations

#### Scenario: Create object defaults to default language tab
- **GIVEN** a new object form for a schema with translatable properties and register default language `nl`
- **WHEN** the form loads
- **THEN** the `NL` tab SHALL be selected by default
- **AND** the user SHALL be able to fill in other language tabs before saving

#### Scenario: Language tab order matches register configuration
- **GIVEN** register languages configured as `["nl", "en", "de", "fr"]`
- **WHEN** the language tabs are rendered
- **THEN** they SHALL appear in the order: NL, EN, DE, FR
- **AND** the order SHALL match `Register::getLanguages()`

### Requirement: Translation workflow MUST support status tracking per property per language

Each translatable property per language MUST support a translation status to enable review workflows. Statuses SHALL be: `draft`, `needs_review`, `approved`, `outdated`. When the source (default language) text changes, all other language statuses SHALL automatically transition to `outdated`.

#### Scenario: New translation starts as draft


- **GIVEN** an object with translatable property `omschrijving` and a user adding an English translation
- **WHEN** the English value is saved for the first time
- **THEN** the translation status for `omschrijving.en` SHALL be set to `draft`
- @e2e exclude a backend save rule with no screen of its own; asserted by phpunit:Db\TranslationMapperGoldenTest::testMatchesGolden (the 'upsert new slot, defaults' case stores the new slot with status draft)

#### Scenario: Source text change marks translations as outdated


- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "en": "Passport application"}` and English status `approved`
- **WHEN** the Dutch (source) text is updated to `"Nieuw paspoort aanvragen"`
- **THEN** the English translation status SHALL automatically change to `outdated`
- **AND** the UI SHALL display a visual indicator on the English tab showing the translation needs updating
- @e2e exclude the status flip is a backend rule with no screen of its own, asserted by phpunit:Service\Object\SaveObject\OutdatedTranslationsTest::testFlagsOnlyASourceChange (a changed source value marks the derived translations) and phpunit:Db\TranslationMapperGoldenTest::testMatchesGolden (the 'markDerivedOutdated' case sets approved, human_reviewed and machine_translated rows of the other languages to outdated); the tab indicator is not asserted by these

#### Scenario: Mark translation as approved


- **GIVEN** a user with translation review permissions
- **WHEN** they review the English translation and click "Approve"
- **THEN** the translation status for `omschrijving.en` SHALL change to `approved`
- @e2e exclude a backend status rule with no screen of its own; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testSetStatusUpsertsExistingValueWithSessionTranslator (setStatus stores approved on the existing slot with the session user as translator)

#### Scenario: Filter objects by translation status


- **GIVEN** a register with 100 objects with translatable properties
- **WHEN** a user filters the object list by `_translationStatus=outdated&_translationLanguage=en`
- **THEN** only objects with at least one English property marked `outdated` SHALL be returned

#### Scenario: Translation status stored in object metadata
- **GIVEN** an object with translatable properties
- **WHEN** the object is persisted
- **THEN** translation statuses SHALL be stored in the object JSON under a `_translationMeta` key: `{"_translationMeta": {"omschrijving": {"en": {"status": "approved", "updatedAt": "2026-03-19T10:00:00Z"}}}}`
- **AND** the `_translationMeta` key SHALL NOT appear in regular API responses unless `_translations=all` is requested

### Requirement: Bulk translation operations MUST be supported

The system MUST support translating multiple objects or multiple properties in a single operation, enabling efficient batch workflows for translators.

#### Scenario: Bulk update translations for a language
- **GIVEN** 50 objects in schema `producten` with translatable property `naam`
- **WHEN** a user sends `PATCH /api/objects/{register}/{schema}/bulk` with `{"_bulkLanguage": "en", "objects": [{"id": "uuid-1", "naam": "Widget A"}, {"id": "uuid-2", "naam": "Widget B"}]}`
- **THEN** the system SHALL update only the English translation of `naam` for each specified object
- **AND** existing Dutch values SHALL remain unchanged

#### Scenario: Bulk export untranslated objects
- **GIVEN** a register with 200 objects, 50 of which lack English translations
- **WHEN** a user requests `GET /api/objects/{register}/{schema}?_translationStatus=missing&_translationLanguage=en&_format=csv`
- **THEN** the response SHALL contain only the 50 objects missing English translations
- **AND** the CSV SHALL include columns for both Dutch source text and empty English columns for each translatable property

#### Scenario: Bulk mark translations as approved
- **GIVEN** 20 objects with English translations in `needs_review` status
- **WHEN** a user sends `PATCH /api/objects/{register}/{schema}/bulk` with `{"_bulkAction": "approveTranslations", "language": "en", "ids": ["uuid-1", "uuid-2", ...]}`
- **THEN** all 20 objects SHALL have their English translation statuses set to `approved`

### Requirement: Import and export MUST preserve translations

Data import and export operations (CSV, Excel, JSON, XML) MUST handle translatable properties correctly, preserving language variants. This cross-references the `data-import-export` spec.

#### Scenario: JSON export includes all translations
- **GIVEN** an object with `omschrijving`: `{"nl": "Paspoort aanvragen", "en": "Passport application"}`
- **WHEN** the user exports to JSON format
- **THEN** the exported JSON SHALL preserve the language-keyed structure: `{"omschrijving": {"nl": "Paspoort aanvragen", "en": "Passport application"}}`

#### Scenario: CSV export flattens translations to columns
- **GIVEN** an object with translatable property `omschrijving` and register languages `["nl", "en"]`
- **WHEN** the user exports to CSV format
- **THEN** the CSV SHALL contain separate columns: `omschrijving_nl`, `omschrijving_en`
- **AND** each column SHALL contain the respective language's value
- @e2e exclude engine behaviour with no screen of its own (CSV codec); asserted by tests/Unit/Service/Translation/TranslationCsvCodecGoldenTest.php::testCsvExportFlattensTranslationsToColumns (phpunit)

#### Scenario: JSON import with translations
- **GIVEN** a JSON file containing `[{"omschrijving": {"nl": "Paspoort aanvragen", "en": "Passport application"}}]`
- **WHEN** the user imports this file into a schema with `omschrijving` marked as `translatable: true`
- **THEN** the system SHALL store both language variants correctly
- **AND** `TranslationHandler::normalizeTranslationsForSave()` SHALL validate the language keys against the register's configured languages

#### Scenario: CSV import with language columns
- **GIVEN** a CSV file with columns `naam_nl`, `naam_en`, `code`
- **WHEN** the user imports this file into a schema where `naam` is translatable
- **THEN** the importer SHALL detect the `_nl` and `_en` suffixes and construct the language-keyed object `{"naam": {"nl": "...", "en": "..."}}`
- **AND** `code` (non-translatable) SHALL be imported as a simple value
- @e2e exclude engine behaviour with no screen of its own (CSV codec); asserted by tests/Unit/Service/Translation/TranslationCsvCodecGoldenTest.php::testCsvImportWithLanguageColumns (phpunit)

#### Scenario: Export in single language
- **GIVEN** an export request with header `Accept-Language: en`
- **WHEN** the user exports to CSV without `_translations=all`
- **THEN** the CSV SHALL contain a single `omschrijving` column with the English value (or Dutch fallback)
- **AND** the export behavior SHALL be consistent with the API language negotiation

### Requirement: Search MUST support cross-language and language-specific queries

Full-text search MUST be able to search across all language variants of translatable properties, or within a specific language. The search index MUST use language-appropriate analyzers (stemmers, tokenizers) per language.

#### Scenario: Search across all languages (default)
- **GIVEN** objects with `omschrijving.nl` = `"omgevingsvergunning"` and `omschrijving.en` = `"environmental permit"`
- **WHEN** the user searches for `"permit"` without specifying a language filter
- **THEN** the search SHALL match the English translation
- **AND** the search SHALL also match if the user searches for `"omgevingsvergunning"`

#### Scenario: Search in specific language
- **GIVEN** objects with Dutch and English descriptions
- **WHEN** the user searches with query `vergunning` and parameter `_searchLanguage=nl`
- **THEN** only Dutch content SHALL be searched
- **AND** Dutch stemming/analysis MUST be applied (e.g., `vergunning` matches `vergunningen`)

#### Scenario: Search results include language metadata
- **GIVEN** a search query that matches an English translation
- **WHEN** the results are returned
- **THEN** each result SHALL indicate which language(s) matched
- **AND** the matched snippet SHALL be from the matching language

#### Scenario: Magic table indexing for translatable properties
- **GIVEN** a schema with translatable property `naam` and register default language `nl`
- **WHEN** the magic table column for `naam` is populated by `SchemaMapper`
- **THEN** the indexed column value SHALL contain the default language value for sorting and filtering
- **AND** a supplementary index entry SHALL be created for each additional language to support cross-language search

#### Scenario: Faceting on translatable properties
- **GIVEN** a faceted search request on translatable property `categorie` with register languages `["nl", "en"]`
- **WHEN** facet values are aggregated
- **THEN** facets SHALL use the language matching the `Accept-Language` header
- **AND** facet counts SHALL aggregate across all language variants (a single object with `categorie.nl` and `categorie.en` counts once)

### Requirement: RTL language support MUST be handled in the UI

> **Update 2026-12-08:** delivered for the record form: `TranslationFieldEditor` is
> mounted there and sets `dir="rtl"` on ar/he/fa/ur rows (asserted by
> `tests/e2e/ci/register-i18n-field-editor.spec.ts`). Side-by-side mode still does not
> exist. The note below is history.
>
> **NOT DELIVERED as of 2026-08-09.** The `RTL_LANGUAGES` set and `isRtlLanguage()`
> helper are live in the translations store, but the only thing that applies `dir="rtl"`
> is `TranslationFieldEditor.dirFor()`, and that component is never mounted — see the
> note under "The UI MUST provide a language-aware object editor with translation
> status" above. No RTL text is rendered anywhere in the UI today.

When a register includes RTL (right-to-left) languages such as Arabic (`ar`) or Hebrew (`he`), the UI MUST render those language tabs and input fields with appropriate text direction.

#### Scenario: Arabic language tab renders RTL
- **GIVEN** register languages `["nl", "ar"]` and a translatable property `omschrijving`
- **WHEN** the user switches to the "AR" language tab
- **THEN** the text input field SHALL have `dir="rtl"` and `lang="ar"` attributes
- **AND** the text SHALL be right-aligned

#### Scenario: Mixed LTR/RTL in side-by-side mode
- **GIVEN** side-by-side translation mode with Dutch (LTR) on the left and Arabic (RTL) on the right
- **WHEN** both panels are displayed
- **THEN** the Dutch panel SHALL render LTR and the Arabic panel SHALL render RTL
- **AND** each panel SHALL correctly handle its text direction independently

#### Scenario: RTL detection based on language code
- **GIVEN** a register with various language codes
- **WHEN** the UI renders language tabs
- **THEN** the system SHALL detect RTL languages from a known list (ar, he, fa, ur, etc.)
- **AND** apply `dir="rtl"` automatically without manual configuration
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/i18n/TranslationFieldEditor.mounted.spec.js 'renders one labelled input per language with its direction' (nl, ar, en give ltr, rtl, ltr with no direction configured) and src/store/modules/translations.spec.js 'returns true for known RTL languages' (ar, he, fa, ur)}

### Requirement: Translation completeness tracking MUST be available per object and per register

The system MUST track and expose translation completeness metrics at both the object level and the register level, enabling administrators to monitor translation progress.

#### Scenario: Object-level translation completeness


- **GIVEN** an object with 4 translatable properties and register languages `["nl", "en", "de"]`
- **AND** all 4 properties have Dutch values, 3 have English values, and 1 has a German value
- **WHEN** the object completeness is calculated
- **THEN** the completeness SHALL be: `{"nl": 100, "en": 75, "de": 25}` (percentages)
- @e2e exclude completeness is computed by the service, no screen of its own; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testObjectCompletenessIsAShareOfTheTranslatablePropertiesPerLanguage

#### Scenario: Register-level translation dashboard
- **GIVEN** register `producten` with 100 objects, each with 3 translatable properties, and languages `["nl", "en"]`
- **WHEN** the admin views the register translation dashboard
- **THEN** the dashboard SHALL show aggregate completeness: e.g., "EN: 240/300 fields translated (80%)"
- **AND** the dashboard SHALL list the objects with the most missing translations first

#### Scenario: Translation completeness in object list view
- **GIVEN** the object list view in the admin UI
- **WHEN** the admin enables the "Translation status" column
- **THEN** each row SHALL show translation completeness indicators (e.g., color-coded badges per language)
- **AND** the list SHALL be sortable by translation completeness

#### Scenario: API endpoint for translation statistics


- **GIVEN** register `producten` with schema `producten`
- **WHEN** the admin calls `GET /api/registers/{id}/translation-stats`
- **THEN** the response SHALL include `{"languages": {"nl": {"total": 300, "translated": 300, "percentage": 100}, "en": {"total": 300, "translated": 240, "percentage": 80}}}`

#### Scenario: Completeness excludes non-translatable properties


- **GIVEN** a schema with 5 properties, 3 of which are translatable
- **WHEN** completeness is calculated
- **THEN** only the 3 translatable properties SHALL be counted in the metric
- **AND** non-translatable properties SHALL be ignored
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testCompletenessCountsOnlyTheTranslatableProperties

### Requirement: Content-Language vs UI language MUST be clearly distinguished

The system MUST maintain a clear separation between the user's Nextcloud interface language (controlled by Nextcloud user settings and `IL10N`) and the object content language (controlled by `Accept-Language` header and register configuration). These two language contexts MUST NOT interfere with each other.

#### Scenario: Dutch user editing English content
- **GIVEN** a Nextcloud user with locale set to `nl` (Dutch UI)
- **WHEN** the user edits an object and selects the "EN" language tab for content
- **THEN** all UI labels (buttons, form labels, navigation) SHALL remain in Dutch
- **AND** the object content fields SHALL accept and display English text
- **AND** the "Save" button text SHALL be `"Opslaan"` (Dutch UI) regardless of the content language

#### Scenario: API response separates concerns
- **GIVEN** a request with `Accept-Language: en` from a user with Nextcloud locale `nl`
- **WHEN** the API returns an object with a validation error
- **THEN** the object's translatable properties SHALL be resolved to English (content language)
- **AND** the error message SHALL be in Dutch (UI language via IL10N and user locale)

#### Scenario: Language selection persists per-session
- **GIVEN** a user editing objects in the "EN" content language tab
- **WHEN** the user navigates to a different object in the same register
- **THEN** the "EN" tab SHALL remain selected (content language preference persists in the session)
- **AND** the Nextcloud UI language SHALL remain unchanged

### Requirement: Admin UI MUST provide register language management

The register settings page MUST include a language configuration section where administrators can add, remove, and reorder languages for a register.

#### Scenario: Add a language to a register
- **GIVEN** the register settings page for register `producten` with current languages `["nl", "en"]`
- **WHEN** the admin clicks "Add language" and selects "Deutsch (de)"
- **THEN** the register's languages SHALL update to `["nl", "en", "de"]`
- **AND** existing objects SHALL NOT be modified

#### Scenario: Remove a language from a register
- **GIVEN** register `producten` with languages `["nl", "en", "de"]` and 50 objects with German translations
- **WHEN** the admin removes "de" from the language list
- **THEN** the register's languages SHALL update to `["nl", "en"]`
- **AND** existing German translations in objects SHALL be preserved in storage (soft removal)
- **AND** a confirmation dialog SHALL warn: `t('openregister', 'Removing a language does not delete existing translations. They will be hidden but preserved.')`

#### Scenario: Cannot remove the default language
- **GIVEN** register `producten` with languages `["nl", "en"]` where `nl` is the default (first in list)
- **WHEN** the admin attempts to remove `nl`
- **THEN** the action SHALL be blocked with message: `t('openregister', 'The default language cannot be removed. Change the default language first.')`
- @e2e exclude {a component contract below the screen; asserted by jest:src/components/i18n/RegisterLanguagesEditor.spec.js 'refuses to remove the default language and says why' (nothing emitted, the message shown)}

#### Scenario: Reorder languages to change default
- **GIVEN** register `producten` with languages `["nl", "en"]`
- **WHEN** the admin reorders to `["en", "nl"]`
- **THEN** `Register::getDefaultLanguage()` SHALL now return `"en"`
- **AND** new objects created without explicit language keys SHALL have their simple values stored under `"en"`
- @e2e exclude register entity behaviour with no screen of its own; asserted by phpunit:Service\Object\RegisterLanguageScenarioTest::testReorderingTheLanguagesChangesTheDefault (default becomes en, simple value stored under en)

#### Scenario: Language selector shows native names
- **GIVEN** the language configuration UI
- **WHEN** the admin browses available languages
- **THEN** each language SHALL be displayed with its native name and code: "Nederlands (nl)", "English (en)", "Deutsch (de)", "Francais (fr)"
- **AND** the list SHALL include all ISO 639-1 languages

### Requirement: GraphQL API MUST support language negotiation

The GraphQL endpoint MUST support the same language negotiation as the REST API, using either the `Accept-Language` header or a `language` query argument on translatable fields.

#### Scenario: GraphQL query with Accept-Language header
- **GIVEN** a GraphQL query `{ objects(register: "producten", schema: "producten") { naam omschrijving } }`
- **WHEN** the request includes `Accept-Language: en`
- **THEN** `naam` and `omschrijving` SHALL be resolved to their English values (or fallback)

#### Scenario: GraphQL field-level language argument
- **GIVEN** a GraphQL query `{ objects(register: "producten", schema: "producten") { naam(language: "en") omschrijving(language: "nl") } }`
- **WHEN** the query is executed
- **THEN** `naam` SHALL be resolved to English and `omschrijving` SHALL be resolved to Dutch
- **AND** field-level language arguments SHALL override the `Accept-Language` header

#### Scenario: GraphQL all translations query
- **GIVEN** a GraphQL query `{ objects(register: "producten", schema: "producten") { naam(translations: ALL) } }`
- **WHEN** the query is executed
- **THEN** `naam` SHALL return the full language-keyed object: `{"nl": "...", "en": "..."}`

### Requirement: Translations MUST interact correctly with $ref properties and relations

Properties that use `$ref` to reference other objects SHALL NOT be translatable themselves (the reference ID is language-independent). However, when a referenced object is resolved inline, its translatable properties SHALL be resolved according to the current language context.

#### Scenario: Reference property is language-independent
- **GIVEN** property `eigenaar` with `$ref: "#/schemas/personen"` on schema `producten`
- **WHEN** the admin attempts to mark `eigenaar` as `translatable: true`
- **THEN** the system SHALL reject this with an error: `t('openregister', 'Reference properties cannot be translatable')`

#### Scenario: Resolved reference inherits language context
- **GIVEN** an object in schema `producten` referencing a `personen` object with translatable property `naam`
- **WHEN** the `producten` object is rendered with `_extend[]=eigenaar` and `Accept-Language: en`
- **THEN** the resolved `personen` object's `naam` SHALL be in English (or fallback)
- **AND** the language resolution SHALL apply recursively to all extended references

#### Scenario: Reference list with mixed translation completeness
- **GIVEN** a `producten` object referencing 3 `categorie` objects, 2 with English translations and 1 without
- **WHEN** the list is rendered with `Accept-Language: en`
- **THEN** the 2 translated categories SHALL show English names
- **AND** the 1 untranslated category SHALL show the Dutch fallback name

### Requirement: The translations sidecar MUST expose a REST surface for search, per-object retrieval, status promotion, and bulk machine-translation

`TranslationController` MUST provide the HTTP surface over the translation sidecar (the `register-i18n` storage layer covers the data model; this requirement covers the API).

- `search` MUST accept optional `query` (full-text), `language`, `status`, `objectUuid`, and `limit` (clamped to 1..1000, default 100), delegate to `TranslationStatusService::search()`, and return `{results, count}`.
- `showByObject` MUST return every translation slot for one object via `TranslationMapper::findByObject($uuid)`, plus a `completeness` block computed against the schema's translatable-property total when a `schema` ref (id/uuid/slug) is supplied and resolvable; the response MUST be `{translations, completeness}`. An unresolvable or absent schema MUST yield an empty `completeness` (non-fatal).
- `setStatus` MUST promote / change the workflow status of one `(uuid, property, language)` slot via `TranslationStatusService::setStatus()`, returning HTTP 400 when `status` is missing or when the service throws `InvalidArgumentException`, otherwise the updated row.
- `bulkTranslate` MUST require `from` and `to` language codes (HTTP 400 otherwise), load the object by uuid (HTTP 404 when not found), delegate to `BulkTranslationService::translateObject()` with the optional `properties` whitelist, and return `{uuid, from, to, translated, skipped}`.

#### Scenario: Search clamps the limit
- **GIVEN** a `search` request with `limit=99999`
- **WHEN** the controller builds the query
- **THEN** the effective limit MUST be clamped to 1000 before calling `TranslationStatusService::search()`
- **AND** the response MUST be `{results, count}`
- @e2e exclude an API with no screen of its own; asserted by phpunit:Controller\TranslationControllerA24GoldenTest::testSearchPassesFiltersAndClampsTheLimit

#### Scenario: Per-object slots with completeness
- **GIVEN** an object with translation slots and a resolvable `schema` ref
- **WHEN** `showByObject` is called with that `schema`
- **THEN** the response MUST include `translations` (serialized slots) and a non-empty `completeness` block
- **AND** when `schema` is omitted or unresolvable, `completeness` MUST be empty and the call MUST still succeed
- @e2e exclude an API with no screen of its own; asserted by phpunit:Controller\TranslationControllerA24GoldenTest::testShowByObject

#### Scenario: Status promotion validates input
- **GIVEN** a `setStatus` request with no `status`
- **THEN** the response MUST be HTTP 400 with `{error: "status is required"}`
- **AND** an `InvalidArgumentException` from the service MUST also map to HTTP 400 with the exception message
- @e2e exclude an API with no screen of its own; asserted by phpunit:Controller\TranslationControllerA24GoldenTest::testSetStatus

#### Scenario: Bulk translate requires from and to and an existing object
- **GIVEN** a `bulkTranslate` request missing `from` or `to`
- **THEN** the response MUST be HTTP 400 with `{error: "from and to are required"}`
- **AND** a request for a non-existent object uuid MUST return HTTP 404 with `{error: "object not found", uuid}`
- **AND** a valid request MUST return `{uuid, from, to, translated, skipped}`
- @e2e exclude an API with no screen of its own; asserted by phpunit:Controller\TranslationControllerA24GoldenTest::testBulkTranslate

### Requirement: The system MUST project translatable content into the sidecar on object lifecycle events @e2e exclude backend lifecycle projection (create/update/transition/delete listeners) — covered by PHPUnit

The system MUST keep the `openregister_translations` sidecar in sync with translatable object content by reacting to object lifecycle events. `TranslationProjectionListener` MUST subscribe to `ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`, and `ObjectTransitionedEvent`. On create, update, and transition it MUST project the object's translatable content into the sidecar via `TranslationProjectionService::project($object)`; on delete it MUST remove the object's sidecar rows via `TranslationProjectionService::purge($object)`.

#### Scenario: Project on object creation
- **GIVEN** an `ObjectCreatedEvent` carrying an `ObjectEntity`
- **WHEN** `TranslationProjectionListener::handle()` processes it
- **THEN** it MUST call `TranslationProjectionService::project($object)`
- @e2e exclude a lifecycle listener with no screen of its own (inline path; with deferral on TranslationProjectionJob makes the same call); asserted by phpunit:Listener\TranslationProjectionListenerTest::testACreatedObjectIsProjected

#### Scenario: Re-project on update using the new object state
- **GIVEN** an `ObjectUpdatedEvent`
- **WHEN** `handle()` processes it
- **THEN** it MUST read the new state via `getNewObject()`
- **AND** call `TranslationProjectionService::project($object)`
- @e2e exclude a lifecycle listener with no screen of its own; asserted by phpunit:Listener\TranslationProjectionListenerTest::testAnUpdateProjectsTheNewStateNotTheOld

#### Scenario: Re-project on transition
- **GIVEN** an `ObjectTransitionedEvent` carrying an `ObjectEntity`
- **WHEN** `handle()` processes it
- **THEN** it MUST call `TranslationProjectionService::project($object)`
- @e2e exclude a lifecycle listener with no screen of its own; asserted by phpunit:Listener\TranslationProjectionListenerTest::testATransitionReProjectsTheObject

#### Scenario: Purge on deletion
- **GIVEN** an `ObjectDeletedEvent` carrying an `ObjectEntity`
- **WHEN** `handle()` processes it
- **THEN** it MUST call `TranslationProjectionService::purge($object)` to remove the object's sidecar translation rows
- @e2e exclude a lifecycle listener with no screen of its own; asserted by phpunit:Listener\TranslationProjectionListenerTest::testDeleteEventPurgesInline

#### Scenario: Non-ObjectEntity payload is ignored
- **GIVEN** a lifecycle event whose payload is not an `ObjectEntity`
- **WHEN** `handle()` processes it
- **THEN** neither `project()` nor `purge()` MUST be called (the `instanceof ObjectEntity` guard short-circuits)
- @e2e exclude a lifecycle listener with no screen of its own; asserted by phpunit:Listener\TranslationProjectionListenerTest::testAnotherEventNeitherProjectsNorPurges

#### Notes
- The projection sidecar (`openregister_translations`) and `TranslationProjectionService` are introduced by the in-flight `i18n-source-of-truth` / `i18n-api-language-negotiation` changes; this listener is the reactive write-side that those changes rely on.

### Requirement: A translation sidecar MUST be projected from the authoritative object JSONB

The authoritative store for translatable property values MUST remain the language-keyed JSONB on the object. The system MUST maintain a derived `openregister_translations` sidecar — one row per `(object uuid, property, language)` — kept in sync by `TranslationProjectionService`, optimized for per-language search, completeness queries, and workflow status tracking. The projection MUST NOT become a second source of truth.

#### Scenario: Project translatable properties into the sidecar

- **GIVEN** an object with a translatable property `omschrijving` holding `{"nl": "Paspoort", "en": "Passport"}`
- **WHEN** `TranslationProjectionService::project()` runs (on object create or update)
- **THEN** it MUST upsert one sidecar row per non-empty language value via `TranslationMapper::upsert()`
- **AND** the upsert MUST pass `status: null` so the mapper preserves an existing status or defaults a new slot to `draft`
- **AND** the translator MUST be set from the active session UID when available
- @e2e exclude covered by tests/Unit/Service/TranslationProjectionGoldenTest.php::testProjectionMatchesGolden (data set "language keyed") (phpunit)

#### Scenario: Legacy single-language value is credited to the default language

- **GIVEN** a translatable property whose value is a plain string (legacy, not language-keyed)
- **WHEN** the projection runs
- **THEN** the value MUST be projected under the register default language `nl`
- @e2e exclude covered by tests/Unit/Service/TranslationProjectionGoldenTest.php::testProjectionMatchesGolden (data sets "legacy string uses register default", "register lookup fails falls back to nl") (phpunit)

#### Scenario: Stale rows are removed when a value disappears

- **GIVEN** an object that previously had an `en` translation now removed from its JSONB
- **WHEN** the projection runs
- **THEN** any sidecar row whose `(property, language)` no longer has a desired value MUST be deleted (best-effort)
- **AND** when the schema declares no translatable properties, any pre-existing rows for properties no longer translatable MUST be deleted
- @e2e exclude covered by tests/Unit/Service/TranslationProjectionGoldenTest.php::testProjectionMatchesGolden (data sets "stale rows deleted, kept rows kept", "no translatable properties purges stale rows") (phpunit)

#### Scenario: Object with no uuid or unresolvable schema is skipped

- **GIVEN** an object with a null/empty uuid, or whose schema reference cannot be resolved
- **WHEN** the projection runs
- **THEN** it MUST return without writing, and any thrown error MUST be caught and logged as a warning rather than propagated
- @e2e exclude covered by tests/Unit/Service/TranslationProjectionGoldenTest.php::testProjectionMatchesGolden (data sets "no uuid", "no schema ref", "schema not found") (phpunit)

#### Scenario: Purge drops every translation row for an object

- **GIVEN** an object being deleted
- **WHEN** `TranslationProjectionService::purge()` is called
- **THEN** it MUST delete all sidecar rows for the object uuid via `TranslationMapper::deleteByObject()`
- **AND** a failure MUST be caught and logged as a warning, never blocking the deletion
- @e2e exclude covered by tests/Unit/Service/TranslationProjectionServicePurgeTest.php::testPurgeDeletesTheObjectsRows and ::testPurgeFailureIsLoggedNotThrown (phpunit)

### Requirement: Translation workflow status and completeness MUST be queryable through the sidecar

`TranslationStatusService` MUST expose the public API over the translation sidecar: promoting a slot's workflow status, computing per-object completeness, searching translation rows, and discovering objects that lack a given language.

#### Scenario: Promote a translation slot's status

- **GIVEN** an existing translation slot for `(object, property, language)`
- **WHEN** `setStatus()` is called with a status in `Translation::ALL_STATUSES`
- **THEN** the slot's status MUST be updated via `TranslationMapper::upsert()`, preserving the existing value and attributing the active session UID as translator
- @e2e exclude a service operation with no screen of its own; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testSetStatusUpsertsExistingValueWithSessionTranslator

#### Scenario: Invalid status or missing slot is rejected

- **GIVEN** a `setStatus()` call with a status not in `Translation::ALL_STATUSES`, or for a `(object, property, language)` slot that does not yet exist
- **WHEN** the method executes
- **THEN** it MUST throw `InvalidArgumentException` with a message naming the invalid status or the missing slot — a value MUST be set before its status can be promoted
- @e2e exclude covered by tests/Unit/Service/TranslationStatusServiceGoldenTest.php::testSetStatusRejectsUnknownStatusBeforeLookup and ::testSetStatusRejectsMissingSlot (phpunit)

#### Scenario: Per-object completeness ratio per language

- **GIVEN** an object and its schema with N translatable properties
- **WHEN** `completenessForObject()` is called
- **THEN** it MUST return `[language => {translated, total, ratio}]` where `total` is N, `translated` is the count of filled slots for that language, and `ratio` is `translated / total` rounded to two decimals
- **AND** when the schema has no translatable properties it MUST return an empty array
- @e2e exclude a service calculation with no screen of its own; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testCompletenessRatiosCapAndRound and Service\TranslationStatusServiceGoldenTest::testCompletenessEmptyWhenNoTranslatableProperties

#### Scenario: Search and missing-language discovery

- **GIVEN** translation rows in the sidecar
- **WHEN** `search()` is called with optional query, language, status, and object filters and a limit
- **THEN** it MUST return the matching rows as `jsonSerialize()` arrays
- **AND** `findObjectsMissingLanguage()` MUST return the subset of candidate uuids missing at least one translatable-property value in the requested language
- @e2e exclude a service query with no screen of its own; asserted by phpunit:Service\TranslationStatusServiceGoldenTest::testSearchForwardsEveryFilterAndSerialises and Service\TranslationStatusServiceGoldenTest::testFindObjectsMissingLanguageUsesTranslatableProperties

### Requirement: Machine translation MUST fill empty slots through a pluggable provider

`BulkTranslationService` MUST translate an object's translatable properties from a source to a target language using a configured `TranslationProviderInterface`, filling only target-language slots that are currently empty. A default `IdentityTranslationProvider` MUST ship so the flow is testable without external API keys.

#### Scenario: Translate only empty target slots

- **GIVEN** an object with a source value in `fromLang` and no value in `toLang` for a translatable property
- **WHEN** `translateObject()` runs
- **THEN** it MUST call `provider->translate()`, record the result in the returned `translated` map, and immediately upsert the sidecar slot with status `Translation::STATUS_MACHINE_TRANSLATED` and translator `provider:{identifier}`
- **AND** a property whose target slot is already non-empty MUST be skipped with reason `target-slot-already-filled`
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\BulkTranslationServiceTranslateObjectGoldenTest::testTranslateObjectGolden (case 'all properties nl to en')

#### Scenario: No-op and skip conditions

- **GIVEN** a `translateObject()` call where `fromLang === toLang`, the schema is unresolvable, or the schema has no translatable properties
- **WHEN** the method executes
- **THEN** it MUST return an empty `translated` map with a `_global` skip reason
- **AND** a property with no usable source value MUST be skipped with reason `no-source-value`
- **AND** a provider that throws or returns an empty string MUST be skipped (`provider-error: ...` / `provider-returned-empty`) without aborting the remaining properties
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\BulkTranslationServiceTranslateObjectGoldenTest::testTranslateObjectGolden (cases 'same language', 'no translatable properties' and 'schema not resolvable')

#### Scenario: Provider strategy contract

- **GIVEN** any `TranslationProviderInterface` implementation
- **WHEN** `translate(text, fromLang, toLang)` is called
- **THEN** it MUST return the translated string or `null` on a miss/error (callers MUST treat `null` as a skip, never persisting it)
- **AND** `getIdentifier()` MUST return a stable slug used for `provider:{identifier}` status attribution
- **AND** `IdentityTranslationProvider::translate()` MUST return the source text verbatim and `getIdentifier()` MUST return `identity`
- @e2e exclude covered by tests/Unit/Service/Translation/TranslationProviderContractTest.php::testEveryProviderKeepsTheStrategyContract and tests/Unit/Service/BulkTranslationServiceGlossaryTest.php::testAPlainProviderAnsweringNullIsAnEmptyAnswer (phpunit)

### Requirement: CSV import/export MUST round-trip translations via field-language columns

`TranslationCsvCodec` MUST convert between the nested `{lang: value}` JSON shape and the flat `field_lang` column shape used by CSV/Excel, preserving language variants in both directions.

#### Scenario: Flatten language-keyed values to columns

- **GIVEN** an object row with a translatable property `title` holding `{"nl": "...", "en": "..."}`
- **WHEN** `flattenForCsv()` runs
- **THEN** it MUST emit one `title_nl` / `title_en` column per language present
- **AND** a translatable property holding a plain legacy string MUST be emitted under `field_und` (BCP 47 undetermined) to avoid guessing the language
- **AND** untranslatable properties MUST pass through unchanged, with non-scalar values JSON-encoded to keep one cell per column
- @e2e exclude covered by tests/Unit/Service/Translation/TranslationCsvCodecGoldenTest.php::testFlattenForCsv (phpunit)

#### Scenario: Unflatten field-language columns back to nested shape

- **GIVEN** a flat CSV row with columns `title_nl`, `title_en`, and unrelated columns
- **WHEN** `unflattenFromCsv()` runs
- **THEN** columns matching `<translatable-property>_<lang>` (where `<lang>` matches the language-code pattern) MUST be reassembled into `{property: {lang: value}}`
- **AND** an empty cell MUST NOT create a slot (the projection treats it as untranslated)
- **AND** unrecognized or untranslatable columns MUST pass through as-is
- @e2e exclude covered by tests/Unit/Service/Translation/TranslationCsvCodecGoldenTest.php::testUnflattenFromCsv (phpunit)

### Requirement: Ordering by a translatable property MUST follow the value a person sees

When a search orders by a property marked `translatable: true`, the order SHALL
compare the value the response shows for each row: the value under the first
language of the resolved chain (accepted request languages the register
offers, then the register's languages, then its default language), else any
value of the language map. A row that holds a plain string instead of a
language map SHALL sort by that string. Plain rows and language-map rows SHALL
form one order, never two runs. Non-translatable properties and metadata
columns SHALL keep ordering on their stored column.

#### Scenario: mixed plain and language-map titles sort as one list

- **GIVEN** a schema whose `title` is translatable, in a register with default language `nl`
- **AND** rows whose titles are stored as `{"nl": "Cultuursubsidie"}`, `"College-besluit"`, `{"nl": "Woo-verzoek"}` and `"Toezichtzaak Milieu"`
- **WHEN** a client searches with `_order={"title":"asc"}`
- **THEN** the rows come back as College-besluit, Cultuursubsidie, Toezichtzaak Milieu, Woo-verzoek
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerTranslatableSortTest.php::testMixedPlainAndLanguageMapTitlesSortAsOneList (phpunit)

#### Scenario: the accepted language decides the order

- **GIVEN** the same schema in a register offering `nl` and `en`
- **AND** rows `{"nl": "Aanvraag", "en": "Zoning"}` and `{"nl": "Zienswijze", "en": "Appeal"}`
- **WHEN** a client that accepts `en` orders by title ascending
- **THEN** the row shown as Appeal comes before the row shown as Zoning
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerTranslatableSortTest::testTheFirstLanguageOfTheChainDecides and phpunit:Db\MagicSearchHandlerTranslatableSortTest::testTheChainFollowsTheAcceptedLanguageTheRegisterOffers

### Requirement: AI translation runs through Nextcloud's Task Processing when an administrator enables it

Open Register SHALL offer a translation provider that uses Nextcloud's Task Processing: the `core:text2text:translate` task type when no glossary entry or style guide applies to a field, and the `core:text2text` task type with an instructed prompt when one does. The provider SHALL be bound only when an administrator has chosen it and confirmed that record text may be sent to the Task Processing provider Nextcloud reports; otherwise the identity provider SHALL stay bound. A property flagged `x-openregister-encrypted` SHALL never be passed to a provider and SHALL be skipped with reason `encrypted-at-rest`.

#### Scenario: an administrator switches AI translation on

- **GIVEN** a Nextcloud instance with a Task Processing provider for `core:text2text:translate`
- **WHEN** a functional administrator opens the "Translation" section of the Open Register admin settings, chooses Task Processing, and confirms that record text is sent to that provider
- **THEN** the section shows the provider's name and whether it runs locally
- **AND** the connection registry reports the translation connection as `configured` with that provider

#### Scenario: nothing is sent while the setting is off

- **GIVEN** AI translation is not enabled
- **WHEN** an administrator calls `POST /api/translations/object/{uuid}/bulk-translate` with `from` `nl` and `to` `en`
- **THEN** the identity provider answers and no Task Processing task is created
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\Translation\TranslationProviderResolverTest::testWithTheDefaultsTheIdentityProviderIsBoundAndNothingIsBuilt and Service\BulkTranslationServiceGlossaryTest::testThePlainIdentityProviderStillFillsSlotsAsMachineTranslated

#### Scenario: an encrypted field stays home

- **GIVEN** AI translation is enabled and schema `persoon` has a translatable property `toelichting` flagged `x-openregister-encrypted`
- **WHEN** an administrator translates a person record
- **THEN** `toelichting` is listed under `skipped` with reason `encrypted-at-rest`
- **AND** no Task Processing task contains its text
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\BulkTranslationServiceGlossaryTest::testAnEncryptedPropertyIsNeverSentAndTheRegisterIsPassedOn

### Requirement: A shared glossary and style guide steer the translation

Open Register SHALL keep glossary terms and style guides as objects in a `translation-glossary` register. A term SHALL name its source and target language, the required translation or that it is not to be translated, whether it is case sensitive, and optionally the register it applies to. A style guide SHALL name its target language, a formality and instructions of at most 2,000 characters. For each field the provider SHALL apply at most 50 terms that occur in the source text, longest first, and the style guide for the target language, and SHALL fence the record text so text inside it is not read as an instruction.

#### Scenario: an agreed term is used

- **GIVEN** a glossary term `omgevingsvergunning` from `nl` to `en` with translation `environmental permit`
- **WHEN** an administrator translates a record whose `omschrijving` reads "Aanvraag omgevingsvergunning voor een dakkapel" from `nl` to `en`
- **THEN** the `en` slot of `omschrijving` contains "environmental permit" and has status `machine_translated`
- @e2e exclude covered by tests/Unit/Service/BulkTranslationGlossaryScenarioTest.php::testAnAgreedTermIsUsed (phpunit)

#### Scenario: a name is left alone

- **GIVEN** a glossary term `DigiD` marked do not translate
- **WHEN** a record mentioning DigiD is translated to `de`
- **THEN** the `de` slot contains `DigiD` unchanged
- @e2e exclude covered by tests/Unit/Service/BulkTranslationGlossaryScenarioTest.php::testANameIsLeftAlone (phpunit)

### Requirement: A translation that misses a glossary term is a draft

After each translation the provider SHALL check that every applied term's required translation, or the untranslated term, occurs in the output. When one does not, the slot SHALL be stored with status `draft` instead of `machine_translated`, and the result SHALL name the missing terms under the property.

#### Scenario: a missed term goes to a person

- **GIVEN** the `omgevingsvergunning` term and a model that answers "building permit"
- **WHEN** an administrator translates the record
- **THEN** the `en` slot is stored with status `draft`
- **AND** the dialog lists `omschrijving` as drafted with "check: omgevingsvergunning"
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests; asserted by phpunit:Service\BulkTranslationServiceGlossaryTest::testAMissedGlossaryTermIsStoredAsADraftAndNamed

### Requirement: An administrator translates a record from its page

The object page SHALL offer a "Translate" action to administrators when the object's schema has at least one translatable property and its register has more than one language. The action SHALL open the bulk translate dialog with the register's languages. After a successful run the page SHALL persist the translated values onto the object and reload it, and the dialog SHALL list what was translated, drafted and skipped.

#### Scenario: an administrator translates a record

- **GIVEN** register `producten` with languages `nl` and `en`, and a product whose `naam` and `omschrijving` are translatable and have only `nl` values
- **WHEN** a functional administrator opens the product, chooses "Translate" in the actions menu, picks `nl` to `en` and confirms
- **THEN** the dialog reports two translated fields
- **AND** after closing it the product shows English values for `naam` and `omschrijving`

#### Scenario: no action where there is nothing to translate into

- **GIVEN** a register with only `nl`
- **WHEN** a functional administrator opens one of its records
- **THEN** the actions menu has no "Translate" entry

## Current Implementation Status

**Partially implemented.** Core infrastructure for register-level i18n exists:

- `LanguageService` (request-scoped singleton) stores preferred language, accepted languages, fallback state, and `_translations=all` flag. Includes `parseAcceptLanguageHeader()` per RFC 9110 and `resolveLanguageForRegister()` with fallback chain.
- `LanguageMiddleware` intercepts all requests to parse `Accept-Language` header and `_translations` query parameter. Adds `Content-Language` and `X-Content-Language-Fallback` response headers.
- `TranslationHandler` provides `getTranslatableProperties()` (reads `translatable: true` from schema properties), `resolveTranslationsForRender()` (resolves language-keyed objects to single values for rendering), and `normalizeTranslationsForSave()` (wraps simple values under default language).
- `Register` entity has `getLanguages()`, `setLanguages()`, `getDefaultLanguage()`, and `hasLanguage()` methods. The `languages` column stores an array of BCP 47 codes with the first element as the default.
- `RenderObject` calls `TranslationHandler::resolveTranslationsForRender()` during object rendering.
- `SaveObject` calls `TranslationHandler::normalizeTranslationsForSave()` during object persistence.
- `Application` registers `LanguageService` as a singleton and `LanguageMiddleware` as middleware.

**Capabilities shipped via companion changes** (`i18n-source-of-truth` + `i18n-api-language-negotiation`):

- Schema-property `sourceLanguage` modifier + object-level `_translationMeta.<prop>.sourceLanguage` override (per `i18n-source-of-truth`).
- `openregister_translations.source_language` column + back-fill migration + `occ openregister:translations:backfill-source-language` command (per `i18n-source-of-truth`).
- Automatic `outdated` flip on source-value change via `TranslationStatusService::markDerivedTranslationsOutdated` wired into `SaveObject` (per `i18n-source-of-truth`).
- Translation query filters `?sourceLanguage=`, `?isOutOfDate=true`, `?compareToSource=true` on `GET /api/translations/search` (per `i18n-source-of-truth`).
- `?_translationMeta=true` opt-in `_meta.languageMeta` render envelope on object responses (per `i18n-source-of-truth`).
- `X-Source-Language` response header on object content (per `i18n-source-of-truth`).
- `?_lang=<bcp47>` + `?language=<bcp47>` query parameters with priority over `Accept-Language` (per `i18n-api-language-negotiation`).
- Write-side `X-Translation-Target-Language` header for scalar-body PATCH/PUT/POST (per `i18n-api-language-negotiation`).
- `TranslationTargetConflictException` → `400` on conflicting language-keyed body + target-language header (per `i18n-api-language-negotiation`).

**Not yet implemented:**
- UI language tabs and translation editor in the object edit form
- Translation completeness tracking dashboard
- Bulk translation operations
- Import/export with translation-aware column handling (CSV `_nl` / `_en` suffixes)
- Language-specific search indexing and cross-language search
- RTL language support in the UI
- GraphQL language arguments on translatable fields
- Admin UI for register language management (the data model supports it, but no UI exists)
- Validation that `$ref` properties cannot be translatable

## Standards & References

- EU Single Digital Gateway (SDG) Regulation (EU) 2018/1724 -- requires cross-border service information in at least one EU language beyond the national language
- ADR-005: Internationalization -- Dutch and English Required (company-wide decision, `openspec/architecture/adr-005-i18n-requirement.md`)
- HTTP `Accept-Language` header (RFC 9110, Section 12.5.4)
- HTTP `Content-Language` header (RFC 9110, Section 8.5)
- BCP 47 / RFC 5646 language tags (e.g., `nl`, `en`, `de`, `ar`)
- JSON-LD `@language` context for multilingual linked data
- Common Ground API design rules (NL GOV) -- recommend language negotiation via Accept-Language
- W3C Internationalization best practices (https://www.w3.org/International/)
- Nextcloud `IL10N` / `IFactory` -- `\OCP\IL10N\IFactory::get('openregister', $lang)` for UI string translations
- Nextcloud `@nextcloud/l10n` -- `translate as t`, `translatePlural as n` for Vue frontend (see `i18n-infrastructure` spec)
- Unicode CLDR for language native names and RTL detection

## Cross-References

- `i18n-infrastructure` -- Vue frontend l10n setup (mixin, imports, directory structure)
- `i18n-string-extraction` -- Rules for wrapping translatable UI strings with `t()` / `$l->t()`
- `i18n-backend-messages` -- PHP controller/service message translation via `IL10N`
- `i18n-dutch-translations` -- Dutch translation completeness and terminology consistency
- `data-import-export` -- Import/export pipeline must handle translatable property columns
- `row-field-level-security` -- Property-level RBAC may restrict translation editing per language

### Requirement: Ordering by a text property MUST ignore case

Ordering objects by a plain string property (other than a date or date-time),
by a translatable property, or by the `_name`, `_description` or `_summary`
metadata SHALL compare lower-cased values, on PostgreSQL, MySQL/MariaDB and
SQLite, so the order matches OpenRegister's own lists.

#### Scenario: capitals do not sort first

- **GIVEN** objects titled "Leverancier IBAN-wijziging" and "Leverancier accreditatie"
- **WHEN** a client orders by `title` ascending
- **THEN** "Leverancier accreditatie" comes first
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerDateSortTest.php::testNonDatePropertyKeepsBareColumn (phpunit; ordering on the string property title compares LOWER(title) first, so 'Leverancier accreditatie' precedes 'Leverancier IBAN-wijziging')
