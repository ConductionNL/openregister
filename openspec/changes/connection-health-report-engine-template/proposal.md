# The connection health report as a report template on the engine

## Why

The daily connection health report (scheduled report kind `connection-health`) is assembled by its own code: `ConnectionHealthReportBuilder` reads the rows, `ConnectionAttentionRules` decides what needs attention and `ConnectionHealthReportWriter` writes the subject, the mail lines and the CSV. Ruben decided on 25 Dec 2026 that openregister's own platform reports move onto the report engine, so their figures are computed, exported and scheduled in one place (story #17189, epic ConductionNL/.github#1208). The engine's conditional counts and row lists (#17163) are merged, so the report's figures can be expressed as a template.

## What changes

- **The rows are read where they already are.** Unlike the hardening controls, the report's input is register data: the `app_connection` and `synchronization_run` objects in register `integriq`, with the synchronizations and sources those runs name. The template reads them as objects, so no new data source is needed and the reader's own rights limit what is counted. Only a source's `name` is read, never its configuration, as today.
- The lookback (24 hours by default) is the template's period. The window of the same length before it is the template's comparison period.
- openregister's register configuration ships the template `connection-health-report`, owned by openregister, with these sections:
  - `attention`: a row list of what needs attention, with the four rules the report applies today: a connection with status `error`, `unavailable` or `limited`, or `simulated` where it is not reported-only; a synchronization with a failed run in the lookback; a synchronization that ran in the comparison period and not in the lookback; a run still `running` after 6 hours. Each is a condition on the engine (`ReportCondition`), not app code.
  - `attention-count`: the count of those rows, which the mail subject states.
  - `runs-per-source`: one row per source system with runs, succeeded, failed, found, created, updated and invalid counts and the last finish.
  - `connections`: every connection by app with its status.
- The CSV attachment becomes the engine's csv writer on the same render, which is formula-safe already. The read caps (1,000 connections, 5,000 runs, 1,000 names) become the template's row limits, and a hit cap is stated in the render as today.
- Scheduled report kind `connection-health` keeps its kind, schedule, recipients and admin-only rule, and its run renders `connection-health-report` instead of calling the builder. The mail keeps its subject "Connection report {date}: {n} need attention", its parts in the same order, and the quiet-day rule.
- `ConnectionHealthReportBuilder`, `ConnectionHealthReportWriter`, `ConnectionHealthReport` and their tests are removed once the parity test passes; `ConnectionAttentionRules` goes when its rules live in the template.

## Engine gaps this change needs closed first

Checked against main on 29 Dec 2026. `ReportCondition` compares calendar days only (`TODAY`, `PERIOD_START`, `PERIOD_END`), within one object. Two of the four attention rules cannot be written as a condition yet:

1. **A run still `running` after 6 hours** needs a sub-day comparison: an operand for the render moment (`NOW`) with an offset in hours, compared as a timestamp rather than a calendar day.
2. **A synchronization that ran in the comparison period and not in the lookback** is not a condition on one object. It needs a row list of group keys (the synchronization) present in the comparison period and absent from the period, so a grouped section with a comparison period and a "missing now" filter.

The other two rules (connection status, a failed run in the lookback) and the runs-per-source and connections sections are expressible today with object filters, grouped sections and conditional counts. The template is written with all four rules once the two engine pieces exist; the parity test then compares all four.

## Impact

- `lib/Settings/` register configuration: the `connection-health-report` template.
- `lib/Service/ScheduledReportService.php` and `ScheduledReportExporters.php`: the `connection-health` run renders the template.
- `lib/Service/Connection/`: the builder, writer, report value object and attention rules go.
- `lib/Kernel/Contracts/Integrations/ConnectionHealthReportInterface.php` and its wiring binding: removed or pointed at the engine render.
- Parity, checked by `ConnectionHealthTemplateParityTest` on one fixture: the connections that need attention, the synchronizations with a failed run, the synchronizations that stopped running, the stuck runs, the runs, succeeded, failed, found, created, updated and invalid figures per synchronization (`runs-per-source` with its metrics and `runs-succeeded`), and the connections by app. The old report's rows on that fixture are held in the test as fixed figures, read from `ConnectionHealthReportBuilder` before it was removed.
- Deliberate differences from the old output. None in the figures. In the mail and its attachment:
  - A synchronization is named by its id, the key of the template's grouped sections, not as "source / synchronization name". The old report looked the names up itself; the engine has no lookup of a related object's name in a grouped section yet.
  - The runs line no longer shows the last finish time, and a failing synchronization no longer shows its first failure message. No section of the template gives either; both are in the run objects, which an administrator opens from the connection screens.
  - The attachment is the engine's csv render of the whole template (one block per section), not the old report's single table with a `section` column.
  - When register `integriq` does not exist, the run fails with the engine's message instead of "integriq is not installed, so there are no connection rows to report on".
- Rights: the old code reads its rows as the scheduled report's owner without per-object rights; the engine applies the reader's rights. For an administrator owner, as kind `connection-health` requires, the two are the same.
- Tracking story: ConductionNL/openregister#17189.
