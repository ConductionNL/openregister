# i18n-backend-messages Specification

## Purpose

A refusal that OpenRegister's back end hands to a caller (a 4xx JSON answer's `message`, `error` or `detail`) reads in the caller's language, like the rest of the interface (ADR-007, openregister#1904). Log-only and server-internal messages stay English.

## Requirements

### Requirement: A refusal answers in the caller's language (REQ-I18N-BE-001)

Every 4xx JSON response of an OpenRegister controller MUST pass its top-level `message`, `error` and `detail` strings through the app's backend catalogue (`l10n/<lang>.json`, read through `IL10N`) for the request's language before it is sent, and before the problem-details renderer copies the message into `detail`. A string the catalogue does not hold, a string containing `%`, and every 2xx, 3xx and 5xx response MUST be left exactly as they were. A translator failure MUST NOT change the status or turn the refusal into a server error. A user-facing refusal thrown with a fixed English sentence MUST have that sentence as a key in the English source catalogue `l10n/source/en.json` and in every other backend locale.

#### Scenario: a Dutch user may not change an object
- **GIVEN** a user whose language is `nl`
- **WHEN** the object save refuses with `You may not change this object.` and the controller answers 403 with it as `message`
- **THEN** the response `message` reads `Je mag dit object niet wijzigen.` and the status stays 403
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: an untranslated or formatted message stays as it was
- **WHEN** a 422 answer carries a message that is no catalogue key, or one built with sprintf that contains `%`
- **THEN** the message is sent unchanged
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: success and server errors are not touched
- **WHEN** a 200 or a 500 JSON answer carries a `message`
- **THEN** it is sent unchanged
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: a Dutch user opens a Deck card link that is gone
- **GIVEN** a user whose language is `nl`
- **WHEN** the Deck link API refuses with `Deck card not found` (404)
- **THEN** the response `error` reads `Deck-kaart niet gevonden`; the calendar, mail account, contact, task and note link refusals answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user links a Talk room that is already linked
- **GIVEN** a user whose language is `nl`
- **WHEN** the Talk link API refuses with `Room already linked to this object` (409)
- **THEN** the response `error` reads `Gesprek is al aan dit object gekoppeld`; the other "already linked" and "link not found" refusals of the integration links answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user links a bookmark without a URL
- **GIVEN** a user whose language is `nl`
- **WHEN** the bookmark link API refuses with `URL is required` (400)
- **THEN** the response `error` reads `URL is verplicht`; the other required-field, share and party refusals of the link APIs answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user links a Flow operation without being an administrator
- **GIVEN** a user whose language is `nl` and who is no administrator
- **WHEN** the Flow link API refuses with `Only administrators can link Flow operations` (403)
- **THEN** the response `error` reads `Alleen beheerders kunnen Flow-bewerkingen koppelen`; the Maps, Cospend, Collectives, Bookmarks, Analytics, Photos and OpenProject link refusals answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch caller without a session asks for an admin list
- **GIVEN** a request whose language is `nl` and that carries no signed-in user
- **WHEN** a controller refuses with `Authentication required` (401)
- **THEN** the response `error` reads `Aanmelden is vereist`; the password, avatar, deactivation, share expiry, party search, time booking and external table refusals answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user answers a flow step assigned to someone else
- **GIVEN** a user whose language is `nl`
- **WHEN** the flow run API refuses with `This step is assigned to someone else.` (403)
- **THEN** the response `error` reads `Deze stap is aan iemand anders toegewezen.`; the other refusals of the flow builder and flow runs (a nameless flow, a missing version or object, a run move without a reason, a missing `flow.update` right) answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user dismisses a duplicate pair without the right group
- **GIVEN** a user whose language is `nl`
- **WHEN** the duplicate API refuses with `You are not in a group this schema allows to dismiss duplicate pairs.` (403)
- **THEN** the response `error` reads `Je zit niet in een groep die dit schema toestaat om dubbele paren af te wijzen.`; the collection, object-action and timeline refusals answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

#### Scenario: a Dutch user without edit rights changes an object's contacts
- **GIVEN** a user whose language is `nl`
- **WHEN** the contacts API refuses with `You may not change this object, so you cannot change its contacts.` (403)
- **THEN** the response `error` reads `Je mag dit object niet wijzigen, dus je kunt de contacten ervan niet wijzigen.`; the integration, grant, permission, delegation, share, party, TMLO, OAuth provider, export key and migration refusals answer the same way
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Middleware\ErrorMessageTranslationDutchScenariosTest::testTheRefusalReadsDutch

### Requirement: A refusal with a value in it answers in the caller's language too (REQ-I18N-BE-002)

A refusal thrown as a fixed sentence with values concatenated in (a uuid, a slug, a right's name, a version) MUST be listed in `ErrorMessageTranslationMiddleware::TEMPLATES` as that sentence with `%s` where each value goes, and that template MUST be a key in the English source catalogue `l10n/source/en.json` and every other backend locale, each translation holding as many `%s` as the template, in the same order, and no other `%`. A 4xx message that matches a template MUST be answered as the template's translation with the matched values put back in, even when a value itself contains `%`. A message matching no template MUST stay as it was.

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

### Requirement: A finding inside errors answers in the caller's language too (REQ-I18N-BE-003)

A 4xx JSON response's `errors` member MUST be translated one level deep. Each finding that is an object (`{property, code, message}`) MUST have its `message`, `error` and `detail` passed through the catalogue and TEMPLATES as REQ-I18N-BE-001 and REQ-I18N-BE-002 describe; its other members MUST stay as they are. A plain string under `message`, `error` or `detail` of an `errors` map MUST be translated the same way. Any other plain string in an `errors` map (a guard's `property => sentence` map) MUST be translated only when it matches one of TEMPLATES, so a property name, code or uuid is never looked up as a catalogue key. A translator failure MUST leave the findings as they were. A hook refusal carries its findings one level further down, in `errors.errors[]`; those MUST be translated the same way. A message member (top level or in `errors`) that is exactly the summary a guard joins from its findings (`<property>: <message>.` per finding, space-separated) MUST be rebuilt from the translated findings; any other message is left to the catalogue and TEMPLATES.

#### Scenario: a Dutch user leaves out a field that a condition makes required
- **GIVEN** a user whose language is `nl`
- **WHEN** the object API refuses with a finding `{property: "reason", message: "Required when requestType eq Klacht"}` (422)
- **THEN** that finding's `message` reads `Verplicht als requestType eq Klacht`
- **AND** its `property` stays `reason`
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: a Dutch user's write is stopped by the required-when hook
- **GIVEN** a user whose language is `nl`
- **WHEN** a create is refused (422) with `error` `complaintCategory: Required when requestType eq Klacht.` and `errors: {code: "required_when", message: <the same>, errors: [{property: "complaintCategory", message: "Required when requestType eq Klacht"}]}`
- **THEN** `error` and `errors.message` read `complaintCategory: Verplicht als requestType eq Klacht.`
- **AND** `errors.errors[0].message` reads `Verplicht als requestType eq Klacht`
- **AND** `code` and `property` stay as they were
- @e2e exclude response middleware; covered by PHPUnit

#### Scenario: a Dutch user picks a value the controlling field does not allow
- **GIVEN** a user whose language is `nl`
- **WHEN** a dependent-value guard refuses with `errors: {"subtype": "\"subtype\" cannot be \"x\" while \"type\" is \"a\". Allowed: b, c."}` (422)
- **THEN** `errors.subtype` reads `"subtype" kan niet "x" zijn zolang "type" "a" is. Toegestaan: b, c.`
- **AND** a code or identifier in the same map stays as it was
- @e2e exclude response middleware; covered by PHPUnit

### Requirement: The shipped English catalogue holds only what English renders differently (REQ-I18N-BE-004)

The English backend key list MUST be kept by hand in `l10n/source/en.json`. The shipped `l10n/en.json`, which Nextcloud reads and decodes for every English request, MUST be generated from it by `npm run l10n:backend-en` and MUST hold exactly the source's entries that are not identities, plus its `pluralForm` and `plurals`. An identity is a string value equal to its key, or a two-form array `[singular, plural]` under the plural identifier `_<singular>_::_<plural>_`: Nextcloud's `IL10N::t()` and `IL10N::n()` render the same text for those whether the entry is present or not. `npm run test:l10n:backend-en` MUST fail when the shipped file is missing or differs from what the source generates, and it MUST run in CI.

#### Scenario: an English caller reads the same text from the slim catalogue
- **GIVEN** a user whose language is `en`
- **WHEN** any catalogue key is rendered through `t()`, or a plural key through `n()` with counts 0, 1, 2 and 5
- **THEN** the text is byte-identical to the text the full key list renders
- @e2e exclude {catalogue file contents; covered by the generator's unit test and the CI gate}

#### Scenario: a key added to the source only fails the gate
- **GIVEN** a developer adds a refusal sentence to `l10n/source/en.json` with a value different from its key
- **WHEN** `npm run test:l10n:backend-en` runs before `npm run l10n:backend-en`
- **THEN** it fails and names the command that regenerates `l10n/en.json`
- @e2e exclude {build gate; covered by the generator's unit test}
