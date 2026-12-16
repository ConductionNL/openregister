# Lane vng-d6: documentation for acceptance (deadline TODAY, 16 December 2026)

Write deliverable D6 of the VNG Common Ground assignment "Nextcloud archiefwaardige opslag": the documentation the client accepts. The site is the Docusaurus docs in the public repo https://github.com/ConductionNL/archiefmeta (`docs/`, published at https://archiefmeta.conduction.nl, base branch `development`; not a fleet app: open the PR, the coordinator merges).

The client said: the notes, test results and video are public, but together they are not yet the requested documentation. Needed are two documents, plus an acceptance overview.

**Urgency (Ruben, 16 Dec): this must be finished today.** Build the whole lane in one go; open the PR as soon as the first criterion is green and keep pushing to it. If something cannot be finished today, push what works, say exactly what is left in the PR body and in COORDINATOR-QUEUE.md, and still finish the lane.

## Read first
All of `docs/` (project pages in Dutch under `docs/project/`, app pages in English, evidence under `docs/evidence/`), the README, `appinfo/info.xml`, and the code layout under `lib/`.

## Write (Dutch, under `docs/project/`, wrapped in `<div lang="nl">` like the other project pages)
1. **Installatie en configuratie** (`installatie.mdx`): how to set up the proof-of-concept environment from scratch, so another public body can reproduce it without us:
   - Nextcloud 35 with S3 primary storage on a bucket with Object Lock (MinIO and Ceph RGW; versioning, default retention, GOVERNANCE versus COMPLIANCE), plus an external S3 mount;
   - installing and configuring archiefmeta (and files_versions_s3), every occ command and admin setting, the S3 tag and metadata keys (`mdto-*`, `record-id`), language;
   - how to run the tests and the integration workflow;
   - troubleshooting seen in practice (from the evidence pages).
   Use only public information and placeholders such as `<access-key>`; never real credentials.
2. **Architectuur** (`architectuur.mdx`): the components (Nextcloud server, archiefmeta, files_versions_s3, the storage, the register) and how they connect, as a diagram (Mermaid is fine); per request 1 to 6 where it lives; the four architecture choices (a) to (d) from `d1-analyse.mdx` with the decisions taken; what is built in this iteration and what stays upstream or later. Link the D1 analysis instead of copying it.
3. **Acceptatie** (`acceptatie.mdx`): one table per deliverable D1 to D6: the acceptance criteria from the assignment, where the result is (repository links, PRs, evidence pages, video), and the status. Include explicit links to the D3 test results and the repository, so the acceptance file reads on its own. Leave D2 and D5 rows pointing at `docs/evidence/d2-acceptance.md` and `docs/evidence/d5-acceptance.md` (other lanes write those; if they do not exist yet, add the link anyway and mark the status "in afronding").

Add the three pages to `docs/project/index.mdx`. Keep the Conduction voice: short sentences, concrete, no em-dashes, sentence case headings.

## Deliver
- Branch `docs/d6-documentation` from `development`, PR to `development` titled `docs(project): installation, architecture and acceptance (D6)`. Do NOT merge.
- `npm run build` in `docs/` green (if `docs/package-lock.json` is out of sync, use `npm install --no-package-lock` and say so).
- When the PR is open, write `MERGE PLEASE archiefmeta#<n> (vng-d6)` in COORDINATOR-QUEUE.md on this branch, create `accounts/done/vng-d6`, and say finished.

## Rules
- No AI trailers in commits or PRs (no Assisted-by, no Co-Authored-By, never Signed-off-by).
- Never name the market apps MetaVox, DoCoNEXT or RegVox anywhere. No budget figures, no names or quotes from private chats.
- No credentials. Do not touch any nextcloud/* repository.
