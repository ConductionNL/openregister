# Lane vng-demo-video: demo video of iteration 1, recorded in CI

Make a new demonstration video for the VNG Common Ground assignment "Nextcloud archiefwaardige opslag", covering all built deliverables, recorded automatically in GitHub Actions so it can be re-recorded after every change. It serves as knowledge transfer until the online session with VNG and municipalities in early 2027. Repo: https://github.com/ConductionNL/archiefmeta (public, AGPL, base `development`; not a fleet app: open the PR, do not merge).

## Read first
- The existing video page `docs/project/demo-d3.mdx` (the first video covered only D3) and the evidence pages `docs/evidence/d2-acceptance.md`, `docs/evidence/d5-acceptance.md`.
- The acceptance workflows `.github/workflows/d2-acceptance.yml` and `.github/workflows/d5-acceptance.yml` and their scripts under `tests/Integration/`: they already build Nextcloud 35 on MinIO with Object Lock, an S3 external mount, a local mount, the destruction account and the resolver. Reuse them; do not build a second environment.
- The admin guides `docs/guide/storage-lock.md` and `docs/record-id.md`.

## What the video shows (Dutch captions, about 5 to 7 minutes)
Fictitious data only (the fictitious municipality "Zuiddrecht", a council decision, draft notes). 1440x900. Each step: the real UI where possible; where a command is the only way (occ, S3 listings), show it as a dark terminal panel overlaid on the page with the real command and its real output, credentials masked.
1. **D3, metadata.** The Archive sidebar tab: classification, retention period from the S3 lock, appraisal, information category, custodians, identifier, each with source and read time. Read-only.
2. **D5, identity.** The record id in the tab. Move the file to another storage (S3 mount, then local); the record id stays the same. Open the resolver link (`/r/<record-id>`) and land on the file in its new place.
3. **D2, scenario 1.** Delete a file under retention in Files: Nextcloud refuses and shows the reason with the date. A file without a lock deletes as before.
4. **D2, scenario 2.** Register a destruction decision for a record, carry it out, show the file gone in Nextcloud and every version gone from the bucket, and the log line with record id and decision reference. Show that a COMPLIANCE-locked record is refused with the reason.
5. A closing card: what this iteration delivered, what stays upstream, and the site `archiefmeta.conduction.nl`.

Captions follow the Conduction voice: short sentences, the user as subject, no em-dashes, sentence case. Show a title card first ("Archiefwaardige opslag in Nextcloud", the date, "Alles wat u ziet is echt, de gegevens zijn verzonnen").

## How
- A workflow `.github/workflows/demo-video.yml` (`workflow_dispatch` only) that sets up the environment the way the acceptance workflows do, seeds the demo data, runs a Playwright script (`tests/Demo/record.mjs` or similar, `recordVideo`, caption and terminal overlays injected into the page), converts to MP4 (H.264, yuv420p, faststart; ffmpeg is on the runner) and uploads it as an artifact.
- Run it via workflow_dispatch on your branch until the recording is clean. Check it frame by frame (contact sheets every 6 seconds): no dead time over about 3 seconds, no credentials, no browser error toasts, captions readable, every step visibly succeeds. Keep the MP4 under 25 MB.
- Commit the final MP4 as `docs/static/video/archiefmeta-demo-iteratie-1.mp4` and add a Dutch page `docs/project/demo.mdx` (title "Demonstratie iteratie 1", `<div lang="nl">` like the other project pages, the video, what each step shows with links to the evidence pages, and how to re-record it). Link it from `docs/project/index.mdx` and `docs/project/acceptatie.mdx` (D6 knowledge transfer row). Keep the old D3 video page.
- `npm run build` in `docs/` green.

## Deliver
- Branch `docs/demo-video-iteration-1` from `development`, PR to `development` titled `docs(project): demo video of iteration 1`. Open it as a DRAFT and keep it a draft; do NOT merge. When it is ready, write `- <UTC> vng-demo-video (pool <worker>) READY archiefmeta#<n>` in COORDINATOR-QUEUE.md, create `accounts/done/vng-demo-video`, and say finished.

## Rules
- No AI trailers in commits or PRs (no Assisted-by, no Co-Authored-By, never Signed-off-by).
- Never name the market apps MetaVox, DoCoNEXT or RegVox anywhere. No budget figures, no names or quotes from private chats.
- No credentials in any commit or frame. Do not touch any nextcloud/* repository. Kill processes by PID only.
