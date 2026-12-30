# Tasks: Support diagnostics

## 1. Diagnostics endpoint

- [x] 1.1 `GET /api/support/diagnostics` route and `SupportDiagnosticsController::diagnostics()` (`#[NoAdminRequired]`).
- [x] 1.2 `DiagnosticsService` and the `ConductionApps` list; admins get every enabled app.
- [x] 1.3 Unit tests for the controller (admin, non-admin, no user) and the service.

## 2. Log endpoint

- [x] 2.1 `GET /api/support/log` route and `SupportLogController::log()`, admin only, checked before any read.
- [x] 2.2 `LogQueryParser` (request ids alphanumeric, at most 20; minutes capped at 60; limit capped at 200).
- [x] 2.3 `NextcloudLogReader` over `ILogFactory` / `IFileBased`.
- [x] 2.4 `LogMessageRedactor` and `SupportLogService` (only time, level, app, message, reqId; message cut at 500).
- [x] 2.5 Unit tests for the controller (admin, non-admin, invalid input, log missing), the parser, the reader, the service and the redactor.

## 3. Surface

- [x] 3.1 Route table snapshot, component map, openapi.json and a Newman collection.
