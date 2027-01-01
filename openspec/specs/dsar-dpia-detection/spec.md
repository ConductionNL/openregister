---
status: done
---

# DSAR DPIA Pattern Detection

## Purpose

GDPR art-35 DPIA pattern detection over DSAR cases (dsar-escalation-and-dpia): the daily `DsarDpiaDetectionJob` groups cases received inside a rolling window by pack-configured characteristics (default type + normalised scope) and sets `dpiaRequired = true` on every case of a group reaching the pack threshold, through an audited write, notifying the privacy officer via the declared `dpiaFlagged` rule. Threshold, window, grouping, and officer group are policy-pack data (config as data); no pack / no `dpiaDetection` block is a fail-safe no-op.

**OpenSpec changes**: [dsar-escalation-and-dpia](../../changes/archive/2026-07-06-dsar-escalation-and-dpia/) _(archived 2026-07-06)_

## Requirements

### Requirement: DPIA pattern detection over DSAR cases
OpenRegister SHALL provide a scheduled DPIA pattern-detection capability (GDPR art-35) that
groups DSAR cases received inside a rolling window by configurable characteristics (default:
request `type` plus normalised scope) and, when a group's size reaches the configured threshold,
sets `dpiaRequired = true` on every case in the group through the normal object write path with
an audit-trail entry recording the detection (rule, group key, window, count). Detection MUST be
idempotent: cases already flagged are counted for the group but never re-written or re-audited,
and a group that already triggered does not re-trigger for the same membership.

#### Scenario: Threshold crossing flags the group
- **WHEN** the number of cases with the same type and scope received inside the rolling window reaches the configured threshold
- **THEN** every unflagged case in the group gets `dpiaRequired = true` through an audited write
- **AND** the audit entry names the detection rule, group key, window, and count
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DsarDpiaDetectionJobTest::testThresholdCrossingFlagsUnflaggedCasesWithAudit

#### Scenario: Re-runs are idempotent


- **WHEN** the detection job runs again over an already-flagged group with no new members
- **THEN** no case is re-written, no audit entry is added, and no notification is re-sent
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DsarDpiaDetectionJobTest::testARerunOverAFlaggedGroupWritesNothing

#### Scenario: Below-threshold groups stay untouched


- **WHEN** a group's size inside the window is below the threshold
- **THEN** no case in it is flagged and `dpiaRequired` set manually by a handler is never cleared by the job
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DsarDpiaDetectionJobTest::testABelowThresholdGroupKeepsEveryFlagAsItIs

### Requirement: Detection configuration lives in the DSAR policy pack
OpenRegister SHALL read the detection threshold, rolling-window length, grouping characteristics,
and the privacy-officer recipient from the active `dsarPolicyPack` (new `dpiaDetection` block) —
configuration as data, never hard-coded in the job. When no policy pack resolves, or the pack
declares no `dpiaDetection` block, detection MUST be a no-op (fail-safe: no false DPIA flags).
The seeded default pack SHALL carry the generalised defaults (threshold 10, window 30 days,
group by type + scope — pipelinq `DpiaDetectionService` parity).

#### Scenario: Pack-driven thresholds


- **WHEN** an administrator lowers the active pack's `dpiaDetection.threshold`
- **THEN** the next detection run applies the new threshold without any code change
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Gdpr\DpiaPatternDetectionServiceTest::testPackDrivenThreshold

#### Scenario: No pack, no detection


- **WHEN** no `dsarPolicyPack` resolves
- **THEN** the detection run exits without flagging, auditing, or notifying
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\BackgroundJob\DsarDpiaDetectionJobTest::testNoPackOrNoBlockIsFailSafe

### Requirement: DPIA flagging notifies the privacy officer
The DSAR register SHALL declare an `x-openregister-notifications` rule dispatching to the policy
pack's privacy-officer recipient when a case's `dpiaRequired` transitions from false to true, so
detection results reach the officer through the existing notification engine (ADR-031) rather
than a bespoke dispatch path in the job.

#### Scenario: Officer notified on detection flag
- **WHEN** the detection job sets `dpiaRequired = true` on a case
- **THEN** the declared rule dispatches one notification to the privacy-officer recipient naming the case
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Gdpr\DpiaFlaggedRuleDeclarationTest::testFiresOnlyWhenTheFlagIsRaised (once, on the false-to-true write the job makes through saveObject) and ::testRecipientIsThePackResolvedPrivacyOfficer (the pack's privacy officer, as an nc-notification, which NcNotificationSender links to the case's uuid)

#### Scenario: Manual flagging uses the same rule


- **WHEN** a handler manually sets `dpiaRequired = true` on a case
- **THEN** the same declared rule dispatches — detection and manual flagging share one notification path

@e2e A privacy officer seeds eleven access requests with the same scope inside the window, runs the DPIA detection job, and sees the cases flagged dpiaRequired with an audit entry and a notification in the officer's inbox; re-running the job produces no duplicates, and removing the policy pack's dpiaDetection block makes the next run a no-op.
