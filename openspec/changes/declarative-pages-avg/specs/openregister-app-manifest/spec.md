## ADDED Requirements

### Requirement: The AVG page is a declared page

The `avg` page SHALL be declared in `src/manifest.json` as a shared page type, and SHALL NOT be a `type: "custom"` page with its own component. Every function the page offered SHALL stay reachable on the same route with the same rights check.

#### Scenario: The AVG page shows its five tabs
- **GIVEN** the page `avg` on `/avg`
- **WHEN** it loads
- **THEN** the manifest declares it as a tabbed page with the tabs Activities, Accountability, DSAR, Cases and Compliance, in that order
- **AND** the Activities tab is an index over the `processingActivities` source with create, edit and delete
- **AND** the registry has no `AvgIndex` page component

#### Scenario: The AVG downloads stay reachable
- **GIVEN** the AVG page
- **WHEN** the reader opens the tab that offers the accountability document or the portability export today
- **THEN** that download is offered there, through the same endpoint

#### Scenario: A record the reader may not see shows the shared not-found state
- **GIVEN** a processing activity id that does not exist, or that the reader may not see
- **WHEN** its detail page loads
- **THEN** the shared not-found state renders
