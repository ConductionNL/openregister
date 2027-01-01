# scheduled-report-jobs Specification

## Purpose
TBD - created by archiving change scheduled-report-jobs. Update Purpose after archive.

## Requirements

### Requirement: The system MUST support configuring a recurring scheduled report
Users SHALL be able to create a `ScheduledReport` naming a register, optional schema, opaque filter set (the same shape export endpoints accept), export format (`csv`, `excel`, or `pdf` — validated against `ExportService`'s supported set), a simple schedule (`daily`, `weekly`, or `monthly` plus an hour, no cron expressions), a delivery folder, a delivery mode (`files`, `email`, or `both`; default `files`), an optional list of up to 20 recipient email addresses (each validated as a syntactically correct address at create/update time; when empty, delivery defaults to the owner's own Nextcloud email address, resolved at run time), and an enabled flag. `csv` format SHALL require a specific schema (mirroring `ExportService::exportToCsv()`'s own single-schema requirement). `weekly` SHALL require a day-of-week and `monthly` a day-of-month. Invalid combinations SHALL be rejected at create/update time with HTTP 422, not deferred to the next scheduled run — this now also covers an unsupported `deliveryMode` value, a non-array `recipients` payload, more than 20 recipients, and any syntactically invalid recipient address.

#### Scenario: Create a valid weekly CSV scheduled report
- **GIVEN** a user has read access to register `meldingen-register` and schema `meldingen`
- **WHEN** they call `POST /api/scheduled-reports` with `{name, registerId, schemaId, format: "csv", scheduleType: "weekly", scheduleHour: 8, scheduleDayOfWeek: 0}`
- **THEN** the system creates a `ScheduledReport` owned by the caller with `enabled: true` and `lastRunAt: null`
- **AND** `deliveryMode` defaults to `"files"` and `recipients` defaults to `[]` — identical behaviour to before this change
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceValidationTest::testValidCsvWeeklyReportIsCreated and ScheduledReportServiceRecipientsValidationTest::testDefaultDeliveryModeIsFiles}

#### Scenario: CSV format without a schema is rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with `format: "csv"` and no `schemaId`
- **THEN** the system returns HTTP 422 with an error explaining CSV export requires a specific schema
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceValidationTest::testCsvWithoutSchemaIsRejected}

#### Scenario: Unsupported format is rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with `format: "json"` (or any value outside `csv|excel|pdf`)
- **THEN** the system returns HTTP 422 identifying the allowed format set
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceValidationTest::testUnsupportedFormatIsRejected}

#### Scenario: Weekly schedule without a day-of-week is rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with `scheduleType: "weekly"` and no `scheduleDayOfWeek`
- **THEN** the system returns HTTP 422
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceValidationTest::testWeeklyWithoutDayOfWeekIsRejected}

#### Scenario: Create a report with email delivery and explicit recipients
- **GIVEN** a user has read access to register `meldingen-register` and schema `meldingen`
- **WHEN** they call `POST /api/scheduled-reports` with `deliveryMode: "both"` and `recipients: ["a@example.com", "b@example.com"]`
- **THEN** the system creates a `ScheduledReport` with `deliveryMode: "both"` and both recipients stored
- **AND** `GET /api/scheduled-reports/{id}` returns both fields unchanged
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testCreateForwardsDeliveryModeAndRecipients and ScheduledReportServiceRecipientsValidationTest::testValidRecipientListIsAccepted}

#### Scenario: Unsupported delivery mode is rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with `deliveryMode: "sms"` (or any value outside `files|email|both`)
- **THEN** the system returns HTTP 422 identifying the allowed delivery-mode set
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceRecipientsValidationTest::testUnsupportedDeliveryModeIsRejected and ScheduledReportsControllerTest::testCreateReturns422WhenDeliveryValidationFails}

#### Scenario: Invalid recipient email address is rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with `recipients: ["not-an-email"]`
- **THEN** the system returns HTTP 422 and no report is created
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceRecipientsValidationTest::testInvalidEmailAddressIsRejected and ScheduledReportsControllerTest::testUpdateReturns422WhenRecipientValidationFails}

#### Scenario: Recipients over the cap are rejected
- **WHEN** a user calls `POST /api/scheduled-reports` with 21 recipient addresses
- **THEN** the system returns HTTP 422 identifying the 20-address cap
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceRecipientsValidationTest::testRecipientsOverTheCapAreRejected and ScheduledReportServiceRecipientsValidationTest::testRecipientsAtTheCapAreAccepted}

#### Scenario: Update without sending recipients preserves the existing list
- **GIVEN** a report was created with `recipients: ["a@example.com"]`
- **WHEN** its owner calls `PUT /api/scheduled-reports/{id}` with `{name: "Renamed"}` (no `recipients` key)
- **THEN** the updated report's `recipients` remains `["a@example.com"]`
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportServiceRecipientsValidationTest::testUpdatePreservesRecipientsWhenNotSent}

### Requirement: The system MUST run due scheduled reports on an hourly catch-up-safe cadence
`ScheduledReportJob` (an hourly `TimedJob`) SHALL, on each run, load every enabled `ScheduledReport` and execute those that are due. A report is due when it has never run (`lastRunAt` is null) or when the elapsed time since `lastRunAt` is at least as long as its schedule period (`daily` = 24h, `weekly` = 7 days, `monthly` = 30 days). This SHALL be catch-up-safe: if the job did not run for an extended period, every report whose period has elapsed SHALL run on the next tick rather than waiting for its next nominal occurrence. Disabled reports SHALL never run.

#### Scenario: Daily report is due after 24 hours
- **GIVEN** a `daily` scheduled report last ran 25 hours ago
- **WHEN** `ScheduledReportJob` runs
- **THEN** the report is executed and `lastRunAt` is updated to the current time
- @e2e exclude {no screen: when a report is due is decided by the background job; asserted by ScheduledReportServiceDueTest::testDailyReportDueAfter24Hours}

#### Scenario: Daily report is not due before 24 hours
- **GIVEN** a `daily` scheduled report last ran 2 hours ago
- **WHEN** `ScheduledReportJob` runs
- **THEN** the report is skipped and `lastRunAt` is unchanged
- @e2e exclude {no screen: when a report is due is decided by the background job; asserted by ScheduledReportServiceDueTest::testDailyReportNotDueBefore24Hours}

#### Scenario: Weekly and monthly reports use their own periods
- **GIVEN** a `weekly` report last ran 8 days ago and a `monthly` report last ran 20 days ago
- **WHEN** `ScheduledReportJob` runs
- **THEN** the weekly report executes (period elapsed) and the monthly report is skipped (period not yet elapsed)
- @e2e exclude {no screen: when a report is due is decided by the background job; asserted by ScheduledReportServiceDueTest::testWeeklyReportDueAfter7Days, testWeeklyReportNotDueBefore7Days, testMonthlyReportDueAfter30Days and testMonthlyReportNotDueBefore30Days}

#### Scenario: Never-run report is always due
- **GIVEN** a scheduled report with `lastRunAt: null`
- **WHEN** `ScheduledReportJob` runs
- **THEN** the report executes regardless of its schedule type or hour
- @e2e exclude {no screen: when a report is due is decided by the background job; asserted by ScheduledReportServiceDueTest::testNeverRunReportIsAlwaysDue}

#### Scenario: Disabled report never runs
- **GIVEN** a `daily` scheduled report with `enabled: false` and `lastRunAt` 30 days in the past
- **WHEN** `ScheduledReportJob` runs
- **THEN** the report is not executed
- @e2e exclude {no screen: when a report is due is decided by the background job; asserted by ScheduledReportServiceDueTest::testDisabledReportIsNeverDue, ScheduledReportServiceDueTest::testDisabledReportNeverRunIsStillNotDue and ScheduledReportJobTest::testNotDueReportsAreSkipped}

#### Scenario: Catch-up after downtime runs all elapsed reports
- **GIVEN** three enabled reports (daily, weekly, monthly), all with `lastRunAt` more than their respective periods in the past because the background job did not run for several days
- **WHEN** `ScheduledReportJob` finally runs
- **THEN** all three reports execute in the same pass
- @e2e exclude {no screen: when a report is due is decided by the background job after downtime, which a browser cannot stage; asserted by ScheduledReportServiceDueTest::testCatchUpAfterDowntimeAllElapsedReportsAreDue}

### Requirement: Scheduled report execution enforces the owner's RBAC and multi-tenancy scope
`ScheduledReportService::runOne()` SHALL execute the export as the report's owning user — not as an elevated system principal — so `ExportService` applies exactly the RBAC and multi-tenancy filtering that owner would see interactively. This SHALL use session impersonation (`IUserSession::setUser()`) scoped to the single run and restored afterward, never a privilege-escalating system-context bypass.

#### Scenario: Scheduled report only exports data its owner can see
- **GIVEN** a scheduled report owned by a user who belongs to organisation `gemeente-utrecht`
- **AND** the target register/schema also contains objects belonging to organisation `gemeente-amsterdam`
- **WHEN** the report runs
- **THEN** the exported file contains only `gemeente-utrecht` objects
- **AND** the previously-active session user (if any) is restored after the run completes
- @e2e exclude {no screen: the rows a run exports are decided inside the background job, as its owner; asserted by ScheduledReportServiceRunOneTest::testSessionIsSwappedToOwnerAndRestoredAfterRun and ScheduledReportServiceProfileRunTest::testAScheduledExportRunsAsItsOwner}

### Requirement: Scheduled report execution delivers to the owner's Files and notifies them
On successful execution, the generated export SHALL be written into the report owner's Nextcloud Files under the configured delivery folder (default `Reports/`), with a filename including the current date, and the owner SHALL receive a Nextcloud notification linking to the delivery location. Folder paths SHALL be sanitized against path traversal (leading slashes stripped, `..` segments rejected) the same way `ReportRenderJob::writeToFiles()` already does.

#### Scenario: Successful run delivers file and notifies
- **GIVEN** an enabled, due scheduled report for schema `meldingen`, format `csv`, delivery folder `Reports/`
- **WHEN** `ScheduledReportJob` executes it
- **THEN** a file named `meldingen_<current-date>.csv` is created under the owner's `Reports/` folder in Nextcloud Files
- **AND** the owner receives a Nextcloud notification referencing the report and the delivery location
- @e2e exclude a background job with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ScheduledReportServiceRunOneTest::testSuccessfulRunSetsSuccessStatusAndNotifies (a new file in the owner's Reports folder, status success, one notification; seen red with the notification not sent), the dated file name by ScheduledReportServiceFilenameTest::testTheFormatNamesTheExtension (it is built from the report's name)
- **AND** the report's `lastRunAt` is updated and `lastStatus` is set to `success`

#### Scenario: Delivery folder path traversal is rejected
- **GIVEN** a scheduled report whose stored `deliveryFolder` contains `../../etc`
- **WHEN** the report runs
- **THEN** the system rejects the delivery folder, does not write any file outside the owner's home, logs the rejection, and marks the run as failed
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ScheduledReportServiceFilenameTest::testAPathTraversalInTheDeliveryFolderIsRejected

### Requirement: Row-cap failures and unexpected errors mark the report failed without retry-looping, isolated per report
When `ExportService` throws `ExportTooLargeException` (or any other exception) during a scheduled run, `ScheduledReportService::runOne()` SHALL catch it, set `lastStatus = failed` with a human-readable `lastError`, and send the owner a failure notification — without re-throwing and without immediately re-attempting the run. `ScheduledReportJob` SHALL isolate each report's execution so that one report's failure does not prevent any other enabled, due report in the same pass from running.

#### Scenario: Export too large marks the report failed, not retried
- **GIVEN** a scheduled `pdf` report whose matching object count exceeds `ExportService::MAX_PDF_EXPORT_ROWS`
- **WHEN** the report runs
- **THEN** `ExportTooLargeException` is caught, `lastStatus` is set to `failed` with a `lastError` mentioning the row count and limit
- **AND** the owner receives a failure notification
- **AND** the job does not immediately re-attempt the same report in the same pass
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ScheduledReportServiceRunOneTest::testExportTooLargeMarksFailedAndNotifiesWithoutThrowing

#### Scenario: One report's failure does not block the others
- **GIVEN** two enabled, due scheduled reports, A and B, where executing A raises an unexpected exception
- **WHEN** `ScheduledReportJob` runs
- **THEN** A is marked `lastStatus: failed`
- **AND** B still executes and, if successful, is marked `lastStatus: success`
- @e2e exclude {no screen: isolation inside one pass of the background job, and an unexpected exception cannot be provoked from a browser; asserted by ScheduledReportJobTest::testOneReportFailingDoesNotBlockTheOther and ScheduledReportJobLogGoldenTest::testMixedPass}

### Requirement: The system MUST provide owner-scoped REST CRUD with admin visibility
`ScheduledReportsController` SHALL expose `GET /api/scheduled-reports` (own reports; an admin caller additionally sees all reports via `?all=true`), `GET /api/scheduled-reports/{id}`, `POST /api/scheduled-reports`, `PUT /api/scheduled-reports/{id}`, and `DELETE /api/scheduled-reports/{id}`. Every read/write on an existing report SHALL be rejected with 403 (or 404, to avoid confirming existence) unless the caller owns the report or is a Nextcloud administrator.

#### Scenario: Owner can manage their own report
- **WHEN** a user calls `GET`, `PUT`, or `DELETE` on a scheduled report they own
- **THEN** the request succeeds
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testIndexReturnsOwnReports, testOwnerCanShowOwnReport, testOwnerCanDeleteOwnReport and ScheduledReportServiceWriteGoldenTest::testUpdate}

#### Scenario: Non-owner cannot access another user's report
- **GIVEN** scheduled report `42` is owned by user `alice`
- **WHEN** user `bob` (not an admin) calls `GET /api/scheduled-reports/42`, `PUT /api/scheduled-reports/42`, or `DELETE /api/scheduled-reports/42`
- **THEN** the system returns 403 or 404, and the report is unchanged
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testNonOwnerCannotShowAnotherUsersReport, testNonOwnerCannotUpdateAnotherUsersReport and testNonOwnerCannotDeleteAnotherUsersReport}

#### Scenario: Admin can list all reports
- **GIVEN** reports exist owned by several different users
- **WHEN** an administrator calls `GET /api/scheduled-reports?all=true`
- **THEN** the response includes reports owned by every user
- **AND** a non-admin caller passing `?all=true` still only sees their own reports
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testAdminCanListAllReports and testNonAdminAllParamStillOnlySeesOwnReports}

### Requirement: The system MUST support immediate execution via a queued run-now action
`POST /api/scheduled-reports/{id}/run-now` SHALL trigger an immediate execution of the identified scheduled report, subject to the same ownership/admin gate as the other write endpoints. The export SHALL run asynchronously via a queued background job (`ScheduledReportRunNowJob`, dispatched through `IJobList::add()`) — the HTTP request SHALL NOT block on `ExportService` execution and SHALL return before the export completes.

#### Scenario: Run-now queues the job and returns immediately
- **WHEN** the report's owner calls `POST /api/scheduled-reports/{id}/run-now`
- **THEN** the system queues `ScheduledReportRunNowJob` with the report id via `IJobList::add()`
- **AND** returns HTTP 202 without waiting for the export to complete
- **AND** the export executes via the same `ScheduledReportService::runOne()` logic the hourly job uses, without re-checking due-ness
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testRunNowQueuesJobAndReturns202WithoutCallingExportInline and ScheduledReportRunNowJobTest::testRunsTheNamedReport}

#### Scenario: Run-now respects ownership
- **GIVEN** scheduled report `42` is owned by user `alice`
- **WHEN** user `bob` (not an admin) calls `POST /api/scheduled-reports/42/run-now`
- **THEN** the system returns 403 or 404 and no job is queued
- @e2e exclude {no screen: a scheduled report is made and managed over /api/scheduled-reports, the UI has no form for it; asserted by ScheduledReportsControllerTest::testRunNowRespectsOwnership}

### Requirement: Scheduled report execution MUST support email delivery of the export, isolated from Files delivery
When a report's `deliveryMode` includes `email`, `ScheduledReportService::runOne()` SHALL, after generating the export, send it via `OCP\Mail\IMailer` using a Nextcloud email template whose heading is the report name and whose body states the source register/schema, schedule, and exported row count. The export file SHALL be attached when its size is under 10MB. When the export exceeds that cap, the attachment SHALL be omitted and, if the export was not already delivered to Files this pass, it SHALL be delivered to Files as a fallback so the data is never silently lost — the email body SHALL note the omission and reference the Files location instead. A given run SHALL deliver to Files at most once regardless of `deliveryMode`/size combination.

A failure in the email leg SHALL NOT undo, hide, or fail an already-successful Files leg: when `deliveryMode` is `both` and Files delivery succeeds but the email leg fails, `lastStatus` SHALL be set to a distinct value `email_failed` (not `failed`) with the failure reason recorded in `lastError`, and the owner SHALL still be notified that the report was delivered (with the email failure noted). When `deliveryMode` is `email` only and the email leg fails, nothing was delivered and `lastStatus` SHALL be `failed`, matching the existing single-channel all-or-nothing semantics. `ScheduledReportJob`'s per-report batch isolation is unaffected — each report's Files/email outcome is independent of every other report in the same pass.

Recipients resolve to the report's configured `recipients` list when non-empty, otherwise to the owning user's own Nextcloud email address (`IUserManager`/`IUser::getEMailAddress()`). When neither a configured recipient nor an owner email address is available, the email leg SHALL fail with a reason describing the missing recipient, participating in the isolation rules above like any other email-leg failure.

#### Scenario: Both-mode delivery succeeds via Files and email
- **GIVEN** an enabled, due scheduled report with `deliveryMode: "both"` and a small (under 10MB) export
- **WHEN** `ScheduledReportService::runOne()` executes it
- **THEN** the export is written to the owner's configured Files folder
- **AND** an email is sent to the resolved recipients with the export file attached
- **AND** `lastStatus` is set to `success`
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testBothModeDeliversFilesAndEmail

#### Scenario: Email-only mode never touches Files
- **GIVEN** an enabled, due scheduled report with `deliveryMode: "email"`
- **WHEN** it runs successfully
- **THEN** no Files write is attempted
- **AND** the owner-resolved or configured recipients receive the export by email
- **AND** `lastStatus` is set to `success`
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testEmailModeSendsEmailAndSkipsFiles and Service\ScheduledReportServiceEmailDeliveryTest::testDefaultRecipientIsOwnerEmailWhenNoneConfigured

#### Scenario: Oversize export omits the attachment and falls back to Files with a link
- **GIVEN** a scheduled report with `deliveryMode: "email"` whose rendered export exceeds the 10MB attachment cap
- **WHEN** the report runs
- **THEN** the export is written to the owner's Files as a fallback (even though `deliveryMode` is `email` only)
- **AND** the delivery email is sent without the export attached, its body noting the size and referencing the Files location
- **AND** `lastStatus` is set to `success`
- @e2e exclude a scheduled run with a 10MB export and a mail transport has no screen to observe; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testEmailModeOversizeFallsBackToFilesWithoutAttachment (written to Files once, sent without an attachment, the body names the limit and the Files location, lastStatus success)

#### Scenario: Both-mode oversize export does not double-write Files
- **GIVEN** a scheduled report with `deliveryMode: "both"` whose rendered export exceeds the 10MB attachment cap
- **WHEN** the report runs
- **THEN** the export is written to Files exactly once (by the Files leg; the email leg's fallback is skipped since it was already delivered)
- **AND** the delivery email is sent without the export attached
- @e2e exclude covered by tests/Unit/Service/ScheduledReportServiceEmailDeliveryTest.php::testBothModeOversizeDoesNotDoubleWriteFiles (phpunit)

#### Scenario: Email leg failure under both mode is isolated from a successful Files leg
- **GIVEN** a scheduled report with `deliveryMode: "both"` and `IMailer::send()` throwing (e.g. SMTP unreachable)
- **WHEN** the report runs
- **THEN** the export is still written to the owner's Files
- **AND** `lastStatus` is set to `email_failed` (not `failed`), with `lastError` describing the email failure
- **AND** the owner is notified that the report was delivered, with a note that email delivery failed
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testEmailFailureIsIsolatedWhenFilesSucceeds

#### Scenario: Email-only leg failure marks the report failed
- **GIVEN** a scheduled report with `deliveryMode: "email"` and `IMailer::send()` throwing
- **WHEN** the report runs
- **THEN** nothing was delivered
- **AND** `lastStatus` is set to `failed` with the email failure reason in `lastError`
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testEmailOnlyFailureMarksReportFailedWithoutTouchingFiles

#### Scenario: Recipients default to the owner's own email address
- **GIVEN** a scheduled report with `deliveryMode: "email"` and an empty `recipients` list, owned by a user with a Nextcloud email address on file
- **WHEN** the report runs
- **THEN** the delivery email is sent to the owner's own email address
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testDefaultRecipientIsOwnerEmailWhenNoneConfigured

#### Scenario: Owner without an email address and no configured recipients fails the email leg
- **GIVEN** a scheduled report with `deliveryMode: "email"`, an empty `recipients` list, and an owner with no email address on file
- **WHEN** the report runs
- **THEN** the email leg fails with a reason describing the missing recipient, without ever calling `IMailer::send()`
- **AND**, if `deliveryMode` were `both` instead, the Files leg would still succeed and `lastStatus` would be `email_failed`
- @e2e exclude a background job's delivery with no screen of its own; asserted by phpunit:Service\ScheduledReportServiceEmailDeliveryTest::testOwnerWithoutEmailAndNoRecipientsFailsEmailOnlyMode and Service\ScheduledReportServiceEmailDeliveryTest::testOwnerWithoutEmailStillDeliversFilesUnderBothMode

### Requirement: The delivered-notification wording MUST cover every delivery mode without a new notification subject
`Notifier::prepareScheduledReportDelivered()` SHALL render mode-aware wording for the existing `scheduled_report_delivered` subject: Files-only wording for `deliveryMode: files` (unchanged from `scheduled-report-jobs`), email-only wording (no Files action link) for `deliveryMode: email`, and combined wording for `deliveryMode: both`. When the run's outcome carried an email failure reason (`lastStatus: email_failed`), the parsed message SHALL append a note describing the email failure. No new notification subject SHALL be introduced for any of these cases.

#### Scenario: Delivered notification for both mode mentions Files and email
- **GIVEN** a `scheduled_report_delivered` notification with `mode: "both"`
- **WHEN** `Notifier::prepare()` renders it
- **THEN** the parsed message references both the Files folder/filename and that the report was emailed
- **AND** the notification includes the "Open Files" action
- @e2e exclude a notification's wording, rendered with no screen of its own; asserted by phpunit:Notification\NotifierRenderGoldenTest::testEverySubjectRendersAsRecorded (golden case scheduled_report_delivered/full, mode both: the message names the folder and file and says it was emailed, with the Open files action)

#### Scenario: Delivered notification with a failed email leg includes a note
- **GIVEN** a `scheduled_report_delivered` notification with `mode: "both"` and a non-null `emailFailureReason`
- **WHEN** `Notifier::prepare()` renders it
- **THEN** the parsed message includes a note stating email delivery failed, alongside the successful Files delivery wording
- @e2e exclude a notification's wording, rendered with no screen of its own; asserted by phpunit:Notification\NotifierRenderGoldenTest::testEverySubjectRendersAsRecorded (golden case scheduled_report_delivered/full, mode both with emailFailureReason: the message adds the email-failure note beside the Files wording)

### Requirement: A scheduled report can be a daily connection health report

A scheduled report SHALL carry a `kind`, `export` by default, which keeps today's behaviour. Kind `connection-health` SHALL need no register or schema, SHALL deliver by e-mail, and SHALL be created or changed only by administrators. Its run SHALL read, as its owner, the `app_connection` rows and the `synchronization_run` rows started within the lookback (24 hours by default) from register `integriq`, with the synchronizations and sources those runs name, each read bounded. When register `integriq` does not exist, the run SHALL be recorded as failed with that reason and no mail SHALL be sent.

#### Scenario: an administrator switches the daily report on

- **GIVEN** a functional administrator on the Connections page at `/settings/connections` with integriq installed
- **WHEN** they choose "Daily report by e-mail", pick "All administrators" and 07:00, and save
- **THEN** a scheduled report of kind `connection-health` exists with schedule `daily` and recipients `@admins`

#### Scenario: a caseworker cannot create the kind

- **GIVEN** a signed-in caseworker who is not an administrator
- **WHEN** they call `POST /api/scheduled-reports` with `kind` `connection-health`
- **THEN** the response is 403 and no report is created
- @e2e exclude {a controller refusal with no screen of its own; asserted by phpunit:Notifications\Controller\ScheduledReportsControllerRefusalsTest::testANonAdministratorMayNotCreateAConnectionReport (403 with the forbidden message, the service create is never called)}

#### Scenario: no integriq, no false all clear

- **GIVEN** a connection report schedule and an instance where integriq was removed
- **WHEN** the report runs
- **THEN** the run is recorded as failed with "integriq is not installed, so there are no connection rows to report on"
- **AND** no mail is sent
- @e2e exclude {a background run with no screen of its own, and CI cannot remove integriq from a running instance; asserted by phpunit:Service\ScheduledReportConnectionHealthRunTest::testNoIntegriqFailsWithoutAMail (status failed with that sentence, the mailer never sends; mutation: recording the caught failure as a success turns it red)}

### Requirement: The report says what needs attention and what each source delivered

The connection report mail SHALL list first what needs attention: a connection with status `error`, `unavailable` or `limited`, or `simulated` where the connection is not reported-only; a synchronization with a failed run in the lookback; a synchronization that ran in the previous window and not in this one; and a run still `running` after 6 hours. It SHALL then list per source system the runs, succeeded, failed, found, created, updated and invalid counts and the last finish, and then every connection by app with its status. The subject SHALL state the number needing attention. A CSV with the same rows SHALL be attached, formula-safe. A read cap that was hit SHALL be stated in the mail. A source's credentials SHALL NOT appear in the mail.

#### Scenario: administrators read a morning with one failing pull

- **GIVEN** yesterday synchronization "Publicaties uit Zaaksysteem" ran 24 times, 2 of them failed with "401 Unauthorized", and connection `llm` of Open Register reports `unavailable`
- **WHEN** the daily connection report runs at 07:00
- **THEN** the administrators receive "Connection report {date}: 2 need attention"
- **AND** the first part lists the failing synchronization with its message and the `llm` connection with its status message
- **AND** the runs table shows 24 runs, 22 succeeded and 2 failed for that source, with the attached CSV holding the same rows
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Connection\ConnectionHealthReportBuilderTest::testAMorningWithOneFailingPull

### Requirement: A quiet day can stay quiet

With the option `onlyWhenAttention`, a connection report run with nothing needing attention SHALL send no mail and SHALL be recorded as a success with "Nothing needed attention; no mail sent".

#### Scenario: nothing failed, nothing sent

- **GIVEN** a connection report with "Only when something needs attention" on, and a day where every connection is configured and every run succeeded
- **WHEN** the report runs
- **THEN** no mail is sent and the run record says nothing needed attention
- @e2e exclude {a background run with no screen of its own; asserted by phpunit:Service\ScheduledReportConnectionHealthRunTest::testAQuietDaySendsNothing (status success with "Nothing needed attention; no mail sent", the mailer never sends; mutation: ignoring the quiet flag turns it red)}

### Requirement: A report can go to all administrators

A scheduled report's recipients SHALL accept the token `@admins`, which SHALL expand at run time to the e-mail addresses of the members of Nextcloud's `admin` group. Members without an address SHALL be skipped and named in the run record. The expanded list SHALL respect the cap of 20 recipients, and an overflow SHALL be named in the run record.

#### Scenario: a new administrator is included without editing the report

- **GIVEN** a connection report addressed to `@admins`, and an administrator added to the `admin` group yesterday
- **WHEN** the report runs today
- **THEN** that administrator receives the mail
- @e2e exclude {a background run that sends mail, with no screen of its own; asserted by phpunit:Service\ScheduledReportConnectionHealthRunTest::testAdminsAreMailedAndSkippedOnesNamed (the admin group is read when the report runs and its member with an address is the message's recipient; mutation: sending to a stale list instead of the expanded one turns it red)}
