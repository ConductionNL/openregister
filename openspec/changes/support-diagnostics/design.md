# Design: Support diagnostics

## Classes

- `Controller\SupportDiagnosticsController::diagnostics()`, `#[NoAdminRequired]`.
- `Controller\SupportLogController::log()`, admin only: no `#[NoAdminRequired]`,
  so the framework requires an admin, and the method checks `isAdmin` itself
  before it reads any parameter or log line.
- `Service\BugReport\DiagnosticsService` builds the diagnostics payload.
- `Service\BugReport\ConductionApps` is the maintained list of Conduction app ids.
- `Service\BugReport\LogQueryParser` validates `requestIds`, `minutes`, `limit`
  into a `LogQuery`.
- `Service\BugReport\NextcloudLogReader` reads the newest 500 entries through
  `ILogFactory::get('file')` / `IFileBased::getEntries`.
- `Service\BugReport\SupportLogService` filters, redacts and shapes the lines.
- `Service\BugReport\LogMessageRedactor` redacts one message with `RedactionTerms`.

## Decisions

- **Scan window 500 entries.** Nextcloud's reader walks the file backwards one
  byte at a time; 500 entries keeps a call inside the API budget. A request id
  older than the newest 500 entries is not found.
- **Filters combine.** Request ids and a time window both apply when both are
  given. Without request ids the window defaults to 15 minutes; with request ids
  and no `minutes` there is no window.
- **Errors are codes, not prose**: `forbidden`, `invalid_request_ids`,
  `invalid_number`, `invalid_parameter` (a parameter sent as a list). The dialog maps them to its own translated text.
- **A missing log is not an error**: it answers `{"lines": []}`.
