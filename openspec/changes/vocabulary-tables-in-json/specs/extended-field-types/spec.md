# extended-field-types

## MODIFIED Requirements

### Requirement: The schema editor and the OpenAPI document know both types

`calendar-range` and `image-url` SHALL be listed in the property vocabulary's types (`PropertyVocabularyTables::types()`, read from `lib/Service/Schemas/property-vocabulary.json`), so the schema editor's type list offers them and a schema declaring them imports. The OpenAPI document SHALL define `CalendarRange` and `ImageUrl` once each under `#/components/schemas`, and every property of either type SHALL reference that component instead of repeating the shape.

#### Scenario: The schema editor offers the new types
- **GIVEN** an administrator edits a property in the schema editor
- **WHEN** they open the type list
- **THEN** `calendar-range` and `image-url` are listed with their descriptions

#### Scenario: Two properties of one type share a component
- **GIVEN** schemas `booking.period` and `reservation.window` are both `calendar-range`
- **WHEN** the OpenAPI document is rendered
- **THEN** both reference `#/components/schemas/CalendarRange`
- **AND** `CalendarRange` is defined once, requiring `start` and `end`
- @e2e exclude generated document with no page; covered by a unit test on the OpenAPI generator
