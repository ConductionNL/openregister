## ADDED Requirements

### Requirement: A translatable string column holds its language map (REQ-MTC-004)

The magic-table column of a schema property of `type: string` with `translatable: true` SHALL be TEXT, whatever its
`maxLength` or `format`, because it stores a language map. The property's `maxLength` SHALL keep bounding each text.

#### Scenario: a short name near its limit is stored
- **GIVEN** a schema property `shortName` of `type: string`, `maxLength: 30` and `translatable: true`
- **WHEN** its column is mapped and an object with shortName "Stichting of vereniging" is saved
- **THEN** the column SHALL be TEXT and the save SHALL succeed on PostgreSQL
- @e2e exclude {column mapping has no screen of its own; covered by MagicSchemaColumnsTranslatableStringTest}

#### Scenario: a plain string keeps its length
- **GIVEN** a schema property of `type: string` and `maxLength: 30` without `translatable`
- **WHEN** its column is mapped
- **THEN** the column SHALL be VARCHAR(30)
- @e2e exclude {column mapping has no screen of its own; covered by MagicSchemaColumnsTranslatableStringTest}
