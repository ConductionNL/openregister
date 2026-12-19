# Lane vng-upstream-verify: prove two Nextcloud fixes live before they are submitted

Two small fixes for Nextcloud are ready, with unit tests, but have never run against a real Nextcloud. Ruben submits them upstream himself (Nextcloud's AI policy); this lane only produces the live proof. The patches are next to this prompt on the state branch:

- `app-lanes/prompts/vng-upstream-verify/server-batchdelete.patch`: nextcloud/server, applies on master `6888a65e5`. `AmazonS3::batchDelete()` (apps/files_external) now reads the `Errors` of `deleteObjects` and returns false, so a folder delete the storage refuses fails instead of answering 204. Related upstream issue: nextcloud/server#67573.
- `app-lanes/prompts/vng-upstream-verify/files_versions_s3-refused-delete.patch`: nextcloud/files_versions_s3, applies on master `2e00595` (1.3.3 plus the audit logging of #216). A version delete that the storage refuses (Object Lock, legal hold, bucket policy) now answers 403 with the reason instead of 500.

## Background (read first)
In https://github.com/ConductionNL/archiefmeta: `docs/evidence/s3-object-lock-deletes.md` (scenario G: a bucket policy denies deletes inside a folder; Nextcloud answers 204, nothing is deleted, the files get new ids within the same request) and the acceptance workflows `.github/workflows/d2-acceptance.yml` / `d5-acceptance.yml` with `tests/Integration/`, which already set up Nextcloud on MinIO with Object Lock and an S3 external mount. Reuse that setup.

## Do
Add a workflow `.github/workflows/upstream-fixes.yml` to archiefmeta (`workflow_dispatch` only) and a script `tests/Upstream/verify.sh`, with the two patches committed under `tests/Upstream/patches/`. For Nextcloud 35 (stable35; the delete paths are identical on master) run each case twice, **stock** and **patched** (patch applied to the server's `apps/files_external/lib/Lib/Storage/AmazonS3.php` and to the installed files_versions_s3 app; the server patch's unit test file is not needed in the container):

1. **Folder delete refused by the storage** (scenario G): an S3 external mount on a bucket whose policy denies `s3:DeleteObject` under `folder/*`; three files in `folder/`. Record file ids, `DELETE` the folder via WebDAV, record the HTTP status, the filecache rows (file ids) right after, the bucket listing, and the log lines.
   Expected stock: 204, objects remain, new file ids. Expected patched: not 204 (a 4xx/5xx refusal), objects remain, the ORIGINAL file ids, one log line per refused key.
2. **Control**: the same on a bucket without the deny policy: stock and patched both delete normally (204, objects gone). The fix must not break normal deletes.
3. **Locked version delete** (files_versions_s3, primary object storage on a bucket with Object Lock GOVERNANCE and default retention): upload a file twice, `DELETE /remote.php/dav/versions/<user>/versions/<fileid>/<versionId>` on the older version. Expected stock: 500. Expected patched: 403 with the message ("This version is protected by the storage until <date>"), the version still in the bucket (list-object-versions), and NO audit event "Version ... was deleted". Also: legal hold on the version gives the legal-hold message. And the response body must not contain the storage endpoint URL.
4. **Control**: deleting an unlocked older version still works (204, version gone, audit event present).

Also run the server patch's unit test (`apps/files_external/tests/Storage/Amazons3BatchDeleteTest.php`) and the files_versions_s3 unit tests on their current masters, and record the result.

Run the workflow via workflow_dispatch on your branch until it is green and the outputs match the expectations, or until you find a real defect in a patch. A defect in a patch: describe it exactly (case, expected, actual) in the PR body and in COORDINATOR-QUEUE.md; do not rewrite the patch yourself beyond an obvious one-line fix, and then say so.

Write an English evidence page `docs/evidence/upstream-fixes.md`: per case stock versus patched, with the real status codes, ids, listings and log lines, and the green run URL. Redact credentials.

## Deliver
Branch `test/upstream-fixes` from `development`, PR to `development`, opened as a DRAFT and kept a draft (the coordinator merges). When done, write `- <UTC> vng-upstream-verify (pool <worker>) READY archiefmeta#<n>` in COORDINATOR-QUEUE.md, create `accounts/done/vng-upstream-verify`, and say finished.

## Rules
- Never touch any nextcloud/* repository: no push, no issue, no PR, no comment.
- No AI trailers in commits or PRs. Never name MetaVox, DoCoNEXT or RegVox. No credentials in commits. No em-dashes in prose. Kill processes by PID only.
