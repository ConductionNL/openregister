# Remove the dormant PDF to ODT anonymisation fallback

## Why

Path B of PDF anonymisation (`PdfOdtFallbackOrchestrator`) could never run in
production. Its entry guard requires a `PdfAnonymisationException` with reason
`validation_failed`, and nothing in `lib/` raises one: the strict validation gate
became best-effort, so its `$strict` flag is read by nothing. Only the
orchestrator's own tests, which build the trigger themselves, ever reached it
(#2339). Ruben decided on 8 Dec 2026 to delete it rather than revive it.

## What Changes

- Delete `PdfOdtFallbackOrchestrator`, `OdtRoundTripRequest`, their two test
  classes and the orchestrator's class alias.
- Keep `NcOfficeConverterInterface`: the export and report writers use it.
- Keep `PdfAnonymisationException::REASON_VALIDATION_FAILED_AFTER_FALLBACK` as a
  reserved code so a consumer that matches on it keeps compiling.
- Retire the `pdf-anonymisation-odt-fallback` capability spec.

## Impact

No behaviour change: the removed path was unreachable. The app-config key
`pdf-anonymisation.path-b-enabled` is no longer read.
