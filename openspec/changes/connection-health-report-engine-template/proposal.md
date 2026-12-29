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

## Impact

- `lib/Settings/` register configuration: the `connection-health-report` template.
- `lib/Service/ScheduledReportService.php` and `ScheduledReportExporters.php`: the `connection-health` run renders the template.
- `lib/Service/Connection/`: the builder, writer, report value object and attention rules go.
- `lib/Kernel/Contracts/Integrations/ConnectionHealthReportInterface.php` and its wiring binding: removed or pointed at the engine render.
- Deliberate differences from the old output: none in the figures. Open question for the parity test: the old code reads its rows as the scheduled report's owner without per-object rights; the engine applies the reader's rights. For an administrator owner, as kind `connection-health` requires, the two are the same.
- Tracking story: ConductionNL/openregister#17189.
