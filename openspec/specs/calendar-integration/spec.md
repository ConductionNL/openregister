---
status: done
retrofit: true
---

# Calendar Integration

## Purpose

@e2e exclude CalDAV provider — backend-only, covered by PHPUnit

OpenRegister can surface register objects as Nextcloud calendar events by implementing the `ICalendarProvider` contract. Objects from enabled schemas are exposed as iCalendar events (VEVENT) via CalDAV, allowing any CalDAV client (Nextcloud Calendar app, iOS/Android) to subscribe to, view, and filter them. This capability integrates with the object-interactions spec's broader "objects as structured resources" theme but focuses specifically on the CalDAV provider layer.

## Requirements

### REQ-001: The system MUST expose register objects as CalDAV calendar events

`RegisterCalendarProvider` MUST implement `ICalendarProvider` and return a list of `RegisterCalendar` instances for schemas whose configuration has `calendarProvider.enabled: true`. Each `RegisterCalendar` MUST implement the Nextcloud `ICalendar` contract (getKey, getUri, getDisplayName, getDisplayColor, getPermissions, isDeleted, search) and MUST filter objects by the authenticated user's principal.

#### Scenario: Provider returns configured schemas as calendars
- **GIVEN** a schema whose configuration has `calendarProvider.enabled: true`, and no other schema with it
- **WHEN** `RegisterCalendarProvider::getCalendars()` is called for principal `principals/users/admin`
- **THEN** exactly one `RegisterCalendar` MUST be returned, for that schema
- **AND** its key and URI MUST be `openregister-schema-{schemaId}`
- **AND** a principal that is not a user MUST get no calendars
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\RegisterCalendarProviderTest::testGetCalendarsReturnsCalendarsForEnabledSchemas, Calendar\RegisterCalendarProviderTest::testGetCalendarsReturnsEmptyWhenNoSchemasEnabled, Calendar\RegisterCalendarTest::testGetKeyReturnsSchemaBasedKey and Calendar\RegisterCalendarProviderDeclaredDatesTest::testANonUserPrincipalGetsNoCalendarsAndNoViewsAreListed

#### Scenario: Calendar search returns matching objects as VEVENT
- **GIVEN** a calendar-enabled schema in a register, with objects in its table
- **WHEN** `RegisterCalendar::search()` is called, with or without a `timerange`
- **THEN** the objects are read through the schema's configured `dtstart` property, bounded by the timerange when one is given
- **AND** each object the transformer turns into an event MUST be returned as an event array with a stable `id` (`openregister-{schemaId}-{uuid}`) and its VEVENT components (`DTSTART`, `DTEND`, `SUMMARY`) under `objects`, and an object with no start date MUST be skipped
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\RegisterCalendarSearchGoldenTest::testSearch (the timerange cases), Calendar\RegisterCalendarTest::testSearchReturnsTransformedEvents, Calendar\RegisterCalendarTest::testSearchSkipsNullTransformResults and Calendar\CalendarEventTransformerTest::testUidStability

### REQ-002: The system MUST transform register objects to iCalendar VEVENT format

`CalendarEventTransformer::transform()` MUST convert an OpenRegister object into an event array holding the components of a single `VEVENT`, or null when the object has no start date. The transformer MUST determine whether the event is all-day (boolean date properties) or datetime-based, format date values to iCalendar `DATE` or `DATE-TIME` format accordingly, and compute `DTEND` from either an explicit end-date property or a 1-hour default duration.

#### Scenario: All-day event from boolean date schema property
- **GIVEN** a calendar configured with `dtstart: startdatum` and `allDay: true`
- **AND** an object with `startdatum: "2026-03-25"` (no time component)
- **WHEN** `CalendarEventTransformer::transform()` is called
- **THEN** DTSTART MUST be `"20260325"` with the `VALUE=DATE` parameter
- **AND** without `allDay` configured, a date-only value MUST be detected as all-day as well
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\CalendarEventTransformerTest::testAllDayEventTransformation and Calendar\CalendarEventTransformerTest::testAutoDetectionOfAllDayFromPropertyFormat

#### Scenario: DateTime event with explicit end property
- **GIVEN** a calendar configured with `dtstart: startdatum`, `dtend: einddatum` and `allDay: false`
- **AND** an object with `startdatum: "2026-03-25T14:00:00+02:00"` and `einddatum: "2026-03-25T16:30:00+02:00"`
- **WHEN** `transform()` is called
- **THEN** DTSTART MUST be `"20260325T120000Z"` and DTEND MUST be `"20260325T143000Z"` (converted to UTC)
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\CalendarEventTransformerTest::testConfiguredDtendFieldHonoursOffset

#### Scenario: DateTime event with no end property (default 1-hour duration)
- **GIVEN** a calendar with no `dtend` configured and an object with a start of `"2026-04-01T09:30:00Z"`
- **WHEN** `transform()` is called
- **THEN** DTEND MUST be `"20260401T103000Z"` (1 hour after start)
- **AND** an all-day event without an end MUST end the next day
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\CalendarEventTransformerTest::testWithoutADtendTheEventEndsADayOrAnHourAfterItsStart

#### Scenario: Template interpolation in SUMMARY
- **GIVEN** a calendar configured with `titleTemplate: "{{naam}} - {{locatie}}"`
- **AND** an object with `naam: "Vergunning"` and `locatie: "Tilburg"`
- **WHEN** `transform()` is called
- **THEN** SUMMARY MUST be `"Vergunning - Tilburg"`
- @e2e exclude CalDAV provider with no screen of its own; asserted by phpunit:Calendar\CalendarEventTransformerTest::testTitleTemplateInterpolation

#### Notes
- `RegisterCalendar::search()` builds Nextcloud QBMapper-style timerange filters using the schema's configured date property name. If no date property is configured, the calendar MUST return an empty array.
- The CalDAV integration is read-only: objects can be viewed via CalDAV but not created or modified through the calendar interface.

### Requirement: A linked event lists the people invited

Each linked event SHALL list its invitees, read from the event: `name`, `email` and `partstat`. An event that cannot be read SHALL list none and still show.

#### Scenario: an explanation at the desk
- **THEN** the appointment lists Sanne de Vries with partstat `needs-action`
- @e2e exclude read from the linked event's VEVENT, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\CalendarLinkServiceTest::testALinkedEventListsItsInviteesWithTheirAnswers
