## MODIFIED Requirements

### Requirement: REQ-GEO-010 -- Geo-fencing with event triggers
The system MUST support defining geographic boundaries (geo-fences) on schemas. When an object is created within a geo-fence boundary, the system MUST fire an event that webhooks can subscribe to. Entering and leaving a geo-fence on update is specified separately and is not part of this change.

#### Scenario: Define a geo-fence on a schema
- **GIVEN** a schema `vehicles` with a geo property `location`
- **WHEN** an admin saves a geo-fence `low-emission-zone-centre` with a GeoJSON polygon and event types `create`, `enter` and `exit`
- **THEN** it MUST be stored as schema-level configuration with its name, polygon and event types
- **AND** a polygon that is not closed, or whose area is 100 m² or less, MUST be refused with a message naming the geo-fence
- @e2e exclude a schema-save check with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Geo\GeoFenceDeclarationTest::testAGeoFenceIsStoredWithItsNamePolygonAndEventTypes and phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\SearchDeclarationChecksListenerTest::testAGeoFenceThatIsNotClosedRefusesTheSave

#### Scenario: Trigger event on object creation within a geo-fence
- **GIVEN** a geo-fence `district-north` on schema `reports` with event type `create`
- **WHEN** a `report` is created with `location` inside `district-north`
- **THEN** an `ObjectCreatedInGeoFence` event MUST fire, with the object data, the geo-fence name and its boundary id
- **AND** the event MUST be available to webhooks
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceCreateListenerTest::testAReportCreatedInsideDistrictNorthFiresOneEventWithItsDataNameAndBoundary

#### Scenario: Multiple overlapping geo-fences
- **GIVEN** geo-fences `district-centre` and `low-emission-zone` that overlap
- **WHEN** an object is created in the overlap
- **THEN** one event MUST fire for each geo-fence, each naming its own
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceCreateListenerTest::testAnObjectInTheOverlapFiresOneEventPerGeoFence
