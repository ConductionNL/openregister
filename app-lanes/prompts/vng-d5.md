# Lane vng-d5: durable object identity, finish for acceptance (deadline TODAY, 16 December 2026)

Finish deliverable D5 of the VNG Common Ground assignment "Nextcloud archiefwaardige opslag" so the client can accept it this year. The work goes into the public repo https://github.com/ConductionNL/archiefmeta (AGPL-3.0, base branch `development`; it is NOT a fleet app, so no merge lock and no cm_land: you open the PR, the coordinator reviews and merges).

**Urgency (Ruben, 16 Dec): this must be finished today.** Build the whole lane in one go; open the PR as soon as the first criterion is green and keep pushing to it. If something cannot be finished today, push what works, say exactly what is left in the PR body and in COORDINATOR-QUEUE.md, and still finish the lane.

## What exists (read first)
- The record id is built and merged (archiefmeta PR #11): a UUIDv7 per record, kept in the files metadata API, written as an S3 object tag (`record-id`) on every new version, a lookup table, `occ archiefmeta:resolve <id>`, a read-only OCS resolve endpoint, and re-linking when Nextcloud gives a file a new fileid. Read `docs/evidence/record-id-live.md`, the record-id docs page, and the code under `lib/` (search for RecordId / record-id) and `src/views/ArchiveTab.vue`.
- The project pages (Dutch) in `docs/project/`: `d1-analyse.mdx`, `mdto.mdx` (tags versus object metadata, the 10-tag limit), `demo-d3.mdx`.

## What the client asks for D5 (all four are acceptance criteria)
1. **The identifier visible in the Archive sidebar tab**, next to the D3 fields. Probably done: verify and screenshot.
2. **A resolver**: a durable reference (a URL form such as `https://<resolver>/r/<record-id>`) that leads to the object's current location from outside Nextcloud, so a shared link stays valid whatever the platform or storage. Build it as a **small standalone component in the archiefmeta repo** (own directory, own README, own tests, AGPL, no dependency on other Conduction apps), so another public body can reuse it without us. It must be able to work from what travels with the object: the `record-id` tag in the storage. Design the simplest thing that is honest about this, for example a tiny resolver that keeps an index fed by Nextcloud (webhook or periodic export from archiefmeta) and can rebuild that index from the bucket tags alone, and redirects to the current Nextcloud URL. Access control stays in Nextcloud: the resolver only redirects; it never serves content.
3. **Proof that the identifier stays the same after rename, move AND a change of storage**: primary S3 storage to an external S3 mount, external S3 to primary, and to and from a non-S3 (local) external storage. Nextcloud moves across storages as copy plus delete: check which events fire, and make sure such a move keeps the record id (today a copy gets a new id, which is right for a real copy but wrong for a cross-storage move). On non-S3 storage the id lives only in Nextcloud; say so clearly.
4. **Automated tests**: unit tests for everything new, plus an integration test that proves points 2 and 3 against a real S3 with versioning (MinIO with Object Lock is fine) and a real Nextcloud. Add it as a GitHub Actions workflow in archiefmeta (on `workflow_dispatch` and on push to `development`, service containers for MinIO and Nextcloud) so anyone can rerun it; run it once via workflow_dispatch on your branch and link the green run. If you also have Docker where you work, run it there first.

Also: every log line archiefmeta writes about a record (assign, re-link, resolve) carries the record id, so D2's logging can use it.

## Deliver
- Branch `feat/d5-resolver-storage-moves` from `development`, PR to `development` titled `feat(record-id): resolver and storage moves (D5)`. Do NOT merge.
- An English evidence page `docs/evidence/d5-acceptance.md`: one section per criterion with the commands and real outputs (status codes, ids before and after, the green workflow run link), and the screenshots. Redact every credential as `<redacted>`.
- Update the record-id docs page and `docs/project/mdto.mdx` where identification is described.
- `composer check` and `npm run lint`/`npm run build` green; `npm run build` in `docs/` green.
- When the PR is open with all four criteria shown, write `MERGE PLEASE archiefmeta#<n> (vng-d5)` in COORDINATOR-QUEUE.md on this branch, create `accounts/done/vng-d5`, and say finished.

## Rules
- No AI trailers in commits or PRs (no Assisted-by, no Co-Authored-By, never Signed-off-by).
- Never name the market apps MetaVox, DoCoNEXT or RegVox anywhere.
- No credentials in any commit. No em-dashes in prose; sentence case headings.
- Generic code, named by what it does. Kill processes by PID only.
- Do not touch any nextcloud/* repository.
