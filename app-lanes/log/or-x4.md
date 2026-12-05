# or-x4 log (OpenRegister overflow lane)
- 2026-12-05T13:03:19Z run 1 start; START OVERFLOW openregister/upload-malware-scan (3.2 Newman, 3.3 e2e live with a sandbox clamd stand-in) branch app-lane/or-x4/upload-malware-scan
PHASE 1 BUILD
- 2026-12-05T13:32:24Z START OVERFLOW nextcloud-vue/upload-malware-scan branch app-lane/or-x4/upload-malware-scan-nextcloud-vue (files plugin posts to /api/v1/.../filesMultipart, which OR does not alias: every upload through OR's upload dialog 404s; refusals show the slug, not the sentence)
