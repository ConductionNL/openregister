# Lane versioniq-catalogue-oom-1224 (coordinator, 24 Dec 2026, priority 0)

Rules: accounts/WORKER.md. No AI trailers. Kill processes by PID only.

Finding (lane zuiddrecht-seed-upgrade-path-1223, 24 Dec 01:54Z): on a 16-app Nextcloud 35.0.4 install with cron at memory_limit 512M, the cron process dies inside versioniq `AdvisoryRefreshJob` (AppStoreSource::readCataloguePage, endpoint `apps.json?filter=<app>&page=1`, "tried to allocate 17133568 bytes", process peak 510 MB). versioniq main fetches the whole ~17-31 MB app-store catalogue once PER installed app (AppStoreSource.php:432; its own docblock says the filter is ignored), and line 441 already builds the platform catalogue. On the public demo tenant zuiddrecht-prod this job (every 12 h) kills whatever else runs in the same cron process, including the demo seed.
Also: versioniq stores app-store payloads as LAZY app config (`appstore.payload.*`, ~18 MB); the first read of any lazy key loads all lazy values and writes them to Redis as one blob (an OOM source at 512M).

Task: fix it in versioniq, PR to main:
1. Fetch the catalogue once per job run and look every installed app up in it (or stream/decode one page and drop it), so peak memory no longer scales with the number of installed apps.
2. Move the app-store payloads out of app config into a cache or app data file, with a migration that removes the old lazy keys.
3. Unit tests, and measure: cron at 512M on a 16-app install (the zuiddrecht pins) keeps AdvisoryRefreshJob well under 128 MB; report before/after peak.
MERGE PLEASE with the numbers; the coordinator merges and rolls versioniq out to zuiddrecht-prod.
