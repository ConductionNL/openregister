# Lane or-audit-writeonly-1220: the audit trail honours writeOnly for every reader, admins included, and at rest

Repository: ConductionNL/openregister, base `main` (one PR), plus the integriq e2e branch named below.

## Finding (pool cx-4, 20 Dec 2026)
The admin audit-trail paths (AuditTrailController::trailOfObject → adminObjectLogsPage, `GET /api/audit-trails`, and the export) mask only explicit-reveal properties. They never strip `writeOnly` ones. The object GET does strip them for admins (PropertyRbacHandler: "writeOnly applies to EVERYONE, including admin"), so history and object views disagree. The values are also stored in the audit table at rest.

## Decision (coordinator, 20 Dec)
Strip writeOnly everywhere, consistent with PropertyRbacHandler. Do not narrow integriq's REQ-ACS-001.

## Do
1. Apply HistoryEntryRedactor's writeOnly strip (top-level and declared nested properties) on every audit read path: the admin history, list and export paths, not just the non-admin ones.
2. Stop persisting writeOnly values in new audit entries. Record that the property changed, with a marker such as `[writeOnly changed]`, and drop the value.
3. A repair step (migration or occ command, idempotent, batched) that redacts writeOnly values already stored in existing audit rows, schema by schema.
4. Spec delta on audit-trail-immutable: the writeOnly requirement covers every reader and storage. Add PHPUnit for each path, the write side and the repair step.
5. Make integriq's parked red e2e (`feature/cov-integriq-lti-writeonly-e2e-20261220`) green against the fix and open its PR.

## Disclosure
openregister is public. Keep the PR title and body neutral, e.g. "audit trail honours writeOnly for all readers and at rest". Name no affected app, no property and no instance. Do not open an issue. Hand back with `READY openregister#<n> or-audit-writeonly-1220`, and put the key rotation question (which LTI and other writeOnly secrets may have been viewed) in accounts/FOR-RUBEN.md under `## or-audit-writeonly-1220`.

Finished when both PRs are READY. Then create accounts/done/or-audit-writeonly-1220.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Never print a secret value in logs, tests or the queue.
