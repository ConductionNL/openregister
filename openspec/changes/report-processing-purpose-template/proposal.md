# The processing purpose report is a report template

## Why
`GET /api/avg/purposes/report` counts audit trail rows per purpose with its own query and its own controller code. OpenRegister's report engine already counts the audit trail (`dataSource.type: "auditTrail"`), exports it in every format and schedules it. The app should carry no report code of its own (story 17193, OR-3).

## What changes
- A grouped audit trail section may group by `purpose`. The key is the purpose the entry was written under; an entry nobody declared a purpose for counts under `null`, as before.
- OpenRegister ships the template `processing-purpose-report` in `lib/Settings/report_templates_register.json`, for the `admin` group.
- The report-templates schema documents `dataSource.type`.
- `GET /api/avg/purposes/report`, `ProcessingPurposeController::report()` and `AuditTrailMapper::countByPurpose()` are removed. The figures, exports and schedules come from `POST /api/reports/generate` and the scheduled report service.

## Deliberate differences from the retired code
- The old figures counted the whole trail. The engine counts the entries the signed-in reader may read, so an administrator who may read everything sees the same figures; a user with less access sees fewer. The template is limited to the `admin` group.
- The key is read from the entry's sealed copy (`resultSummary.purpose`), which the indexed column projects. The two are written together, so the figures are the same.

## Not in this change
The screen that shows the report. No screen reads the retired route.
