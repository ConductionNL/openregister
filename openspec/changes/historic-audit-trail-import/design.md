## Context

The audit trail is append-only and hash-chained (audit-trail-immutable): each row's `hash` is SHA-256 over the previous row's hash and the row's own data, in write order. A historic entry is written today but describes a moment years ago.

## Options

1. **Backdate `created`.** The entry looks native, but `created` no longer follows the chain's write order, retention (`expires`) would count from a past moment and could make an entry expire on the day it is imported, and nothing distinguishes a brought-in entry from one made here.
2. **Keep `created` as the write moment and add `occurredAt`** (chosen). The chain, retention and the "when did this enter our trail" question stay exactly as they are; the original moment is a separate, hashed column. Readers sort and show `occurredAt ?? created`.
3. **Store the history as an object property** (a JSON text field on the object). No schema change, but it is not sealed, not in the audit list, not filterable by user, and every consuming app invents its own shape. That is what migrations do today and why this change exists.

## Decision

Option 2. Entries are marked `cause: "import"` with the import's `importJobId` (both exist already: the import-rollback contract and run attribution), so an auditor can always separate imported history from history made in this instance, and a rollback of the import removes it with its objects.

`user` is stored as given (the uid the migration mapped the original author to); `userName` keeps the display name from the source system. The importer does not check that the uid exists: a former employee's history must survive the account.

## Reuse (ADR-008 / ADR-011)

- Write path: `AuditTrailMapper::recordImportedHistory()`, which builds the row with the mapper's own `actorEntry()` and writes it through the existing `insertHashChained()` (hash chaining, `importJobId`, `cause`), not a new writer. Core reaches it through `ImportedHistoryWriterInterface`.
- Historic gate: the existing `historic` option and administrator check in `RegistersController` / `RegisterImportCall`, and `KeepLifecycleStatesScope`.
- Timestamps: `ImportedRowHistory` parses `at` with PHP's `DateTime` and normalises it to UTC; it accepts any string `DateTime` reads, relative ones included (a known follow-up).
