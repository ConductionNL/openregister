# Proposal: orphan-auth-audit-log-refusal

## Why

The orphan-auth-remediation spec says `LogService::getLogs()` rejects a register/schema mismatch with an `InvalidArgumentException`. It no longer does. It looks the object up within the supplied register and schema, so a mismatch comes back as `DoesNotExistException`. That is the better answer: a not-found reply does not reveal that the object exists elsewhere. Because the scenario text is out of date, no test can be linked to it.

## What changes

- The scenario "Audit-log ownership is enforced on the live path after the duplicate is removed" describes the not-found refusal, the absence of audit reads and the unchanged `requireAdmin()` gate.
- `LogServiceTest::testGetLogsRefusesAnObjectOfAnotherSchemaAsNotFound` carries the scenario's `@spec` link.

No code behaviour changes.
