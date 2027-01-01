---
status: done
---

# e-Depot Durable Transfer Retry

## Purpose

Job-based durable retry for e-Depot transfers (archival-transfer-hardening): `transfer#create` verifies an `approved` list and dispatches `TransferExecutionJob` rather than transporting synchronously; the in-flow `sleep()` chain is replaced by cross-request retries where each attempt is recorded append-only and a failure reschedules via the background-job system with exponential backoff (~1 min → 8 h cap, ±10 % jitter) — the worker never blocks on a backoff window. After a configurable attempt cap the transfer fails and escalates to archivists through the existing notification path, and retries only cover objects not already confirmed (no double ingest).

**OpenSpec changes**: [archival-transfer-hardening](../../changes/archive/2026-07-06-archival-transfer-hardening/) _(archived 2026-07-06)_

## Requirements

### Requirement: Transfer execution runs as a dispatched background job
OpenRegister SHALL execute approved e-Depot transfers through the queued-job path: initiating a
transfer (`transfer#create`) MUST load the referenced transfer list, verify it is in `approved`
status, dispatch `TransferExecutionJob`, and record the dispatch — never execute the transport
synchronously in the request and never return a success shape without having enqueued the job.

#### Scenario: Initiation dispatches the job


- **WHEN** an archivist initiates a transfer for an approved list
- **THEN** `TransferExecutionJob` is enqueued for that list and the response reflects the real queued state
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\TransferControllerTest::testCreateDispatchesApprovedTransfer

#### Scenario: Non-approved lists are refused


- **WHEN** initiation is requested for a list that is not in `approved` status
- **THEN** the request is rejected with a client error and no job is enqueued
- @e2e exclude {an API refusal with no screen of its own; asserted by phpunit:Controller\TransferControllerTest::testCreateRefusesNonApprovedList (a list in review answers 409 and no job is added)}

### Requirement: Failed transfers retry durably with long-horizon backoff
OpenRegister SHALL replace the in-flow `sleep()` retry chain (30 s/120 s/480 s inside one process
run) with durable, cross-request retries: each transport attempt MUST be recorded append-only
(attempt number, timestamp, transport, outcome, error), and a failed attempt MUST schedule the
next attempt via the background-job system with exponential backoff from one minute up to a
capped eight-hour interval — the executing worker is never blocked waiting for a backoff window.
After a configurable number of exhausted attempts the transfer MUST stop retrying, enter a failed
state, and escalate to the archivists through the existing archivist-notification path. A
retry MUST NOT rebuild or resend packages for objects already confirmed transferred in an earlier
partial success.

#### Scenario: Transport failure reschedules instead of blocking

@e2e openspec/specs/edepot-durable-retry/spec.md#transport-failure-reschedules-instead-of-blocking

- **WHEN** a transport attempt fails
- **THEN** the attempt is recorded append-only and a new execution is scheduled after the backoff interval
- **AND** no worker process sleeps through the backoff window
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:Service\Edepot\TransferAttemptTest::testAnAttemptIsAppendedAndEarlierAttemptsAreKept (the failed attempt is appended, earlier ones kept) and phpunit:BackgroundJob\TransferExecutionJobTest::testFailedAttemptReenqueues (the next attempt is scheduled with scheduleAfter at now plus a positive backoff, no sleep)}

#### Scenario: Backoff grows to the cap


- **WHEN** consecutive attempts keep failing
- **THEN** the interval between attempts grows exponentially from ~1 minute and never exceeds ~8 hours
- @e2e exclude {a scheduling formula with no screen of its own; asserted by phpunit:BackgroundJob\TransferExecutionJobTest::testBackoffFormula (60, 120, 240 s within 10 percent jitter; attempt 30 saturates at the 8 h cap)}

#### Scenario: Exhaustion escalates to archivists

@e2e openspec/specs/edepot-durable-retry/spec.md#exhaustion-escalates-to-archivists

- **WHEN** the configured attempt limit is exhausted
- **THEN** the transfer enters the failed state, archivists are notified via the existing notification path, and no further automatic attempts occur
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:BackgroundJob\TransferExecutionJobTest::testAttemptCapEscalates (at the cap the list is saved failed, the archivists are notified once and nothing is rescheduled)}

#### Scenario: Partial success is not re-sent


- **WHEN** a multi-package transfer succeeded for some objects and failed for others
- **THEN** the retry covers only the unconfirmed objects; confirmed objects keep their transferred status and are not re-ingested
- @e2e exclude {a background transfer with no screen of its own; asserted by phpunit:Service\Edepot\EdepotTransferServiceGoldenTest::testAnAlreadyTransferredObjectIsNeverResent (attempt 2 packages and sends only the unconfirmed object; the already transferred one is never rebuilt, sent or updated, golden already-transferred)}

@e2e An archivist approves a transfer list against an unreachable e-Depot endpoint, sees the transfer's attempt history grow with scheduled future retries instead of an immediate hard failure, restores the endpoint before exhaustion and sees the next attempt complete — then repeats with the endpoint left down and receives the archivist escalation notification once attempts exhaust.
