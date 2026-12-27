# Lane or-schema-sources-l1b: "Keep local" for update-from-source conflicts (follow-up to L1)

Read accounts/WORKER.md first. Repository ConductionNL/openregister. Change: `openspec/changes/schema-import-external-sources/` (design.md section 10, spec REQ for update from source).

Precondition: L1 (openregister#16763) is merged on origin/main (`lib/Service/SchemaImport/Fetch/SchemaDocumentFetcher.php` exists on main). If not, write `accounts/waiting/or-schema-sources-l1b` per WORKER.md and end.

## Gap (reported by lane L6, 22 Dec 23:32Z)
`ThreeWayMerge` applies a conflict only when it is listed in `resolvedConflicts`, and reimport answers 409 `conflicts_unresolved` otherwise. So the design's "Keep local" choice per conflict cannot be applied; the L6 dialog (openregister#16786) disables Apply with a sentence. Add an explicit way to keep the local value per conflict (e.g. a `keptConflicts` list next to `resolvedConflicts`, or a resolution value `local`), through the same update path (version bump, changelog, breaking-change gate). Unit tests for: all conflicts kept local, mixed take-upstream and keep-local, an unknown conflict key (422). Update the spec delta scenario and the API contract in design.md section 11.

If L6 (#16786) is still open, tell it in COORDINATOR-QUEUE.md which request field to send, so it can enable Apply.

Branch `feature/schema-import-external-sources-l1b` from origin/main; PR to main, non-draft, no `[skip ci]`, `MERGE PLEASE`. Verify with diff-check while building, `COMPOSER_PROCESS_TIMEOUT=0 COMPOSER_ALLOW_SUPERUSER=1 composer check:strict` once before push (inherited reds on untouched files are named, not fixed). Commits: Conventional Commits, no trailers. Own clone; kill by PID only. Never merge yourself.

## Hand back
Append `<UTC> or-schema-sources-l1b (pool <worker>) READY openregister#<pr> <sha> (<request field>)` to accounts/COORDINATOR-QUEUE.md, then say finished.
