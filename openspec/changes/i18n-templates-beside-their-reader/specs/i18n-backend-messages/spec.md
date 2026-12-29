# i18n-backend-messages

## MODIFIED Requirements

### Requirement: A refusal with a value in it answers in the caller's language too (REQ-I18N-BE-002)

A refusal thrown as a fixed sentence with values concatenated in (a uuid, a slug, a right's name, a version) MUST be listed in `ErrorMessageTemplates::all()` as that sentence with `%s` where each value goes (in `lib/Middleware/Support/error-message-templates.json`, or, when an exception class builds its message from the same sentence, as that class's `*_TEMPLATE` constant, never as a copy in both), and that template MUST be a key in the English source catalogue `l10n/source/en.json` and every other backend locale, each translation holding as many `%s` as the template, in the same order, and no other `%`. A 4xx message that matches a template MUST be answered as the template's translation with the matched values put back in, even when a value itself contains `%`. A message matching no template MUST stay as it was.

#### Scenario: a Dutch caller adds a party as its own parent
- **GIVEN** a user whose language is `nl`
- **WHEN** the party API refuses with `Party "a-1" cannot be its own parent` (400)
- **THEN** the response `error` reads `Partij "a-1" kan niet haar eigen ouder zijn`
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: a Dutch caller asks for a withdrawn API version
- **GIVEN** a user whose language is `nl`
- **WHEN** the API surface refuses with `API version 1 has been withdrawn. Use version 2.` (410)
- **THEN** the response `error` reads `API-versie 1 is ingetrokken. Gebruik versie 2.`
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: every template is in every catalogue
- **WHEN** the backend catalogues are read (the English source `l10n/source/en.json` and every other locale's `l10n/<lang>.json`)
- **THEN** each template is a key in each of them with as many `%s` in its translation as in the template
- @e2e exclude covered by tests/Unit/Middleware/ErrorMessageTranslationMiddlewareTest.php::testEveryTemplateIsInEveryCatalogueWithItsPlaceholder (phpunit)

#### Scenario: an exception's template is matched through its constant
- **GIVEN** an exception under `lib/Exception` that declares a `*_TEMPLATE` constant and builds its message from it
- **WHEN** the templates are read
- **THEN** `ErrorMessageTemplates::all()` holds that constant's sentence exactly once
- @e2e exclude no screen of its own; covered by tests/Unit/Middleware/Support/ErrorMessageTemplatesTest.php::testEveryExceptionTemplateConstantIsMatchedOnce (phpunit)
