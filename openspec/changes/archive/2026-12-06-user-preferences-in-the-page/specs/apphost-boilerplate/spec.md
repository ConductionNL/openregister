# apphost-boilerplate Delta: user-preferences-in-the-page

## ADDED Requirements

### Requirement: An app page carries the reader's preferences

OpenRegister's SPA and dashboard page renders SHALL carry, for a signed-in
reader, the initial state `user_preferences` = `{ values: { <key>: <value> } }`
holding every non-empty `pref_*` user value of the app, keyed without the
`pref_` prefix (the key `GET /api/preferences/{key}` reads after sanitising).
A reader with none SHALL get `{ values: {} }`. When the stored values together
exceed 32768 bytes the key SHALL be left out. A guest page SHALL carry nothing.

#### Scenario: A reader with a saved column layout

- **GIVEN** the reader stored `pref_columnsregisters` = `{"columns":["title"],"pinned":1}`
- **WHEN** an OpenRegister page renders
- **THEN** `user_preferences.values.columnsregisters` is that value

#### Scenario: A reader without preferences

- **GIVEN** the reader stored no `pref_*` value
- **WHEN** an OpenRegister page renders
- **THEN** `user_preferences` is `{ values: {} }`

#### Scenario: Preferences past the size cap

- **GIVEN** the reader's `pref_*` values exceed 32768 bytes together
- **WHEN** an OpenRegister page renders
- **THEN** the page carries no `user_preferences`
