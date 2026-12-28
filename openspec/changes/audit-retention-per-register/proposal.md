# Audit retention per register

## Why

The spec `audit-trail-immutable` asks for "configurable retention periods per register", with the scenario "Configure retention period". The code had no per-register setting: an audit row's expiry came only from the object's own retention and its schema. A register that must keep its audit trail for 20 years could not say so, so a schema with a one-year retention purged its audit rows after a year. Found in ConductionNL/openregister#18108.

## What changes

- A register may set `auditRetention` in its configuration: an ISO 8601 duration.
- A value shorter than ten years, or one that does not parse, counts as ten years. A register that asks for a retention never gets a shorter one.
- When an audit row is written, its expiry is pushed out to at least the row's creation plus that period. The row's `retentionPeriod` then reads `register.auditRetention`. The expiry purge (`AuditTrailMapper::purgeExpiredLogs()`) already skips rows whose expiry has not passed, so it honours the register's period without a change.
- The expiry purge also keeps a register's rows until their creation is older than the register's period, so rows written before the setting are protected too.
- A row kept indefinitely stays so, and an expiry already later than the register's period is left as it is.

## Out of scope

The archive of old entries and the manifest audit page, the other open parts of #18108.
