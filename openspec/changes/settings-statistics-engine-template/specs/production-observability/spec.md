## MODIFIED Requirements

### Requirement: Settings Dashboard Statistics Endpoint
The settings dashboard SHALL read its warning counts and totals from the report template `settings-statistics-overview` on the report engine, not from counting code of the settings service. The settings statistics route SHALL answer only the facts of the running process (cache statistics and PHP settings), which are not report figures.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of objects, audit trails, search trails and configuration entities, and the figures `SettingsService::getStats()` produces for it
- **WHEN** the template `settings-statistics-overview` renders through the engine
- **THEN** every warning count and total equals the old output, or this change names the difference

#### Scenario: The screen and the route read the engine
- **GIVEN** the settings statistics overview
- **WHEN** a user opens it, or a caller asks for its figures or an export
- **THEN** the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted
- **AND** the settings statistics route answers the cache statistics and PHP settings only

#### Scenario: The app's own report code is gone
- **GIVEN** openregister main after this change
- **WHEN** the tree is searched for the counting code of `SettingsService::getStats()`
- **THEN** it no longer exists, and gate-119's count for the app is not higher
