# Lane vng-upstream-verify-trash: the refused folder delete with the trash bin ON

Follow-up to lane vng-upstream-verify (archiefmeta PR #24, merged; read `docs/evidence/upstream-fixes.md`, `tests/Upstream/verify.sh`, `.github/workflows/upstream-fixes.yml` in https://github.com/ConductionNL/archiefmeta). Case 1 (a folder delete that the S3 storage refuses) was verified with the trash bin OFF. In real installations the trash bin is ON, and then a delete on an external mount becomes a move into the trash (copy to primary storage, then delete on the S3 mount). That is the path where the original bug also gave new file ids ("trash move failed, removing trash metadata and payload").

## Do
Extend `verify.sh` and the workflow with case **1t**: case 1 with `files_trashbin` enabled, stock and patched, on Nextcloud stable35. Record: HTTP status, file ids before and right after (filecache), the bucket listing, what lands in the trash (`/remote.php/dav/trashbin/<user>/trash/`, and any trash copy on primary storage), and the log lines.
Expected patched: the refusal is not reported as success, the objects stay, the files keep their ORIGINAL ids, and nothing half-deleted is left in the trash (no copy in the trash of files that still exist on the mount). If the patched behaviour with the trash bin on is not like that, describe exactly what happens (do not change the patch) and say whether a fix belongs in files_trashbin or in the same AmazonS3 change.

Add the result to `docs/evidence/upstream-fixes.md` (a 1t row and section). Run via the workflow until green or until the behaviour is clearly recorded.

## Deliver
Branch `test/upstream-fixes-trash` from `development`, PR to `development`, opened as a DRAFT and kept a draft. When done: `- <UTC> vng-upstream-verify-trash (pool <worker>) READY archiefmeta#<n>` in COORDINATOR-QUEUE.md, `accounts/done/vng-upstream-verify-trash`, and say finished.

## Rules
Never touch any nextcloud/* repository. No AI trailers in commits or PRs. Never name MetaVox, DoCoNEXT or RegVox. No credentials in commits. No em-dashes in prose. Kill processes by PID only.
