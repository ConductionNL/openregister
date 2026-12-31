## MODIFIED Requirements

### Requirement: The report says what needs attention and what each source delivered

The connection report mail SHALL list first what needs attention: a connection with status `error`, `unavailable` or `limited`, or `simulated` where the connection is not reported-only; a synchronization with a failed run in the lookback; a synchronization that ran in the previous window and not in this one; and a run still `running` after 6 hours. It SHALL then list per synchronization the runs, succeeded, failed, found, created, updated and invalid counts, and then every connection by app with its status. A synchronization is named by its id, as the template's grouped sections key it. The subject SHALL state the number needing attention. A CSV with the same rows SHALL be attached, formula-safe. A read cap that was hit SHALL be stated in the mail. A source's credentials SHALL NOT appear in the mail. These figures and rows SHALL be the render of the report template `connection-health-report` on the report engine, shipped in openregister's register configuration, so the report's exports and schedules are the engine's and the reader's rights limit what is counted.

#### Scenario: administrators read a morning with one failing pull

- **GIVEN** yesterday synchronization "Publicaties uit Zaaksysteem" ran 24 times, 2 of them failed with "401 Unauthorized", and connection `llm` of Open Register reports `unavailable`
- **WHEN** the daily connection report runs at 07:00
- **THEN** the administrators receive "Connection report {date}: 2 need attention"
- **AND** the first part lists the failing synchronization and the `llm` connection with its status message
- **AND** the runs part shows 24 runs, 22 succeeded and 2 failed for that synchronization, with the attached CSV holding the engine's csv render of the same template
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Connection\ConnectionHealthTemplateMailTest::testTheLinesKeepTheOldOrder

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of `app_connection` and `synchronization_run` objects in register `integriq`, and the report the current `ConnectionHealthReportBuilder` produces for it
- **WHEN** the template `connection-health-report` renders through the engine for the same lookback
- **THEN** the attention rows, the attention count, the runs per source and the connections by app equal the old output, or this change names each deliberate difference
- @e2e exclude parity of two server-side renders with no screen of its own; asserted by the parity unit test this change adds

#### Scenario: The schedule and the exports read the engine

- **GIVEN** a scheduled report of kind `connection-health`
- **WHEN** it runs, or an administrator asks the engine for `connection-health-report` as json, csv, xlsx, ods, html or pdf
- **THEN** the mail's subject, parts and CSV come from the engine render of `connection-health-report`, and the user's read rights limit what is counted
- @e2e exclude behaviour with no screen of its own; asserted by the scheduled-report unit test this change adds

#### Scenario: The app's own report code is gone

- **GIVEN** openregister main after this change
- **WHEN** the tree is searched for `ConnectionHealthReportBuilder`, `ConnectionHealthReportWriter` and `ConnectionHealthReport`
- **THEN** they no longer exist, and the `connection-health` run answers from the engine render
- @e2e exclude a property of the source tree, not of behaviour
