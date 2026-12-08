## REMOVED Requirements

### Requirement: Path B activates only on Path A strict-mode validation-gate failure
**Reason**: The trigger (`REASON_VALIDATION_FAILED`) is raised by nothing in production, so Path B was unreachable (#2339). Removed by decision of 8 Dec 2026.
**Migration**: None needed. PDF anonymisation is best-effort on Path A; a document it cannot clean is reported by Path A's own refusal.

### Requirement: Path B is gated by tenant configuration
**Reason**: Path B is removed; the app-config key `pdf-anonymisation.path-b-enabled` is no longer read.
**Migration**: Remove the key from instances that set it; it has no effect.

### Requirement: Path B failure surface is observable and PII-free
**Reason**: Path B is removed. `REASON_VALIDATION_FAILED_AFTER_FALLBACK` stays as a reserved code that nothing raises.
**Migration**: None.
