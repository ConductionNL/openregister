# DSAR Deadline Escalation: moments instead of a sweep

## MODIFIED Requirements

### Requirement: Deadline breach is stamped on the case and visible to the privacy officer
When the moment timer of `escalationTier` (or any write) moves a case's `escalationTier` to `breached`, OpenRegister SHALL
stamp the crossing on the case (`breachedAt` timestamp, written once) and the declared
`deadlineBreach` notification SHALL reach, in addition to the case handler, a privacy-officer
recipient resolved from the active `dsarPolicyPack`. The stamp and the recipients MUST be
declared on the register (ADR-031), not hard-coded in a job.

#### Scenario: Breach notifies handler and privacy officer
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **WHEN** an open case passes its (possibly extended) deadline and the moment at the deadline re-saves it with `escalationTier` `breached`
- **THEN** the `deadlineBreach` notification is dispatched to the case handler AND to the policy pack's privacy-officer recipient
- **AND** `breachedAt` is set on the case through the same audited write

#### Scenario: Breach stamp is written once
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **WHEN** later saves recompute an already-breached case
- **THEN** `breachedAt` keeps its original value and no further breach notification is dispatched

### Requirement: Escalation tiers cross at armed moments
An open DSAR case SHALL have a moment armed at the next instant its `escalationTier` changes (reminder, escalation, breach), computed when the case is saved. When the moment fires the case SHALL be re-saved as the system, so the declared `calculatedChange` rules dispatch exactly once per crossing. The tier boundaries SHALL be materialised on the case at save time from the policy pack (`reminderAt`, `escalationAt`, `breachAt`), so that `escalationTier` reads only the case's own data. A case in a terminal state (fulfilled, refused, closed) SHALL have no moments.

#### Scenario: Untouched case crosses the reminder tier
@e2e exclude a background job with no screen of its own; asserted by PHPUnit CalculationMoment tests
- **WHEN** an open DSAR case's `reminderAt` passes while nobody edits the case
- **THEN** the moment re-saves the case with `escalationTier` `reminder`
- **AND** the declared `deadlineAdvanceReminder` notification is dispatched to the case handler once

#### Scenario: No resolvable policy pack stays fail-safe
@e2e exclude a server-side rule with no screen of its own; asserted by PHPUnit
- **WHEN** no `dsarPolicyPack` resolves for a case's jurisdiction
- **THEN** the tier boundaries are empty, the tier stays on-track, no moment is armed and no escalation notification is produced

## REMOVED Requirements

### Requirement: Time-dependent calculated fields re-evaluate without object writes

**Reason**: The hourly sweep re-read every open object of every temporal schema, resolving each reference through the audited read path. On cloud.conduction.nl (30 Dec 2026) one run took 20 minutes and wrote 35,252 audit `read` rows, and held 138 other cron jobs back by more than an hour.

**Migration**: Temporal values are derived at read time, and crossings fire at armed moments (computed-fields: "A temporal value is derived when the object is read", "A moment timer fires when a temporal value crosses, not an hourly scan"; this spec: "Escalation tiers cross at armed moments").

### Requirement: The temporal sweep reads in pages within a page budget and resumes

**Reason**: The sweep is removed. Its page reader survives only inside the one-off job that arms the moments of existing objects.

**Migration**: None needed for schemas. The repair step removes the job, deletes `temporal_calculation_sweep_enabled`, `temporal_calculation_sweep_interval` and `temporal_calculation_sweep_cursor`, and queues the arming job once.
