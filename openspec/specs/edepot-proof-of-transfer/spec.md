---
status: done
---

# e-Depot Proof of Transfer

## Purpose

Durable transfer records and immutable proof-of-transfer per object (archival-transfer-hardening): transfer lists persist as objects in a system register (status, references, exclusions, approval metadata, attempt history, result) through the audited write path, and `transfer#index`/`show` serve the persisted records instead of placeholder responses. Every confirmed object gets a write-once `edepotTransferProof` (ingest reference + transport receipt, package identity + manifest hash, per-file SHA-256, transport, timestamp) that lives in the `edepot-transfers` register so it survives destruction of the source (Archiefwet accountability outlives the data); failed/unconfirmed objects get no proof.

**OpenSpec changes**: [archival-transfer-hardening](../../changes/archive/2026-07-06-archival-transfer-hardening/) _(archived 2026-07-06)_

## Requirements

### Requirement: Transfer lists are durable records
OpenRegister SHALL persist e-Depot transfer lists as objects in a system register — status,
object references, exclusions, approval metadata, attempt history, and transfer result — so a
list survives across requests, restarts, and job executions. The transfer API (`transfer#index`,
`transfer#show`) MUST serve these persisted records (replacing the current hard-coded placeholder
responses), and every state change (created, approved, rejected, in-progress, completed,
partially failed, failed) MUST be written through the audited object write path.

#### Scenario: A created list is retrievable


- **WHEN** the transfer eligibility scan (or an archivist) creates a transfer list
- **THEN** `transfer#index` lists it and `transfer#show` returns its persisted state, including after a service restart
- @e2e exclude {an API read with no screen of its own; asserted by phpunit:Controller\TransferControllerTest::testIndexReturnsPersistedLists and phpunit:Controller\TransferControllerTest::testShow (index and show answer the lists the record store holds; an unknown list is 404)}

#### Scenario: A list that is not approved or in progress is not transferred

- **WHEN** `TransferExecutionJob` runs for a list with status `completed`, `failed`, `rejected` or `in_review`
- **THEN** no attempt is made, the list is not saved, and a warning names the list and its status
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:BackgroundJob\TransferExecutionJobTest::testListThatIsNotApprovedOrInProgressIsNotTransferred}

#### Scenario: Approved and in-progress lists still transfer

- **WHEN** `TransferExecutionJob` runs for a list with status `approved` or `in_progress`
- **THEN** the attempt runs as before
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:BackgroundJob\TransferExecutionJobTest::testApprovedOrInProgressListStillTransfers}

#### Scenario: Status history is audited

<!-- @e2e exclude covered by tests/Unit/BackgroundJob/TransferExecutionJobTest.php::testFirstAttemptSavesInProgressBeforeTheTransportAndCompletedAfter (phpunit) — the job saves the list as in_progress before the transport is called and as completed afterwards; a list already in progress is not written twice -->

- **WHEN** a list moves through review → approved → in-progress → completed
- **THEN** each transition is a persisted, audited write on the transfer-list object
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:BackgroundJob\TransferExecutionJobStatusHistoryTest::testApprovedListIsSavedInProgressBeforeDeliveryAndCompletedAfter}

### Requirement: Immutable proof-of-transfer record per transferred object
For every object confirmed transferred, OpenRegister SHALL create a durable proof-of-transfer
record capturing: the e-Depot ingest confirmation (reference/archivId and transport receipt as
returned by the transport), the SIP/bag identity (package identifier, output format, package
manifest hash), per-file names and SHA-256 checksums as sent, the transfer-list reference, the
transport used, and the confirmation timestamp. Proof records MUST be immutable after creation
(anchored in the audit trail), MUST remain retrievable after the source object is destroyed in a
later destruction run (Archiefwet accountability outlives the data), and MUST be linked from the
source object's retention metadata (existing `eDepotReferentie`/`transferDate` fields point at
the proof record).

#### Scenario: Proof record created on confirmation

@e2e openspec/specs/edepot-proof-of-transfer/spec.md#proof-record-created-on-confirmation

- **WHEN** the transport confirms ingest for an object
- **THEN** a proof-of-transfer record exists with the ingest reference, package identity, per-file checksums, transport, and timestamp
- @e2e exclude {a background transfer with no screen of its own; asserted by phpunit:Service\Edepot\EdepotTransferServiceGoldenTest::testAcceptedAndRefusedObjectsGetTheirOwnOutcome (the confirmed object's proof carries the e-Depot reference, package id and format, package manifest hash, per-file sha256, transport and confirmedAt, golden accepted-and-refused)}

#### Scenario: Proof survives destruction of the source

@e2e openspec/specs/edepot-proof-of-transfer/spec.md#proof-survives-destruction-of-the-source

- **WHEN** the transferred object is later destroyed by the destruction workflow
- **THEN** the proof-of-transfer record remains retrievable with its full content
- @e2e exclude {a register shape with no screen of its own; asserted by phpunit:Settings\EdepotTransferRegisterJsonTest::testAProofHasNoRelationADestructionCouldCascadeAlong (the proof holds objectUuid as a plain string with no relation a destruction could cascade along, in the e-Depot register and not in the source's)}

#### Scenario: Proof records cannot be altered


- **WHEN** any caller attempts to modify a proof-of-transfer record
- **THEN** the write is refused; corrections happen only as new audited annotations, never in-place edits
- @e2e exclude {a write refusal with no screen of its own; asserted by phpunit:Settings\EdepotTransferRegisterJsonTest::testAProofIsImmutableAndNamesWhatItAttests (the shipped edepotTransferProof schema is appendOnly) and phpunit:Service\AppendOnlyTest::testSaveObjectUpdateRejectedOnAppendOnlySchema (an update of an object on an appendOnly schema is refused)}

#### Scenario: Failed transfers produce no proof


- **WHEN** an object's transfer fails or remains unconfirmed
- **THEN** no proof-of-transfer record is created for it (failures live in the attempt history, not in proofs)
- @e2e exclude {a background transfer with no screen of its own; asserted by phpunit:Service\Edepot\EdepotTransferServiceGoldenTest::testAcceptedAndRefusedObjectsGetTheirOwnOutcome (only the accepted object gets a proof; the refused one gets a transferErrors entry and no proof, golden accepted-and-refused)}

@e2e An archivist completes a transfer, opens the transfer list's detail view showing the per-object proof-of-transfer records with ingest reference and checksums, then runs the destruction workflow on a transferred object and confirms the proof record is still retrievable while an edit attempt on it is refused.
