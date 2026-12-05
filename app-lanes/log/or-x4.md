# or-x4 log (OpenRegister overflow lane)
- 2026-12-05T13:03:19Z run 1 start; START OVERFLOW openregister/upload-malware-scan (3.2 Newman, 3.3 e2e live with a sandbox clamd stand-in) branch app-lane/or-x4/upload-malware-scan
PHASE 1 BUILD
- 2026-12-05T13:32:24Z START OVERFLOW nextcloud-vue/upload-malware-scan branch app-lane/or-x4/upload-malware-scan-nextcloud-vue (files plugin posts to /api/v1/.../filesMultipart, which OR does not alias: every upload through OR's upload dialog 404s; refusals show the slug, not the sentence)
- 2026-12-05T13:42:21Z MERGED nextcloud-vue#2870 (files plugin posts files-multipart under /api/v1; 422 slug gives way to the server sentence; CnFilesTab shows it)
- 2026-12-05T13:42:21Z MERGED upload-malware-scan openregister#12021: 3.2 Newman 18/18 live, 3.3 e2e 1/1 live (NC34+PG16, files_antivirus 6.5.1 + archive-aware clamd stand-in). Fixed: MalwareScanGate named only the zip when the engine flags archives (ClamAV); UploadFiles dialog showed a refused upload as success. Open: 3.1 (CI log), V.1-V.5 (procedure). OR lock needs nextcloud-vue >= #2870 (next -dev) for the 3.3 spec.
- 2026-12-05T13:43:39Z START OVERFLOW openregister/object-quota-per-organisation 4.2 (hermiq schedule quota onto x-openregister-quota) branch app-lane/or-x4/object-quota-per-organisation-hermiq
- 2026-12-05T13:46:12Z MERGED+ARCHIVED object-quota-per-organisation openregister#12029 (4.2 already done in hermiq development: register v0.86.2 annotation + ScheduleQuota::status(); live interface resolution checked; no hermiq PR needed)
- 2026-12-05T13:49:34Z START OVERFLOW openregister/notification-scheduled-filter-grammar (6.1 census replay) branch app-lane/or-x4/notification-scheduled-filter-grammar
- 2026-12-05T13:50:13Z MERGED notification-scheduled-filter-grammar 6.1 openregister#12035 (171 fleet filters parse; 106 legacy-runnable select the same objects, 26,146 objects / 0 differing). Open: 5.3 (.github gate-18), 6.2 (needs softwarecatalog), 6.3 (decision issue)
- 2026-12-05T13:54:45Z MERGED notification-scheduled-filter-grammar 5.3 OR half openregister#12043; gate half .github#1025 open, MERGE PLEASE queued (merge refused: .github not in lane grant). Open: 6.2, 6.3
