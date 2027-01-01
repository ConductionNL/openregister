# Every audit entry is kept at least ten years by default

## Why
The audit-trail-immutable spec says audit entries are kept at least 10 years. The resolver only floored a finite expiry at 30 days, so a one-year schema dropped its audit rows after a year. Ruben decided on 28 Dec 2026 (story #20765): a P10Y floor for every audit row by default, with an administrator setting to lower it with a recorded reason.

## What changes
- `AuditRetentionResolver` floors every finite expiry at `audit.domainRetentionFloor` (P10Y by default, never under 30 days).
- New `DomainRetentionFloor` reads and stores the setting; lowering it below P10Y needs a reason, stored in `audit.domainRetentionFloorReason`.
- Indefinite outcomes (legal hold, `bewaren`, no policy) stay indefinite; a longer period still applies.

## Impact
Domain audit rows of short-lived schemas live ten years unless an administrator lowers the floor.
