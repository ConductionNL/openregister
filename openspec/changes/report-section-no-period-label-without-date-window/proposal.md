# A section without a date window names no period

## Why

A template or section whose `dateField` is `none` counts every selected object, but each section's subtitle, and the json `period`, still named the requested range. A trial balance rendered over Q1 2026 counted every selected line and still said "Q1 2026", so a reader took the figures as limited to dates they were never limited to. Found in the review of #21554. Story: ConductionNL/openregister#23182.

## What changes

- A section for which `ReportDateWindow::hasNoWindow()` is true gets an empty subtitle, so the json writer writes an empty `period` and the html writer prints no subtitle line. The multi-value note, when there is one, stays.
- A dated section still names its period as before.
- `docs/Features/report-template-periods.md` and `report-template-json.md` say so.

## Out of scope

The report title, which still carries the requested period.
