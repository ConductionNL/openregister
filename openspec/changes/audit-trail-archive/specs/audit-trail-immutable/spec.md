## MODIFIED Requirements

### Requirement: The audit trail MUST support minimum 10-year retention

#### Scenario: Archive old entries for performance
- GIVEN `audit.archiveAfter` set to `P2Y` and audit entries spanning 8 years
- WHEN the archive job runs
- THEN entries older than 2 years MUST be in the archive table and not in the live table
- AND archived entries MUST remain accessible via `GET /api/audit-trails/archive`
- AND the hash chain MUST remain verifiable across the archive boundary
- AND the newest entry MUST stay in the live table

#### Scenario: A break at the archive boundary is reported
- GIVEN an archive whose last row's hash differs from the first live row's previous hash
- WHEN the chain is verified
- THEN the report MUST be invalid with `brokenAt` the first live row's id
