# Tasks: modelling-field-names-per-language

## 1. Model

- [x] 1.1 `titles` in `PropertyValidatorHandler::MODIFIERS` with the key and value checks of design D-1. Verify: `PropertyValidatorHandlerTest` refuses `{"xx_bad key": "A"}` and `{"nl": ""}`, accepts `{"nl": "Einddatum", "en": "End date"}`; `PropertyVocabularyTest` lists the modifier.
- [x] 1.2 Configuration export and import keep `titles`. Verify: a round-trip unit test on `ConfigurationService`.

## 2. Read and edit

- [x] 2.1 Language projection on schema read with `_lang` and `Accept-Language`, base-language fallback, stored schema without either. Verify: `SchemasControllerTest` for `nl`, `nl-BE`, `de` (falls back to `title`) and no language.
- [x] 2.2 Per-language name inputs in the schema edit modal's property form. Verify: component test adds and clears a Dutch name.
  - Done: `EditSchemaProperty.vue` has a "Names per language" fieldset of language-code and name rows, with add and remove. Saving writes the rows into `titles`, trimmed and without incomplete rows; when no row is left, `titles` is removed. Stored names load back into rows. The server still checks the language keys (task 1.1). Tests: `EditSchemaProperty.logic.spec.js`, "names per language" (4). The three new strings are in all 37 locales, one commit per language.

## 3. Proof and docs

- [x] 3.1 Add `tests/e2e/ci/field-names-per-language.spec.ts`: give a property Dutch and English names, read the schema with each language, and assert the title.
      > 2026-11-25: 3 passed against a sandbox Nextcloud 34 on MariaDB: no language reads as stored with `titles`; `_lang=en`, `nl`, `nl-BE` (base fallback) and `Accept-Language: nl-NL` answer their name; `de` keeps the stored title; a `dutch language` key is refused with 422 naming property and key, and changes nothing.
- [x] 3.2 Document `titles` in `docs/` beside the property modifiers.
- [x] 3.3 Open a nextcloud-vue issue to prefer `titles[<user language>]` in `fieldsFromSchema` and table headers; link it here. https://github.com/ConductionNL/nextcloud-vue/issues/2843

Acceptance:
- A schema read without a language is byte-for-byte the stored schema.
