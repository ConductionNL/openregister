---
status: done
---

# DSAR Deadline Escalation

## Purpose

The temporal re-evaluation sweep that makes the DSAR register's already-declared deadline reminder/escalation/breach notifications dispatch without an object write (dsar-escalation-and-dpia), plus the write-once `breachedAt` breach stamp and privacy-officer breach visibility. A `now`-dependent materialised calculation (the `escalationTier`) goes stale on untouched cases; the hourly `TemporalCalculationSweepJob` re-materialises it through the normal write path so the declared `calculatedChange` rules fire boundary-guarded. Generic clockwork any future `now`-dependent schema inherits.

**OpenSpec changes**: [dsar-escalation-and-dpia](../../changes/archive/2026-07-06-dsar-escalation-and-dpia/) _(archived 2026-07-06)_

## Requirements

### Requirement: Time-dependent calculated fields re-evaluate without object writes
OpenRegister SHALL provide a scheduled temporal re-evaluation sweep that periodically
re-materialises calculated fields whose expressions reference the evaluation clock (`now`) —
starting with the `dataSubjectRequest.escalationTier` field — for objects in non-terminal
lifecycle states, writing any changed value through the normal object write path. Because the
write path emits the standard object-updated events, the schema's declared
`x-openregister-notifications` rules with `trigger.type=calculatedChange` MUST consequently fire
on tier boundary crossings exactly as if a user had edited the object. The sweep MUST NOT rewrite
objects whose recomputed value is unchanged, and MUST skip schemas with no `now`-dependent
materialised calculations.

#### Scenario: Untouched case crosses the reminder tier
- **WHEN** an open DSAR case's `dueAt` moves inside the active policy pack's reminder window while nobody edits the case
- **THEN** the next sweep run re-materialises `escalationTier` to `reminder` through the write path
- **AND** the declared `deadlineAdvanceReminder` notification is dispatched to the case handler
- @e2e exclude {a background sweep with no screen of its own; asserted by phpunit:Service\Calculation\TemporalCalculationSweepServiceTest::testSweepRewritesOnlyChangedNonTerminalObjects (an untouched case 5 days from its deadline is rewritten to reminder through saveObject) and phpunit:Service\Gdpr\DeadlineRulesDeclarationTest::testCrossingIntoReminderNotifiesTheHandlerOnce (that write fires deadlineAdvanceReminder to the handler, once)}

#### Scenario: Tier crossing notifies exactly once

@e2e exclude unchanged-value skip + boundary dedup are not UI-observable — covered by PHPUnit TemporalCalculationSweepServiceTest (unchanged recompute produces no write) + the dispatcher's previously.ne guard

- **WHEN** consecutive sweep runs recompute a case whose tier remains `reminder`
- **THEN** no write occurs for the unchanged value and no duplicate reminder is dispatched (the `calculatedChange` previously/eq boundary guard fires only on the crossing)

#### Scenario: Terminal cases are left alone
- @e2e exclude covered by tests/Unit/Service/Calculation/TemporalCalculationSweepServiceTest.php::testSweepRewritesOnlyChangedNonTerminalObjects (phpunit)


- **WHEN** a case is in a terminal lifecycle state (fulfilled, refused, closed)
- **THEN** the sweep does not recompute or rewrite it

#### Scenario: No resolvable policy pack stays fail-safe

@e2e exclude fail-safe recompute is not UI-observable — covered by PHPUnit TemporalCalculationSweepServiceTest against the real escalationTier expression (null pack ref → on-track)

- **WHEN** no `dsarPolicyPack` resolves for a case's jurisdiction
- **THEN** the recomputed tier remains on-track (existing fail-safe convention) and no escalation notification is produced

### Requirement: Deadline breach is stamped on the case and visible to the privacy officer
When the sweep (or any write) moves a case's `escalationTier` to `breached`, OpenRegister SHALL
stamp the crossing on the case (`breachedAt` timestamp, written once) and the declared
`deadlineBreach` notification SHALL reach, in addition to the case handler, a privacy-officer
recipient resolved from the active `dsarPolicyPack`. The stamp and the recipients MUST be
declared on the register (ADR-031), not hard-coded in the job.

#### Scenario: Breach notifies handler and privacy officer
- **WHEN** an open case passes its (possibly extended) deadline and the sweep re-materialises its tier to `breached`
- **THEN** the `deadlineBreach` notification is dispatched to the case handler AND to the policy pack's privacy-officer recipient
- **AND** `breachedAt` is set on the case through the same audited write
- @e2e exclude {a background sweep with no screen of its own; asserted by phpunit:Service\Calculation\TemporalCalculationSweepServiceTest::testRecomputeMatrixIncludingBreachStamp (past the deadline the tier is breached and breachedAt is stamped in the same recompute) and phpunit:Service\Gdpr\DeadlineRulesDeclarationTest::testCrossingIntoBreachNotifiesHandlerAndPrivacyOfficerOnce (that write fires deadlineBreach to the handler and the pack's privacy officer, once)}

#### Scenario: Breach stamp is written once
- @e2e exclude covered by tests/Unit/Service/Calculation/TemporalCalculationSweepServiceTest.php::testRecomputeMatrixIncludingBreachStamp (the original stamp is kept) and ::testSweepRewritesOnlyChangedNonTerminalObjects (an unchanged recompute writes nothing, so no second breach notification) (phpunit)


- **WHEN** later sweeps recompute an already-breached case
- **THEN** `breachedAt` keeps its original value and no further breach notification is dispatched

@e2e A privacy officer seeds an open DSAR case whose deadline lies inside the reminder window, triggers the temporal sweep, and sees the reminder notification arrive for the handler; moving the clock past the deadline and re-running the sweep shows the breach notification for both handler and privacy officer and the case's breached timestamp in its detail view.

### Requirement: The temporal sweep reads in pages within a page budget and resumes
The temporal re-evaluation sweep SHALL read each schema table in pages of a fixed size, in
primary-key order, so its memory does not grow with the size of the table. One run SHALL read at
most a fixed number of pages over all tables. When a run spends its page budget before the end of
a table, it MUST store the schema and the offset of the first unread row, and the next run MUST
continue from there. A run that reaches the end of the last table MUST clear the stored position.
A stored position that names a schema no longer swept MUST be ignored, and the sweep starts from
the beginning.

#### Scenario: A large register sweeps within the limit

@e2e exclude memory use of a background job is not UI-observable; covered by PHPUnit TemporalSweepPagingTest (ten thousand rows sweep with flat peak memory)

- **GIVEN** a register with 10,000 objects that have temporal calculations
- **WHEN** the sweep runs at 512 MB
- **THEN** it completes, reading in pages, with flat peak memory

#### Scenario: A sweep resumes where it stopped

@e2e exclude the resume position of a background job is not UI-observable; covered by PHPUnit TemporalCalculationSweepServiceTest and TemporalSweepPagingTest

- **GIVEN** a sweep that spent its page budget in the middle of a table
- **WHEN** the next run starts
- **THEN** it continues from the stored schema and row offset
- **AND** it clears the stored position once it has read the last table to its end
