---
status: in-progress
---

# audit-hash-chain Specification

---
status: implemented
---

## Purpose

Cryptographic SHA-256 hash chaining on audit trail entries with genesis hash, verification endpoint, and tamper detection reporting. Each entry's hash chains to the previous entry, making any tampering detectable by auditors.

## OpenSpec changes

- `audit-seal-backlog-repair` (in-progress) — builds the bulk seal pass that the
  fail-soft write path has assumed since `harden-audit-seal-concurrency`: a
  bounded, resumable, idempotent driver (`occ` command + capped background job)
  that drains unsealed rows in ascending chain order, one lock per window rather
  than one per row, never re-hashing an already-sealed row. Adds a partial index
  for the backlog cursor and a cutover marker so `verifyChain()` stops reporting
  `valid: true` over rows it silently skipped.

- `flow-object-attribution` (active) — the canonical form gains the three flow
  attribution fields so a row's run/node/step is hash-covered, the genesis seed
  moves to `openregister-genesis-v2`, and a seed change is defined as a
  verify-then-rechain migration: the outgoing canonicaliser is frozen in the
  codebase and used for the pre-check, whose verdict is persisted before the
  re-seal makes the prior state underivable.

## Requirements

### Requirement: Every audit trail entry MUST include a SHA-256 hash chained to the previous entry
Each audit trail entry MUST contain a `hash` field computed as `SHA-256(previous_hash + canonical_json(entry_data))`. The `previous_hash` field links to the preceding entry's hash, forming a tamper-evident chain.

The genesis seed is versioned. The current seed is `openregister-genesis-v2`, which supersedes `openregister-genesis-v1`; the version reflects the canonical form the chain commits to, and the two MUST move together.

The canonical form covers the flow attribution fields — the run, node and step that caused the row — so that re-pointing a row at a different run, or stripping its attribution, breaks verification exactly as altering any other field does.

#### Scenario: First audit entry uses genesis hash
@e2e exclude a hash computation rule (genesis previousHash = SHA-256("openregister-genesis-v2")) with no screen of its own; asserted by PHPUnit
- **WHEN** the first audit trail entry is created in the system (no previous entries exist)
- **THEN** the entry MUST have `previousHash` set to `SHA-256("openregister-genesis-v2")`
- **AND** the entry MUST have `hash` set to `SHA-256(genesis_hash + canonical_json(entry_data))`

#### Scenario: Subsequent entries chain to previous hash
@e2e exclude a hash computation rule (entry N previousHash = hash of entry N-1) with no screen of its own; asserted by PHPUnit
- **WHEN** audit trail entry N is created after entry N-1 with hash `abc123...`
- **THEN** entry N MUST have `previousHash` set to `abc123...`
- **AND** entry N MUST have `hash` set to `SHA-256("abc123..." + canonical_json(entry_data_N))`

#### Scenario: Canonical JSON excludes hash fields
- **WHEN** computing the hash for an audit trail entry
- **THEN** the canonical JSON MUST include all entry fields except `hash` and `previousHash`
- **AND** the JSON MUST use sorted keys and no whitespace (compact canonical form)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\AuditHashServiceTest::testGetCanonicalJsonExcludesHashFields

#### Scenario: Flow attribution is covered by the hash
@e2e exclude a tamper property needing a direct database edit of run/node/step that a browser cannot make; asserted by PHPUnit
- **WHEN** a row's recorded run, node or step is altered directly in the database
- **AND** the chain is verified
- **THEN** verification MUST report the chain as broken at that row

### Requirement: The system MUST provide a hash chain verification endpoint
An API endpoint MUST allow auditors to verify the integrity of the hash chain.

#### Scenario: Verify full chain integrity
- **WHEN** a GET request is made to `/api/audit-trails/verify`
- **THEN** the system MUST iterate all audit trail entries in order
- **AND** recompute each hash and compare to the stored hash
- **AND** return a JSON response with `{"valid": true, "entriesVerified": <count>}`
- @e2e exclude an HTTP contract (GET /api/audit-trails/verify) with no screen of its own; the walk and its result shape are asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\AuditHashVerifyPagingTest::testChainSpanningTwoWindowsVerifiesClean

#### Scenario: Verify chain with range parameters
@e2e exclude an HTTP contract (from/to range on GET /api/audit-trails/verify) with no screen of its own; the Log integrity section has no range input; the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/verify?from=100&to=200`
- **THEN** the system MUST verify only entries with IDs between 100 and 200 (inclusive)
- **AND** return `{"valid": true, "entriesVerified": 101, "range": {"from": 100, "to": 200}}`

#### Scenario: Detect tampered entry in chain
@e2e exclude a tamper property needing a direct database edit of an audit row that a browser cannot make; asserted by PHPUnit
- **WHEN** an entry in the chain has been modified after creation (stored hash does not match recomputed hash)
- **THEN** the verification endpoint MUST return `{"valid": false, "brokenAt": <entry_id>, "entriesVerified": <count>}`
- **AND** the `brokenAt` field MUST identify the first entry where the chain breaks

#### Scenario: Handle entries without hashes (pre-migration)
@e2e exclude a pure data rule (pre-migration null-hash rows counted as skippedNullHashes) needing legacy rows a browser cannot create; asserted by PHPUnit
- **WHEN** the verification encounters entries with null `hash` values (created before hash chaining was enabled)
- **THEN** those entries MUST be skipped in the verification
- **AND** the response MUST include `"skippedNullHashes": <count>`

### Requirement: Hash chain writes MUST be serialized to prevent race conditions

Concurrent audit trail inserts MUST NOT produce broken hash chains. All seal
passes MUST serialize their critical section (predecessor-hash read through hash UPDATE) under one
exclusive advisory lock with the well-known key `openregister/audit-seal`
(`OCP\Lock\ILockingProvider`), so no two passes can interleave a predecessor
read with another pass's write. Lock acquisition MUST be bounded (short
retry window, no indefinite wait) and fail-soft: when the lock cannot be
acquired the pass MUST log a warning and leave the rows unsealed — a later
seal pass chains them, and unsealed rows are skipped by both verification
and predecessor lookup — rather than blocking the audit write path. The
lock MUST always be released, including when the seal pass throws.

#### Scenario: Two simultaneous audit writes
@e2e exclude a concurrency property (two simultaneous inserts chain correctly) not observable in a page; asserted by PHPUnit

- **WHEN** two audit trail entries are created at the same moment
- **THEN** both entries MUST be correctly chained (each referencing the correct previous hash)
- **AND** no two entries MUST share the same `previousHash` value (except the genesis hash for the first entry)

#### Scenario: Seal passes run under the shared exclusive advisory lock
@e2e exclude a locking property (openregister/audit-seal acquired around the seal critical section) not observable in a page; asserted by PHPUnit

- **WHEN** a seal pass seals audit rows
- **THEN** the exclusive lock `openregister/audit-seal` is acquired before the predecessor hash is read
- **AND** the lock is released after the hash UPDATE completes

#### Scenario: Lock contention is fail-soft
@e2e exclude a locking property (seal lock timeout logs and leaves rows unsealed) not observable in a page; asserted by PHPUnit

- **WHEN** the seal lock cannot be acquired within the bounded retry window
- **THEN** a warning is logged and the rows are left unsealed
- **AND** no database read or write is performed by the abandoned pass
- **AND** the audit rows themselves remain persisted (sealing is fail-soft, the insert is not)

#### Scenario: Lock released when the seal pass throws
@e2e exclude a locking property (seal lock released on a database error) not observable in a page; asserted by PHPUnit

- **WHEN** the seal pass fails mid-flight (e.g. a database error)
- **THEN** the advisory lock is released regardless
- **AND** the failure propagates to the caller's existing fail-soft handling

### Requirement: A database migration MUST add hash columns
The migration MUST add `hash` and `previous_hash` columns to the audit trails table.

#### Scenario: Migration adds nullable hash columns
@e2e exclude a migration rule (nullable hash/previous_hash columns and index) with no screen of its own; asserted by PHPUnit
- **WHEN** the migration runs on an existing database with audit trail entries
- **THEN** columns `hash` (VARCHAR 64) and `previous_hash` (VARCHAR 64) MUST be added
- **AND** existing entries MUST retain null values for both columns
- **AND** an index MUST be created on the `hash` column for verification queries

### Requirement: Audit rows are hash-chained by the seal sweep

Every audit-trail row SHALL be sealed into the SHA-256 hash chain by
`AuditSealJob` through `AuditHashService::sealUnsealed()`, the only sealer. The
insert paths SHALL NOT seal: with one sealer, unsealed rows are always a
contiguous tail, which is what rules out two rows chaining onto one predecessor.
The sweep SHALL walk the tail in id order, set each row's `previousHash` to the
`hash` of the row before it and compute `hash` (`computeHash()`). The hashed
payload SHALL exclude the `hash` and `previousHash` fields themselves. Fields
inside the hash SHALL be set before the row is inserted.

#### Scenario: A sealed audit row carries a hash
@e2e exclude a background job (AuditSealJob sweep sets hash/previousHash) with no screen of its own; asserted by PHPUnit

- **WHEN** an object write produces an audit-trail row and the next sweep has run
- **THEN** the persisted row has a non-null `hash`
- **AND** its `previousHash` equals the `hash` of the immediately preceding row
  (or the genesis seed for the first hashed row)

#### Scenario: An insert does not seal
@e2e exclude a storage rule (a freshly inserted audit row has a null hash until AuditSealJob runs) with no screen of its own; asserted by PHPUnit

- **WHEN** an audit-trail row has just been inserted
- **THEN** its `hash` is null until the next sweep
- **AND** `verifyChain()` treats the unsealed tail as not yet vouched for, not as tampering

#### Scenario: Tampering is detected
@e2e exclude a tamper property needing a direct database edit of an audit row payload that a browser cannot make; asserted by PHPUnit

- **WHEN** a persisted audit row's payload is altered directly in the database
- **AND** `AuditHashService::verifyChain()` is run
- **THEN** it returns `valid: false`
- **AND** it identifies the index at which the chain breaks

#### Scenario: Post-cutover null hash is a break, not a skip
@e2e exclude a pure data rule (post-cutover null hash fails verifyChain()) needing a row state a browser cannot create; asserted by PHPUnit

- **WHEN** a row created after the hash-chain cutover marker has a null `hash`
- **AND** `verifyChain()` is run
- **THEN** it returns `valid: false`
- **AND** it does NOT silently count the row as `skippedNullHashes`

#### Scenario: Legacy pre-cutover rows are sealed by backfill
@e2e exclude a repair step (backfill seals legacy null-hash rows, idempotent on re-run) with no screen of its own; asserted by PHPUnit

- **WHEN** the backfill repair step runs against pre-existing null-hash rows
- **THEN** each row is sealed with `previousHash`/`hash` in insertion order
- **AND** re-running the step is a no-op (already-hashed rows are skipped)

### Requirement: Audit entries cannot be deleted through the service layer without an audited admin override

Service-layer helpers that delete audit rows SHALL NOT bypass the immutability
guarantee. `LogService::deleteLog()`/`deleteLogs()` SHALL either not exist or
SHALL require an admin caller and record an "immutability override" audit entry
before deletion, matching `LogService::clearAll()`.

#### Scenario: Non-admin cannot delete audit entries via the service
@e2e exclude a PHP service rule (LogService audit deletion refused for non-admins) with no screen of its own; the e2e rig signs in as admin and the UI offers no per-entry delete; asserted by PHPUnit

- **WHEN** a non-admin context invokes an audit-deletion service helper
- **THEN** the call is rejected
- **AND** no audit row is deleted

### Requirement: Authorization-configuration changes are durably audited

Changes to register/schema authorization and role definitions SHALL be persisted
as audit-trail rows via `AuditTrailMapper::createAuditTrailEntry()`, not recorded
only in the application log.

#### Scenario: Changing a schema's authorization writes an audit row
@e2e exclude no screen exists yet for authorization-change audit rows: AuthorizationAuditService logs the change to the application log only, so no audit-trail row appears; asserted by PHPUnit

- **WHEN** a schema's `authorization` block is modified
- **THEN** a hash-chained audit-trail row describing the change (actor, target,
  before/after) is persisted
- **AND** the row participates in `verifyChain()`

### Requirement: Seal passes MUST chain from the nearest prior SEALED row

The predecessor lookup for a seal pass MUST skip unsealed rows (`hash` NULL
or empty — fail-soft leftovers or pre-migration entries) and MUST return the
nearest PRIOR row with a non-empty `hash` as the `previousHash` source,
falling back to the genesis hash when no sealed predecessor exists.
This mirrors exactly how `verifyChain()` walks the chain (null-hash rows are
skipped and counted as `skippedNullHashes` while the last SEALED hash is
carried forward). Chaining from the immediately-prior row regardless of its
seal state would fall back to genesis whenever that row is unsealed,
producing a PERMANENT false chain break at that link.

#### Scenario: Unsealed predecessor does not break the chain
@e2e exclude a chaining rule (seal chains from the nearest sealed predecessor) needing an unsealed leftover a browser cannot create; asserted by PHPUnit

- **GIVEN** row N is an unsealed fail-soft leftover and row N-1 is sealed with hash `h`
- **WHEN** row N+1 is sealed
- **THEN** row N+1's `previousHash` is `h` (the nearest sealed predecessor), not the genesis hash
- **AND** `verifyChain()` over rows N-1..N+1 returns `valid: true` with `skippedNullHashes: 1`

#### Scenario: Predecessor lookup filters unsealed rows in the query
@e2e exclude a database query rule (predecessor lookup excludes null or empty hash) with no screen of its own; asserted by PHPUnit

- **WHEN** the predecessor hash for a seal pass is read
- **THEN** the lookup query excludes rows with `hash` NULL or empty
- **AND** returns the highest-id remaining row below the sealed row's id

### Requirement: A bounded, resumable seal pass SHALL drain unsealed audit rows in chain order

The app SHALL provide a single seal-backlog driver, exposed both as an `occ`
command and as a scheduled background job, that finds audit-trail rows with a
null or empty `hash` and seals them through `AuditHashService::sealRows()`.

The driver SHALL process rows in **ascending id order**, SHALL cut work into
windows bounded by **both** a maximum unsealed-row count and a maximum id span,
and SHALL commit each window independently so an interrupted pass loses at most
one window. The driver SHALL NOT run two windows concurrently.

#### Scenario: A backlog is drained in ascending id order
@e2e exclude a background job and occ command (SealAuditBacklogJob / SealAuditBacklogCommand drain in id order) with no screen of its own; asserted by PHPUnit

- **GIVEN** audit rows with null `hash` exist across a wide id range
- **WHEN** the seal pass runs to completion
- **THEN** every previously unsealed row has a non-null `hash`
- **AND** each sealed row's `previousHash` equals the `hash` of the nearest
  preceding sealed row (or the genesis seed)
- **AND** `verifyChain()` returns `valid: true` over the drained range

#### Scenario: An interrupted pass resumes without gaps or rework
@e2e exclude a background job property (an interrupted seal-backlog pass resumes without rework) with no screen of its own; asserted by PHPUnit

- **GIVEN** a seal pass is interrupted after committing some windows
- **WHEN** the pass is started again
- **THEN** it resumes from the first still-unsealed row
- **AND** rows sealed by the earlier run are not read for hashing again
- **AND** the resulting chain verifies identically to an uninterrupted run

#### Scenario: A window is bounded by span as well as by row count
@e2e exclude a background job property (seal-backlog windows bounded by id span and row count) with no screen of its own; asserted by PHPUnit

- **GIVEN** unsealed rows are sparsely interleaved among sealed rows
- **WHEN** the driver cuts a window
- **THEN** the window covers at most the configured maximum id span
- **AND** the number of full rows loaded into memory is bounded by the number of
  unsealed rows in the window, not by the window's id span

#### Scenario: Re-running a fully drained backlog is a no-op
@e2e exclude a background job property (a drained seal-backlog pass issues no UPDATE) with no screen of its own; asserted by PHPUnit

- **GIVEN** no audit rows have a null or empty `hash`
- **WHEN** the seal pass runs
- **THEN** it seals zero rows
- **AND** it issues no `UPDATE` against the audit-trail table

### Requirement: The seal pass SHALL NEVER re-hash an already-sealed row

A row whose `hash` is non-null and non-empty SHALL contribute its stored `hash`
as the next chain link and SHALL NOT be recomputed, rewritten, or included in any
`UPDATE` issued by the seal pass — even when it falls inside a window's id range.

Recomputing a sealed row would overwrite a valid link and produce a false tamper
alarm on the next verification, which is the exact failure the chain exists to
detect.

#### Scenario: Sealed rows interleaved in a window are left untouched
@e2e exclude a background job property (the seal-backlog UPDATE never rewrites sealed rows) with no screen of its own; asserted by PHPUnit

- **GIVEN** a window's id range contains both sealed and unsealed rows
- **WHEN** the seal pass processes that window
- **THEN** the `UPDATE` affects only the unsealed rows
- **AND** every sealed row's `hash` and `previousHash` are byte-identical before
  and after the pass

### Requirement: The scheduled seal job SHALL be hard-bounded per invocation

The background job SHALL cap the work it performs in a single invocation by both
a maximum number of rows and a maximum wall-clock duration, and SHALL exit
cleanly when either cap is reached, leaving the remaining backlog for the next
run.

The job SHALL NOT hold the seal lock across windows, and SHALL abandon the
current window — not the whole pass — when the lock cannot be acquired, so that
foreground writes are never starved.

#### Scenario: A large backlog does not produce a long-running job
@e2e exclude a background job property (SealAuditBacklogJob stops at its row and time caps) with no screen of its own; asserted by PHPUnit

- **GIVEN** a backlog far larger than one invocation's cap
- **WHEN** the job runs
- **THEN** it stops at the cap and exits cleanly
- **AND** the next invocation continues from where it stopped

#### Scenario: Lock contention yields instead of blocking writers
@e2e exclude a background job locking property (SealAuditBacklogJob abandons a window on lock contention) not observable in a page; asserted by PHPUnit

- **GIVEN** the seal lock is held by a foreground write
- **WHEN** the job attempts a window
- **THEN** it abandons that window without error
- **AND** the pass continues at the next invocation
- **AND** no foreground insert is blocked waiting on the job

### Requirement: Verification SHALL distinguish legacy unsealed rows from unsealed rows written after the cutover

`verifyChain()` SHALL classify a row with a null or empty `hash` using a
persisted cutover marker recorded when the hash-chain migration ran (on a
fresh install, whose migrations run schema-only, by the `PrepareAuditSealing`
install repair step, which records it before any audit row is written).

Rows created **before** the marker SHALL continue to be counted as
`skippedNullHashes` without failing the chain. Rows created **after** the marker
SHALL fail verification: `verifyChain()` SHALL return `valid: false` and SHALL
NOT count them as skipped.

The result SHALL additionally report the number of post-cutover unsealed rows so
a backlog is visible to callers rather than hidden behind a passing boolean.

This replaces the current behaviour, in which every null hash is skipped
unconditionally and the chain reports `valid: true` regardless of how many rows
were never sealed.

#### Scenario: A post-cutover unsealed row breaks the chain
@e2e exclude a PHP service call (verifyChain() fails on a post-cutover null hash) needing a row state a browser cannot create; asserted by PHPUnit

- **GIVEN** an audit row created after the cutover marker has a null `hash`
- **WHEN** `verifyChain()` runs
- **THEN** it returns `valid: false`
- **AND** the row is not counted in `skippedNullHashes`
- **AND** the post-cutover unsealed count is non-zero in the result

#### Scenario: Legacy pre-cutover rows still do not break the chain
@e2e exclude a PHP service call (verifyChain() skips pre-cutover null hashes) needing legacy rows a browser cannot create; asserted by PHPUnit

- **GIVEN** audit rows created before the cutover marker have null hashes
- **AND** every post-cutover row is sealed
- **WHEN** `verifyChain()` runs
- **THEN** it returns `valid: true`
- **AND** the legacy rows are counted in `skippedNullHashes`

#### Scenario: A drained backlog restores a passing chain
@e2e exclude a background job outcome (seal-backlog drain turns verifyChain() valid) needing a post-cutover backlog a browser cannot create; asserted by PHPUnit

- **GIVEN** `verifyChain()` reports `valid: false` because of post-cutover
  unsealed rows
- **WHEN** the seal pass drains the backlog
- **AND** `verifyChain()` is run again
- **THEN** it returns `valid: true`
- **AND** the post-cutover unsealed count is zero

### Requirement: Changing the canonical form is a verify-then-rechain migration @e2e exclude migration-time integrity operation with no user-facing surface; asserted by migration tests over seeded chains

A change to the canonical form or the genesis seed SHALL be performed as a single migration that, in order:

1. verifies the existing chain **against the canonical form the existing rows were sealed under**, not the incoming one;
2. durably records that verdict — whether the chain was intact, and if not, where it first broke — before any row is altered;
3. re-seals every row under the new seed and canonical form.

The verification in step 1 SHALL use a frozen copy of the outgoing canonicaliser retained in the codebase for that purpose. Verifying with the incoming canonicaliser would report every pre-existing row as broken regardless of whether it had been tampered with, making the verdict indistinguishable between a healthy chain and a compromised one — and a re-chain then permanently conceals the difference.

The recorded verdict SHALL be readable after the migration completes. A re-chain over a chain that did not verify is permitted, but SHALL NOT be silent.

#### Scenario: An intact chain is re-sealed and recorded as intact
- **WHEN** the migration runs against a chain that verifies under the outgoing canonical form
- **THEN** the verdict recorded before re-sealing states the chain was intact and names the number of rows verified
- **AND** every row is afterwards sealed under the new seed
- **AND** verification under the new canonical form succeeds
- @e2e exclude a repair step with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Repair\RechainAuditTrailPreVerifyTest::testAnIntactChainIsRecordedValid (seen red with every row treated as a mismatch), the verdict stored before the re-seal by RechainAuditTrailForFlowAttributionTest::testItRecordsAVerdictAndThenReSeals

#### Scenario: A broken chain is recorded before it is re-sealed over
- **WHEN** the migration runs against a chain that does NOT verify under the outgoing canonical form
- **THEN** the recorded verdict states the chain was broken and identifies where
- **AND** that verdict remains readable after the re-seal has made the break undetectable
- @e2e exclude a repair step with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Repair\RechainAuditTrailPreVerifyTest::testATamperedRowIsNamedInTheVerdict (the verdict is invalid and names the tampered row's id; seen red with the hash comparison skipped)

#### Scenario: The pre-check uses the outgoing canonical form
@e2e exclude a migration rule (pre-rechain verification uses the frozen outgoing canonicaliser) with no screen of its own; asserted by PHPUnit
- **WHEN** the pre-migration verification runs
- **THEN** it computes canonical JSON without the fields the migration is introducing
- **AND** a chain sealed before the migration verifies as intact

#### Scenario: Re-sealing is resumable and idempotent
@e2e exclude a migration rule (an interrupted re-seal resumes without double-sealing) with no screen of its own; asserted by PHPUnit
- **WHEN** the migration is interrupted part-way and re-run
- **THEN** it completes the re-seal without double-sealing rows already migrated
- **AND** the final chain verifies end to end

#### Scenario: Tombstoned rows survive the re-seal as tombstones
@e2e exclude a migration rule (retention tombstones carried through the re-seal) with no screen of its own; asserted by PHPUnit
- **WHEN** the chain being re-sealed contains rows purged under retention
- **THEN** those rows are carried forward as declared tombstones
- **AND** the re-sealed chain does not report them as breaks

### Requirement: Batched audit inserts are sealed into the hash chain in one pass

Hash-chain sealing MUST be batched whenever audit-trail rows are persisted in
batches (bulk saves): one range SELECT, one previous-hash SELECT,
and one UPDATE per batch instead of three queries per row. Batched sealing
MUST produce a chain that `verifyChain()` verifies identically to per-row
sealing: rows are hashed in id order; the first unsealed row chains onto the
hash of the row immediately before the range (or the genesis hash);
already-sealed rows inside the range are left untouched but contribute their
stored hash as the chain link; unsealed rows interleaved by concurrent
writers are sealed with the same deterministic value their own per-row
sealing would compute. Batched sealing MUST remain fail-soft: a sealing
failure logs and leaves rows unhashed rather than losing the audit records.

#### Scenario: Batch chains from genesis
@e2e exclude a PHP service call (sealRows() on a bulk-save batch chains from genesis in one UPDATE) with no screen of its own; asserted by PHPUnit

- **GIVEN** an empty audit table and a batch of two freshly inserted rows
- **WHEN** the batch is sealed
- **THEN** row 1's hash is `sha256(genesisHash . canonicalJson(row1))` with `previous_hash = genesisHash`
- **AND** row 2's hash chains onto row 1's computed hash
- **AND** both are persisted in a single UPDATE statement

#### Scenario: Sealed rows in the range are adopted, not rewritten
@e2e exclude a PHP service call (sealRows() adopts already-sealed rows in its range) with no screen of its own; asserted by PHPUnit

- **GIVEN** a row already sealed by per-row sealing sits inside the batch's id range
- **WHEN** the batch is sealed
- **THEN** that row's stored hash and previous_hash are not modified
- **AND** the next unsealed row chains onto that stored hash

#### Scenario: Batched and per-row sealing verify identically
@e2e exclude a PHP service call (verifyChain() over batch-sealed rows) with no screen of its own; asserted by PHPUnit

- **WHEN** `verifyChain()` runs over a section of the chain sealed by the batched path
- **THEN** every recomputed hash matches the stored hash exactly as it would for per-row-sealed entries

### Requirement: A tombstone SHALL be proven by the tombstone ledger @e2e exclude integrity check with no user-facing surface; asserted by unit tests over a forged and a lawful tombstone

`purged_at` is not part of the canonical form, so the audit chain alone cannot
tell a lawful purge from a `purged_at` written straight into the table (#2328).
Every purge that tombstones audit rows (the retention purge and the destruction
of one object's trail) SHALL append one entry per tombstoned row to the
tombstone ledger (`openregister_audit_tombstones`) in the same transaction as
the tombstone: the audit row's id, its stored hash, the reason and the time.
If the entry cannot be written, the tombstone SHALL roll back.

The ledger is a hash chain of its own. Once the audit chain is keyed, each new
link SHALL be an HMAC under the chain key; an unkeyed entry after a keyed one
SHALL be a break. The main chain's canonical form and stored hashes SHALL NOT
change.

The tombstones that existed before the ledger SHALL be taken in once, as
`pre-ledger` entries (repair step `AdoptAuditTombstoneLedger`, also run on a
fresh install). After that, `verifyChain()` SHALL report a tombstone without a
matching ledger entry (missing, or naming another hash) as a break at that row,
SHALL count pre-ledger tombstones as `unprovenTombstones`, SHALL include the
ledger's own walk as `tombstoneLedger`, and SHALL return `valid: false` when that
walk breaks.

#### Scenario: A lawful tombstone still verifies
@e2e exclude a PHP service call (verifyChain() counts a retention-purge tombstone in purgedTombstones) needing a retention purge a browser cannot trigger; asserted by PHPUnit

- **GIVEN** an audit row tombstoned by the retention purge
- **WHEN** `verifyChain()` runs
- **THEN** it returns `valid: true`
- **AND** `purgedTombstones` counts the row

#### Scenario: A forged tombstone breaks the chain
@e2e exclude a tamper property needing a direct database UPDATE of purged_at that a browser cannot make; asserted by PHPUnit

- **GIVEN** an audit row whose `purged_at` was set and payload blanked by a direct UPDATE, not by a purge
- **WHEN** `verifyChain()` runs
- **THEN** it returns `valid: false` with `brokenAt` at that row

#### Scenario: Tombstones from before the ledger are counted, not proven
@e2e exclude a pure data rule (pre-ledger tombstones counted in unprovenTombstones) with no screen of its own; asserted by PHPUnit

- **GIVEN** tombstones that existed when the ledger was adopted
- **WHEN** `verifyChain()` runs
- **THEN** they verify and are counted in `unprovenTombstones`
- **AND** a tombstone written after adoption without an entry is never adopted

#### Scenario: An edited ledger breaks verification
@e2e exclude a tamper property needing a direct database edit of the tombstone ledger that a browser cannot make; asserted by PHPUnit

- **GIVEN** a ledger entry changed after it was written, or an unkeyed entry appended after a keyed one
- **WHEN** `verifyChain()` runs
- **THEN** `tombstoneLedger.valid` is false and the report is `valid: false`
