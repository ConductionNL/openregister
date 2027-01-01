## MODIFIED Requirements

### Requirement: REQ-GEO-010 -- Geo-fencing with event triggers
The system MUST support defining geographic boundaries (geo-fences) on schemas. When an object is created within a geo-fence boundary, the system MUST fire an event that webhooks can subscribe to. When an updated object enters or leaves a geo-fence that lists `enter` or `exit`, the system MUST fire an event for it, available to webhooks.

#### Scenario: Define a geo-fence on a schema
- **GIVEN** a schema `vehicles` tracks vehicle positions
- **WHEN** an admin defines a geo-fence named `low-emission-zone-centre` with a polygon boundary
- **THEN** the geo-fence MUST be stored as a schema-level configuration with a name, GeoJSON polygon, and event types (enter, exit, create)
- **AND** the geo-fence boundary MUST be validated for closure and minimum area (> 100 m2)
- @e2e exclude a schema declaration checked on save, with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Geo\GeoFenceDeclarationTest::testAGeoFenceIsStoredWithItsNamePolygonAndEventTypes

#### Scenario: Trigger event on object entering a geo-fence
- **GIVEN** a geo-fence `low-emission-zone-centre` that lists `enter` on schema `vehicles`, and `vehicle-1` with `location` outside it
- **WHEN** `vehicle-1` is updated with a `location` inside the polygon
- **THEN** an `ObjectEnteredGeoFence` event MUST fire with the object, the geo-fence name and boundary id, and the time
- **AND** the event MUST be available to webhooks
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceMoveListenerTest::testAVehicleMovingIntoTheZoneFiresOneEnterEvent and phpunit:OCA\OpenRegister\Tests\Unit\Listener\WebhookEventListenerTest::testEnteredAndExitedGeoFenceEventsDeliverTheObjectTheGeoFenceAndTheTime

#### Scenario: Trigger event on object leaving a geo-fence
- **GIVEN** `vehicle-1` inside `low-emission-zone-centre`, which lists `exit`
- **WHEN** it is updated with a `location` outside the polygon
- **THEN** an `ObjectExitedGeoFence` event MUST fire
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceMoveListenerTest::testAVehicleMovingOutOfTheZoneFiresOneExitEvent

#### Scenario: Moving inside a geo-fence fires nothing
- **GIVEN** `vehicle-1` inside `low-emission-zone-centre`
- **WHEN** it is updated with another `location` inside the polygon
- **THEN** no enter or exit event MUST fire
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceMoveListenerTest::testMovingInsideTheZoneFiresNothing

#### Scenario: Trigger event on object creation within a geo-fence
- **GIVEN** a geo-fence `district-north` is configured on schema `reports` with event type `create`
- **WHEN** a new report is created with `location` inside `district-north`
- **THEN** an `ObjectCreatedInGeoFence` event MUST be fired
- **AND** the event payload MUST include the object data, geo-fence name, and matched boundary ID
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceCreateListenerTest::testAReportCreatedInsideDistrictNorthFiresOneEventWithItsDataNameAndBoundary

#### Scenario: Multiple overlapping geo-fences
- **GIVEN** two geo-fences `district-centre` and `low-emission-zone` overlap in a central area
- **WHEN** an object is created with coordinates in the overlapping area
- **THEN** events MUST be fired for BOTH geo-fences
- **AND** each event MUST reference its specific geo-fence
- @e2e exclude an event with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Listener\GeoFenceCreateListenerTest::testAnObjectInTheOverlapFiresOneEventPerGeoFence
