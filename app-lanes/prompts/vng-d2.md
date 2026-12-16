# Lane vng-d2: a storage that refuses a deletion, PoC for acceptance (deadline TODAY, 16 December 2026)

Build deliverable D2 of the VNG Common Ground assignment "Nextcloud archiefwaardige opslag" as a proof of concept the client can accept this year. Architecture choice (a) is confirmed by the client: **the storage layer itself can refuse a deletion** (S3 Object Lock); Nextcloud's job is to honour that refusal and report it, not to hold retention rules of its own. The work goes into the public repo https://github.com/ConductionNL/archiefmeta (AGPL-3.0, base `development`; not a fleet app: you open the PR, the coordinator reviews and merges).

**Urgency (Ruben, 16 Dec): this must be finished today.** Build the whole lane in one go; open the PR as soon as the first criterion is green and keep pushing to it. If something cannot be finished today, push what works, say exactly what is left in the PR body and in COORDINATOR-QUEUE.md, and still finish the lane.

## Read first
- `docs/project/d2-ontwerp.mdx` (the D2 design, Dutch), `docs/project/d1-analyse.mdx` (choice (a)), and the evidence: `docs/evidence/s3-object-lock-deletes.md`, `docs/evidence/s3-object-lock-ceph-compliance.md`. Core facts: Nextcloud deletes on S3 without a VersionId, so Object Lock never refuses and Nextcloud reports success while the bytes stay.
- A Nextcloud maintainer confirmed (nextcloud/server#66498, 3 Dec 2026): a storage or storage wrapper can already refuse with `OCP\Files\ForbiddenException`, and its message reaches WebDAV clients. That is the route: no core change.
- The record id (D5): archiefmeta PR #11, `docs/evidence/record-id-live.md`. Every log line must carry it.

## The two scenarios (both are acceptance criteria, with logging and automated tests)
1. **A deletion during a retention period is refused.** A storage wrapper in archiefmeta, applied to S3 storages (primary object storage and files_external S3 mounts), checks before a delete (file, folder, and the move into the trash bin, since that is what a user's delete does) whether the object's current version has an Object Lock retention date in the future or a legal hold. If so it throws `ForbiddenException` with a readable, translated reason ("... is protected by the storage until 1 March 2031", "... is under legal hold"). A folder is refused when any object in it is locked, and nothing is deleted. Objects without a lock behave exactly as before.
2. **A deletion after a registered destruction decision is carried out.** A decision is registered with a reference, date, who took it, and the record ids it covers (an occ command, and a read-only listing; an admin page is optional). Carrying out the destruction for those records deletes every version of the object in the storage with a **separate storage account** that has the right to bypass GOVERNANCE retention (configured by the admin, never the account Nextcloud normally uses), and removes the file from Nextcloud cleanly. In COMPLIANCE mode, or under legal hold, the destruction is refused with the reason and the retain-until date. Never more than the decision covers.

**Logging**: every refusal, every registered decision and every destruction is written to Nextcloud's log (and the audit log when admin_audit is enabled) with: record id, path, storage, user, mode, retain-until or legal hold, and the decision reference.

**Keep it scoped**: this is Nextcloud honouring the storage's own lock. No retention labels, no retention policies, no policy UI. Name things by what they do (storage lock, destruction decision), generic, configurable on/off by the admin, off by default.

## Automated tests
Unit tests for every class (mock the S3 client). Plus integration tests for both scenarios against a real S3 with Object Lock (MinIO in GOVERNANCE and COMPLIANCE mode) and a real Nextcloud, as a GitHub Actions workflow in archiefmeta (`workflow_dispatch` and push to `development`, service containers). Run it once via workflow_dispatch on your branch and link the green run. If the D5 lane (vng-d5) already added an integration workflow, extend it instead of adding a second one.

## Deliver
- Branch `feat/d2-storage-lock-and-destruction` from `development`, PR to `development` titled `feat(retention): honour the storage lock and destruction decisions (D2)`. Do NOT merge.
- An English evidence page `docs/evidence/d2-acceptance.md`: per scenario the commands, HTTP status and message, bucket listings before and after (list-object-versions), the log lines, and the green workflow run. Redact credentials.
- Update `docs/project/d2-ontwerp.mdx` (Dutch) with what was built and what stays upstream (the core fix for per-key delete errors and a typed refusal in core are upstream topics, not part of this PoC).
- `composer check`, `npm run lint`, `npm run build`, and `npm run build` in `docs/` green.
- When the PR is open with both scenarios shown, write `MERGE PLEASE archiefmeta#<n> (vng-d2)` in COORDINATOR-QUEUE.md on this branch, create `accounts/done/vng-d2`, and say finished.

## Rules
- No AI trailers in commits or PRs (no Assisted-by, no Co-Authored-By, never Signed-off-by).
- Never name the market apps MetaVox, DoCoNEXT or RegVox anywhere. Do not describe other vendors' products or plans.
- No credentials in any commit. No em-dashes in prose; sentence case headings.
- Do not touch any nextcloud/* repository. Kill processes by PID only.
