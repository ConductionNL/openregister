# Spec delta: Support diagnostics

**Status:** proposed
**Scope:** openregister

## ADDED Requirements

### Requirement: Diagnostics for any logged-in user

`GET /api/support/diagnostics` SHALL answer any logged-in user with
`{"nextcloud": {"version"}, "apps": [{"id", "name", "version"}], "isAdmin"}`.
A non-admin MUST see only the enabled Conduction apps, picked from a maintained
list of current and old fleet app ids. An admin MUST see every enabled app. The
response MUST NOT carry user data.

#### Scenario: A non-admin sees only Conduction apps

- **GIVEN** a logged-in user who is not an admin, on a server with `files`, `openregister` and `pipelinq` enabled
- **WHEN** the user requests `GET /api/support/diagnostics`
- **THEN** the response is 200 with the Nextcloud version, `isAdmin` false, and `apps` listing `openregister` and `pipelinq` with their names and versions, but not `files`
- @e2e exclude {backend contract for the nextcloud-vue report-a-bug dialog, which owns the screen; asserted by phpunit:Service\BugReport\DiagnosticsServiceTest::testReportForANonAdminListsOnlyConductionApps and Controller\SupportDiagnosticsControllerTest::testDiagnosticsForANonAdminAsksForTheConductionReport}

#### Scenario: An admin sees every enabled app

- **GIVEN** a logged-in admin
- **WHEN** the admin requests `GET /api/support/diagnostics`
- **THEN** the response is 200 with `isAdmin` true and `apps` listing every enabled app, sorted by id
- @e2e exclude {backend contract for the nextcloud-vue report-a-bug dialog; asserted by phpunit:Service\BugReport\DiagnosticsServiceTest::testReportForAnAdminListsEveryEnabledApp and the Newman collection openregister-support-diagnostics}

### Requirement: Redacted log excerpt for administrators

`GET /api/support/log?requestIds=a,b&minutes=15&limit=50` SHALL be served to
administrators only. The admin check MUST run in the controller before any
parameter or log line is read. The endpoint SHALL read the Nextcloud log through
Nextcloud's own file log reader and answer
`{"lines": [{"time", "level", "app", "message", "reqId"}]}`, newest first.
`requestIds` MUST be at most 20 alphanumeric ids; `minutes` and `limit` MUST be
positive integers and SHALL be capped at 60 and 200.

#### Scenario: A non-admin is refused before any read

- **GIVEN** a logged-in user who is not an admin
- **WHEN** the user requests `GET /api/support/log`
- **THEN** the response is 403 and no log line is read
- @e2e exclude {admin-only backend endpoint with no screen in this app; asserted by phpunit:Controller\SupportLogControllerTest::testLogForANonAdminIsForbiddenBeforeAnyRead}

#### Scenario: Lines are filtered by request id and time window

- **GIVEN** an admin and a log holding lines of requests `abc` and `def`
- **WHEN** the admin requests `GET /api/support/log?requestIds=abc&minutes=15&limit=50`
- **THEN** only lines of request `abc` from the last 15 minutes are returned, at most 50
- @e2e exclude {admin-only backend endpoint; asserted by phpunit:Service\BugReport\SupportLogServiceTest::testLinesFiltersByRequestIdAndReturnsOnlyTheContractFields and ::testLinesAppliesTheTimeWindowAndTheLimit}

#### Scenario: Invalid parameters are refused

- **GIVEN** an admin
- **WHEN** the admin requests `GET /api/support/log?requestIds=../etc/passwd`
- **THEN** the response is 400 with `{"error": "invalid_request_ids"}`, and a non-numeric `minutes` or `limit` answers 400 with `invalid_number`
- @e2e exclude {admin-only backend endpoint; asserted by phpunit:Service\BugReport\LogQueryParserTest::testParseRefusesInvalidParameters and Controller\SupportLogControllerTest::testLogWithInvalidRequestIdsIsABadRequest}

#### Scenario: A missing log answers an empty list

- **GIVEN** an admin on a server whose log file does not exist or that logs to syslog
- **WHEN** the admin requests `GET /api/support/log`
- **THEN** the response is 200 with `{"lines": []}`
- @e2e exclude {admin-only backend endpoint; asserted by phpunit:Service\BugReport\NextcloudLogReaderTest::testNewestEntriesIsEmptyWhenTheLogFileIsMissing}

### Requirement: Log messages are redacted on the server

Every returned message SHALL be redacted before it leaves the server: email
addresses, IPv4 and IPv6 addresses, the uid and display name of the requesting
admin and of the entry's user, credentials (`Authorization` headers, `Bearer` and
`Basic` values, values after keys such as `password=`, `token=`, `secret=`,
`api_key=`), hex strings of 32 or more characters, base64-like strings of 40 or
more characters, and absolute paths under the data directory. The message SHALL
be cut at 500 characters after redaction. The raw entry, its user, URL, remote
address, user agent and exception trace MUST NOT be returned.

#### Scenario: Personal data and secrets are replaced

- **GIVEN** a log line `alice (Alice Admin) login from 10.0.0.1 password=hunter2 mail alice@example.nl file /var/www/data/alice/files/a.pdf`
- **WHEN** an admin reads it through `GET /api/support/log`
- **THEN** the message reads `[user] ([user]) login from [ip] password=[redacted] mail [email] file [datadir]`
- @e2e exclude {admin-only backend endpoint; asserted by phpunit:Service\BugReport\LogMessageRedactorTest::testRedactReplacesEachKindOfSecret and ::testRedactReplacesUserIdsAndDisplayNames, and SupportLogServiceTest::testLinesRedactsUsersAndTruncatesTheMessage}
