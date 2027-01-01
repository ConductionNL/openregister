# Audit trail scenarios that match the code

## Why

Two scenarios in `audit-trail-immutable` describe behaviour the code no longer has, so no test can be linked to them (story #18108).

- **Bulk deletion reports per-item outcome** asks for deleted, failed and total counts. The same spec requires that audit entries cannot be deleted, and the code follows that requirement: `AuditTrailController::destroyMultiple()` and `clearAll()` always answer 405, and `LogService` no longer has `deleteLog()` or `deleteLogs()`. #19734 decided the refusal; the scenario and the requirement text that still describe a bulk deletion were never rewritten.
- **Export audit trail for date range** asks for "hash verification instructions" inside the export and for verification of the export on its own. The export carries `hash` and `previousHash` on every row, but the chain is keyed with a tenant key that never leaves the instance (see `docs/features/versioning-and-audit.md`), so an export cannot be verified without the instance. Verification goes through `GET /api/audit-trails/verify` over the same id range, as the documentation says.

## What changes

- The requirement "Audit-Trail Access, Export, and Administrative Deletion Surface" no longer promises a single or bulk deletion through `LogService`; it names the 405 refusal instead.
- The scenario "Bulk deletion reports per-item outcome" becomes "Bulk deletion is refused", linked to the controller tests that assert it.
- The scenario "Export audit trail for date range" asks for the chain fields on every exported row and names the verify endpoint as the way to check them, and stays linked to `tests/e2e/ci/audit-trail-export-date-range-ui.spec.ts`, which proves it.

No code changes: the code already does what the rewritten scenarios say.

## Out of scope

The archive (#21008) and its open question, the manifest `logs` page test, and "Log read of personal data" stay on #18108.
