## ADDED Requirements

### Requirement: A report template can read the Nextcloud task store as a data source

A report template SHALL accept a data source of type `tasks`, naming a register and a schema. The
engine SHALL read the Nextcloud tasks (CalDAV VTODO items) linked to objects of that register and
schema as rows with the fields `object`, `status`, `summary`, `due`, `completed` and `created`, and
its `total`, `grouped` (by `object` or `status`) and `entries` sections and its date window (on
`due`, `completed` or `created`) SHALL work over those rows. Only tasks the caller can read SHALL be counted. Without a task store
the section SHALL answer an empty result with a reason instead of an error.

#### Scenario: Tasks are rows of a data source

- **GIVEN** a template with a data source of type `tasks` over a register and schema, and tasks linked to objects of that schema
- **WHEN** it renders for a period
- **THEN** each task SHALL be a row with its object link, status, due date and completed date
- **AND** a `total`, a `grouped` and an `entries` section SHALL count and list those rows
- @e2e exclude {no screen: a report section's data is computed server-side; asserted by ReportTaskCountsTest::testTasksAreRowsOfADataSource and ReportTaskCountsTest::testAnEntriesSectionListsTheTasks}

#### Scenario: Only the caller's readable tasks

- **GIVEN** tasks in a calendar the caller cannot read
- **WHEN** the template renders
- **THEN** those tasks SHALL NOT be counted
- @e2e exclude {no screen: the reader walks only the caller's own calendars through the user task list; asserted by CalendarTaskSourceReaderTest::testTasksLinkedToTheSchemaAreRows}

#### Scenario: No task store, a clear result

- **GIVEN** a Nextcloud without a task store
- **WHEN** a section over a `tasks` source renders
- **THEN** it SHALL answer an empty result with the reason `no task store`, not a server error
- @e2e exclude {no screen: asserted by ReportTaskCountsTest::testNoTaskStoreIsAnEmptyResultWithAReason and CalendarTaskSourceReaderTest::testWithoutATaskListThereIsNoTaskStore}
