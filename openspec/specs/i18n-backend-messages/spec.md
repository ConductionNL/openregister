# i18n-backend-messages Specification

## Purpose

A refusal that OpenRegister's back end hands to a caller (a 4xx JSON answer's `message`, `error` or `detail`) reads in the caller's language, like the rest of the interface (ADR-007, openregister#1904). Log-only and server-internal messages stay English.

## Requirements

### Requirement: A refusal answers in the caller's language (REQ-I18N-BE-001)

Every 4xx JSON response of an OpenRegister controller MUST pass its top-level `message`, `error` and `detail` strings through the app's backend catalogue (`l10n/<lang>.json`, read through `IL10N`) for the request's language before it is sent, and before the problem-details renderer copies the message into `detail`. A string the catalogue does not hold, a string containing `%`, and every 2xx, 3xx and 5xx response MUST be left exactly as they were. A translator failure MUST NOT change the status or turn the refusal into a server error. A user-facing refusal thrown with a fixed English sentence MUST have that sentence as a key in `l10n/en.json` and in every backend locale.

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
