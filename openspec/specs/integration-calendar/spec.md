---
status: done
---

# integration-calendar Specification

## Purpose
Links Nextcloud Calendar meetings to OpenRegister objects, surfacing them in a "Meetings" sidebar tab, dashboard widget, and inline detail-grid chips. Users can create VEVENTs in their own calendar directly from an object and unlink them without deleting the underlying event. The provider appears only when the Calendar app is installed, and access inherits from object RBAC plus NC Calendar's own controls.
## Requirements
### Requirement: Calendar Provider Registration

The system SHALL ship a `CalendarProvider` implementing `IntegrationProvider`. The provider SHALL be registered as a DI-tagged service and SHALL appear in `IntegrationRegistry::list()` with id `calendar` whenever the Nextcloud Calendar app is installed and enabled.

#### Scenario: Provider appears when Calendar app is installed

- **GIVEN** the NC Calendar app is installed and enabled
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST include a provider with `id='calendar'`, `group='comms'`, `requiredApp='calendar'`, `storageStrategy='link-table'`

`@e2e exclude registry contract (provider id, group, requiredApp, storageStrategy) read from IntegrationRegistry and GET /api/integrations, no screen shows these fields; asserted by CalendarProviderTest and LeafProvidersMetadataTest. The Meetings tab it enables is covered by integration-calendar-meetings.spec.ts`

#### Scenario: Provider not enabled when Calendar app is missing

@e2e exclude registry and discovery contract with no screen of its own; asserted by phpunit:Service\Integration\IntegrationRegistryTest::testGetEnabledFiltersDisabledProviders and Capabilities\IntegrationsCapabilityTest::testAvailableReflectsInstalledApp and Controller\IntegrationsControllerDescriptorGoldenTest::testShowAnswersOneDescriptorPerRoleOr404 (a registered provider that is not enabled answers its descriptor with enabled false; only an unregistered id is a 404), Controller\IntegrationsControllerDescriptorGoldenTest::testCapabilityRowsCarryTheSameOperationalFieldsForAdminsOnly (enabled false in the capability row), and Service\Integration\Providers\CalendarProviderTest::testHealthReportsUnavailableWhenNotInstalled (no Calendar app means not enabled)
- **GIVEN** the NC Calendar app is not installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST NOT include the calendar provider
- **AND** `GET /api/integrations/calendar` MUST answer HTTP 200 with the provider's descriptor carrying `enabled: false`
- **AND** the OCS capabilities `integrations` block MUST list `calendar` with `enabled: false` and `available: false`, so a client can tell the integration exists but does not offer it

---

### Requirement: Sidebar Tab

The system SHALL render a `CnCalendarTab` component inside `CnObjectSidebar` when (a) the calendar provider is enabled in the registry AND (b) the object's schema has `calendar` in `linkedTypes` AND (c) the rendering component does not exclude `calendar`.

#### Scenario: Tab appears for schemas with calendar in linkedTypes

- **GIVEN** an object whose schema has `configuration.linkedTypes: ["calendar", "files"]`
- **AND** the user has read access to the object
- **WHEN** `CnObjectSidebar` renders for the object
- **THEN** a tab labeled "Meetings" MUST appear with the Calendar icon
- **AND** the tab MUST contain the linked VEVENTs ordered by date ascending

#### Scenario: Tab hidden for schemas without calendar in linkedTypes

- **GIVEN** an object whose schema has `configuration.linkedTypes: ["files", "notes"]` (calendar absent)
- **WHEN** `CnObjectSidebar` renders for the object
- **THEN** no Meetings tab MUST appear

#### Scenario: Inline meeting creation

- **GIVEN** the Meetings tab is visible
- **WHEN** the user fills the inline form (date, time, summary, attendees) and clicks "Add"
- **THEN** the system MUST POST to `/api/objects/{register}/{schema}/{id}/calendar` with the form data
- **AND** the new VEVENT MUST be created in the user's first writable calendar
- **AND** the X-OPENREGISTER-* properties MUST link the VEVENT to the object
- **AND** the new meeting MUST appear in the tab list without a page reload

#### Scenario: Unlink does not delete the VEVENT

- **GIVEN** a linked meeting in the tab
- **WHEN** the user clicks "Unlink"
- **THEN** the system MUST DELETE the link
- **AND** the VEVENT MUST remain in the user's NC Calendar
- **AND** the meeting MUST disappear from the tab list

---

### Requirement: Widget Across Surfaces

The system SHALL render `CnCalendarCard` for every surface defined in the integration registry. The component SHALL receive `surface` as a prop and render appropriately for each.

#### Scenario: User dashboard surface renders upcoming meetings

- **GIVEN** the user has 12 upcoming meetings linked across various objects
- **WHEN** `CnCalendarCard` renders with `surface='user-dashboard'`
- **THEN** the next 5 upcoming meetings MUST be displayed
- **AND** each MUST link to its object's detail page

#### Scenario: Detail page surface includes create CTA

- **GIVEN** an object with linked meetings
- **WHEN** `CnCalendarCard` renders with `surface='detail-page'` and the object's id
- **THEN** the meeting list MUST be rendered
- **AND** an "Add meeting" CTA MUST be visible

#### Scenario: Single-entity surface renders a chip

- **GIVEN** a VEVENT id `event-uuid-123`
- **WHEN** `CnCalendarCard` renders with `surface='single-entity'` and `entityId='event-uuid-123'`
- **THEN** the component MUST fetch the single VEVENT and render it as a compact chip with date, summary, and status icon

---

### Requirement: Reference-Property Auto-Rendering

When a schema property declares `referenceType: 'calendar'`, frontend form/detail components SHALL render `CnCalendarCard` at `surface='single-entity'` for the referenced VEVENT id.

#### Scenario: Detail grid renders calendar reference inline

- **GIVEN** a schema with property `nextMeeting: { type: 'string', referenceType: 'calendar' }`
- **AND** an object with `nextMeeting: 'event-uuid-456'`
- **WHEN** `CnDetailGrid` renders the object
- **THEN** the `nextMeeting` row MUST contain `CnCalendarCard` with `entityId='event-uuid-456'` and `surface='single-entity'`
- **AND** raw VEVENT id MUST NOT be visible to the user

---

### Requirement: Permission Inheritance

The provider SHALL declare `requiresPermission(): null`. Access to the calendar integration SHALL be governed by (a) read access to the underlying object AND (b) NC Calendar's own access controls on the linked VEVENTs.

#### Scenario: User without object read access does not see meetings

- **GIVEN** a user with no read permission on object `abc-123`
- **WHEN** the user tries `GET /api/objects/{register}/{schema}/abc-123/calendar`
- **THEN** the system MUST return HTTP 403 (object permission denied, before integration check)


#### Scenario: User with object access but restricted calendar still works

- **GIVEN** a user with object read access AND a restricted view of NC Calendar (limited to one calendar)
- **WHEN** the user lists the object's meetings
- **THEN** only meetings on calendars the user can see MUST be returned (NC Calendar enforces this transitively)

### Requirement: Inbound calendar changes refresh the link table (REQ-CAL-INB-001)

The system SHALL listen to the calendar object created, updated, moved and deleted events. For a VEVENT that carries `X-OPENREGISTER-*` properties or whose UID matches a link row, a create SHALL ensure a link row exists (per REQ-CAL-INB-003), an update or move SHALL refresh the cached `summary`, `dtstart`, `dtend`, `location`, `calendarId`, `calendarUri` and `eventUri` of every matching row, and a delete SHALL remove the matching rows.

#### Scenario: Meeting moved in Nextcloud Calendar updates the cached times

- **GIVEN** a link row for event UID `E1` cached with `dtstart` 10:00
- **WHEN** the user drags the event to 14:00 in the Calendar app and the `CalendarObjectUpdatedEvent` fires
- **THEN** the link row's `dtstart`/`dtend` SHALL reflect the new times
- **AND** a consumer reading `getLinkedEvents` SHALL see 14:00 without any rescan

`@e2e exclude backend DAV event listener; asserted via PHPUnit listener tests, no UI surface of its own`

#### Scenario: Event deleted in Nextcloud Calendar removes the link

- **GIVEN** a link row for event UID `E1`
- **WHEN** the VEVENT is deleted in the Calendar app
- **THEN** the link rows for `E1` SHALL be deleted
- **AND** the object's events read SHALL no longer include `E1`

`@e2e exclude backend DAV event listener; asserted via PHPUnit listener tests, no UI surface of its own`

#### Scenario: Tagged event created Calendar-side gains a link row

- **GIVEN** a VEVENT created in the Calendar app carrying `X-OPENREGISTER-REGISTER/SCHEMA/OBJECT` properties
- **WHEN** the `CalendarObjectCreatedEvent` fires
- **THEN** a link row SHALL exist for that object/event pair without any consumer-app action

`@e2e exclude backend DAV event listener; asserted via PHPUnit listener tests, no UI surface of its own`

---

### Requirement: The inbound listeners never get in the calendar's way (REQ-CAL-INB-006)

A listener failure SHALL be logged and SHALL never abort the calendar operation. A VEVENT with neither an `X-OPENREGISTER-*` tag nor a link row SHALL be ignored before it is parsed.

#### Scenario: A failing refresh leaves the calendar save intact

- **GIVEN** a link row for event UID `E1` and a database error while refreshing it
- **WHEN** the user saves `E1` in the Calendar app
- **THEN** the save SHALL succeed and the error SHALL be logged

`@e2e exclude backend DAV event listener; asserted via PHPUnit listener tests, no UI surface of its own`

---

### Requirement: Reverse event-to-objects lookup (REQ-CAL-INB-002)

The system SHALL provide `CalendarLinkMapper::findByEventUid(string $eventUid, ?string $calendarUri = null): array` and a service surface `CalendarLinkService::getObjectsForEvent(string $eventUid, ?string $calendarUri = null): array` returning the link rows (and thereby object UUIDs) attached to a VEVENT. The inbound listeners SHALL use this lookup; it SHALL be scoped by `calendarUri` when provided to disambiguate UID reuse across calendars.

#### Scenario: Listener resolves the objects behind an updated event

- **GIVEN** two objects linked to event UID `E1`
- **WHEN** the update listener processes `E1`
- **THEN** `getObjectsForEvent('E1')` SHALL return both link rows and both SHALL be refreshed

`@e2e exclude mapper/service API; covered by PHPUnit, no UI surface`

---

### Requirement: Linking is idempotent (REQ-CAL-INB-003)

`CalendarLinkService::linkEvent` and `createAndLinkEvent` SHALL NOT create a second row for an identical `(objectUuid, eventUid, calendarUri)` triple: a repeated call SHALL return the existing row unchanged. A migration SHALL deduplicate existing rows (keeping the oldest) and add a unique index on the triple. The HTTP link route (`POST /api/objects/{register}/{schema}/{id}/events/link`) SHALL inherit this behaviour and SHALL respond successfully with the existing link on a repeat.

#### Scenario: Repeated link call returns the existing row

- **GIVEN** an existing link row for object `O1` and event `E1`
- **WHEN** `linkEvent` is called again for the same pair on the same calendar
- **THEN** no new row SHALL be inserted
- **AND** the returned entity SHALL be the existing row

`@e2e exclude service-level idempotency; covered by PHPUnit including the dedup migration`

#### Scenario: Duplicate rows from the past are collapsed by the migration

- **GIVEN** a pre-migration table containing two rows for the same `(objectUuid, eventUid, calendarUri)`
- **WHEN** the migration runs
- **THEN** exactly one row (the oldest) SHALL remain and the unique index SHALL be in place

`@e2e exclude one-time migration; covered by a migration PHPUnit test`

---

### Requirement: Backfill job is registered and enabled by default (REQ-CAL-INB-004)

`BackfillCalendarLinksJob` SHALL be registered as a background job, and the `backfill_calendar_links` app-config flag SHALL default to enabled, so the backfill runs once per instance after upgrade and a re-run inserts nothing. Setting the flag to `no` SHALL be honoured before any scan. The job SHALL scan per seen user and SHALL log inserted and skipped counts.

#### Scenario: Upgrade backfills legacy tagged events

- **GIVEN** an instance upgrading with X-OPENREGISTER-tagged VEVENTs that have no link rows
- **WHEN** the registered backfill job runs after upgrade
- **THEN** link rows SHALL exist for those events with `linkedBy = 'system:backfill'`
- **AND** a second run SHALL insert nothing (all skipped)

`@e2e exclude background job; covered by PHPUnit job tests and occ smoke run in dev`

#### Scenario: Kill switch is honoured

- **GIVEN** app-config `backfill_calendar_links` set to `no`
- **WHEN** the job runs
- **THEN** it SHALL log the skip and scan nothing

`@e2e exclude background job flag guard; covered by PHPUnit`

---

### Requirement: Created events can carry a reminder (REQ-CAL-INB-005)

`CalendarEventService::createEvent` SHALL accept an optional positive integer `reminderMinutesBefore` and SHALL then write a display `VALARM` (`TRIGGER:-PT{n}M`, the summary as description) in the created VEVENT. The read paths SHALL expose it as `reminderMinutesBefore`. Delivering the alarm SHALL stay with the calendar stack; the leaf SHALL NOT dispatch its own notification for it.

#### Scenario: Follow-up created with a reminder rings natively

- **GIVEN** a consumer app creates a follow-up event via the leaf with `reminderMinutesBefore: 30`
- **WHEN** the VEVENT is stored
- **THEN** it SHALL contain a `VALARM` with `TRIGGER:-PT30M`
- **AND** the user's calendar clients SHALL raise the reminder through their native alarm handling
- @e2e exclude covered by tests/Unit/Service/CalendarEvent/VeventCodecTest.php::testAReminderWritesADisplayAlarmThatReadsBack (phpunit)


#### Scenario: No reminder requested, no alarm written

- **GIVEN** `createEvent` is called without `reminderMinutesBefore`
- **WHEN** the VEVENT is stored
- **THEN** it SHALL contain no `VALARM` component
- @e2e exclude covered by tests/Unit/Service/CalendarEvent/VeventCodecTest.php::testNoReminderWritesNoAlarmAndReadsBackNull (phpunit)

