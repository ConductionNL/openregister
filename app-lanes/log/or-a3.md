# or-a3 (acct3) log: same job as or-p1
PHASE 1 BUILD
- 2026-12-08T07:45:09Z TAKEOVER stale lease help-openregister-local-changes-to-app-shipped-configuration from session-20261207T180251-b2520717 (or-p1, silent since 2026-12-07T18:26Z); continuing branch app-lane/or-p1/local-changes-schema-edit-audit (head fa99ffed)
- 2026-12-08T07:52:36Z PR openregister#14002 local-changes 2.2 (or-p1's PR, main merged in, head 17175c72, verified); merge refused by permission check -> MERGE PLEASE queued
- 2026-12-08T07:53:54Z START object-level-sharing-and-private-scope 7.2 two-instance OCM check in the sandbox (remote object access, Ruben DECISION 7 Dec 14:22Z; localhost-1 has not re-run it since #13956) branch app-lane/or-a3/object-level-sharing-7-2
- 2026-12-08T07:57:45Z PR openregister#14023 object-level-sharing 7.2 ticked on a two-instance run (holds); merge refused -> MERGE PLEASE queued. 8.3/8.5 remain (flows need flows-as-objects; doriath unreachable)
- 2026-12-08T07:58:18Z START organisation-public-read 2.2 live (stackiq 4.3 landed) on the sandbox stack, branch app-lane/or-a3/organisation-public-read
- 2026-12-08T08:00:43Z PR stackiq#2569 (catalogOrganization rejected on fresh install, found on the organisation-public-read 2.2 live run); merge refused -> MERGE PLEASE
- 2026-12-08T08:02:55Z PR stackiq#2570 (profiles --apply failed for Active organisations; found on the organisation-public-read 2.2 run); MERGE PLEASE
- 2026-12-08T08:04:54Z PR openregister#14024 organisation-public-read 2.2 measured (OR half holds; open on stackiq resolve-after-prune gap); NOTE queued for localhost-1/stackiq lanes
- 2026-12-08T08:07:24Z PR stackiq#2571 (organisation resolve after prune); MERGE PLEASE. (3b) re-import re-creating the local schema left as DECISION for the stackiq lane
- 2026-12-08T08:08:28Z run end: open PRs (all MERGE PLEASE, this session's merge calls are refused): openregister#14002 (local-changes 2.2), #14023 (object-level-sharing 7.2 ticked, holds on two instances), #14024 (organisation-public-read 2.2 measured, open); stackiq#2569 (profile schema rejected on fresh install), #2570 (profiles --apply keeps Active), #2571 (resolve after prune + 4.4 sandbox run in tasks.md). NEXT: stackiq 4.4 gap (3b) re-import re-creates local organization (DECISION line, stackiq lane); then re-run organisation-public-read 2.2 and tick it. Leases released.
PHASE 1 BUILD
- 2026-12-08T08:31:54Z START stackiq-uses-the-shared-organisation gap (3b) (re-import re-creates the local organisation; org migrations DECISION 7 Dec) branch app-lane/or-a3/organisation-retired-slug-import (stackiq, lease xrepo-stackiq-organisation-retired-slug-import)
- 2026-12-08T08:31:54Z PR stackiq#2572 built and verified (unit 5034, live NC34+PG16 full 4.4 + forced re-import); merge refused -> MERGE PLEASE. openregister#14024 note updated (2.2 ticks after the 4 stackiq PRs merge). #14002 #14023 #14024 still MERGE PLEASE (merge call refused again 08:15Z).
- 2026-12-08T08:33:01Z PR openregister#14028 archive a-completion-outcome-is-one-the-task-offers (MERGE PLEASE)
- 2026-12-08T08:33:57Z checked, not startable for this lane: shared-credentials 10.1 (doriath main-only, NOTE queued); rbac-default-authenticated 3/4 (flip waits on operators linking users to integriq/dossiq consumers, a person's timing call); CloudEvents purge tasks (production host only, laptop); virtual-schema 5.2 / organisations-are-objects 5.2 real-data runs (LOCALHOST, now unblocked on the stackiq side once #2569-#2572 merge)
- 2026-12-08T08:33:57Z run end: open PRs all MERGE PLEASE (this session's merge calls are refused): openregister#14002 #14023 #14024 (updated 893e716f) #14028; stackiq#2569 #2570 #2571 #2572. NEXT: once the four stackiq PRs land, tick organisation-public-read 2.2 on #14024's branch; localhost-1 runs stackiq 4.4 on the demo host. Leases released.
- 2026-12-08T09:55:55Z MERGED (by coordinator) openregister#14023, #14024; stackiq#2569, #2570, #2572 (#2571 contained). PR openregister#14037 ticks organisation-public-read 2.2 (MERGE PLEASE); change then archivable
PHASE 1 BUILD
- 2026-12-08T10:22:48Z openregister#14002 was dirty (baseline conflict): main merged in (8913d862), verified, merge refused -> MERGE PLEASE
- 2026-12-08T10:24:05Z PR openregister#14040 archive organisation-public-read (on top of #14037); MERGE PLEASE
- 2026-12-08T10:27:19Z OVERFLOW nextcloud-vue NCVUE-FIXES batch 7 part 1: PR nextcloud-vue#3281 (#551, #609) MERGE PLEASE; #703 #598 #1112 #330 left, lease released
- 2026-12-08T10:27:19Z run end: open MERGE PLEASE: openregister#14002 (main merged in, 8913d862), #14037, #14040 (archive organisation-public-read, after #14037); nextcloud-vue#3281. Remaining openregister CLOUD rows for this lane: none startable (rbac-default-authenticated is #13931 on the integrator path; object-level-sharing 8.3 flows/8.5 DECISION queued; the rest LOCALHOST/RUBEN/EXTERNAL). NEXT run: OVERFLOW issue batches. Leases released.
PHASE 1 BUILD
- 2026-12-08T11:15:09Z START openregister#9616 MariaDB/MySQL array, tmlo and related-row filters (dossiq-a3 NOTE 11:14:08Z; dossiq#5827 waits on it) branch app-lane/or-a3/mariadb-filters-9616 (lease xrepo-openregister-mariadb-filters-9616)
- 2026-12-08T11:19:28Z PR openregister#14048 closes #9616 (tmlo filters on MySQL/MariaDB; array + related-row parts were already on main); MERGE PLEASE. #14040 and #14002 had main merged in again (clean, verified), MERGE PLEASE re-queued
- 2026-12-08T11:20:12Z START OVERFLOW nextcloud-vue NCVUE-FIXES batch 7 part 2 (#703 #598 #1112 #330), lease nv-issues-7, branch app-lane/or-a3/nv-issues-7-part2
- 2026-12-08T11:27:06Z PR nextcloud-vue#3296 nv-issues-7 part 2 PR (#703 #330 #598 #1112), MERGE PLEASE; NCVUE-FIXES batch 7 complete with #3281
- 2026-12-08T11:27:28Z START OVERFLOW nextcloud-vue NCVUE-FIXES batch 14 (#2833 flow canvas error output), lease nv-issues-14, branch app-lane/or-a3/nv-issues-14
- 2026-12-08T11:29:59Z PR nextcloud-vue#3298 nv-issues-14 (#2833 flow error output), MERGE PLEASE; lease nv-issues-14 released
- 2026-12-08T11:30:20Z START OVERFLOW nextcloud-vue NCVUE-FIXES batch 10 (files browser #2188 #2189 #2190 #2817, #2191 if time), lease nv-issues-10, branch app-lane/or-a3/nv-issues-10
- 2026-12-08T11:33:21Z PR nextcloud-vue#3301 nv-issues-10 part 1 (#2190 #2189 #2188 #2817), MERGE PLEASE; #2191 column filters left for part 2
- 2026-12-08T11:35:51Z nextcloud-vue#3301 now carries #2191 too (head 34985f58): NCVUE-FIXES batch 10 complete; lease nv-issues-10 released
- 2026-12-08T11:36:19Z SKIP nv-issues-15: leased by another lane (START line above withdrawn)
- 2026-12-08T11:37:07Z START openregister: searchObjectsBySlug accepts a numeric schema id the register carries (dossiq#1361, DOSSIQ-FIXES batch 8 OR half), lease xrepo-openregister-slug-search-schema-id-1361, branch app-lane/or-a3/slug-search-schema-id
- 2026-12-08T11:38:33Z PR openregister#14052 (dossiq#1361 OR half: numeric schema id on the slug path), MERGE PLEASE; lease xrepo-openregister-slug-search-schema-id-1361 released
- 2026-12-08T11:39:04Z START OVERFLOW DOSSIQ-FIXES batch 17 part 1 (#5820 pill next to BSN, #5826 organisations column drift), lease dq-issues-17, branches app-lane/or-a3/dq-issues-17-nextcloud-vue + -dossiq
- 2026-12-08T11:43:11Z PR nextcloud-vue#3305 dq-issues-17 part 1 (dossiq#5820 #5826 fixed in CnDataTable/board CSS; no dossiq change, keeps board 211px), MERGE PLEASE. #5821 (relationship filter, L) left. Lease dq-issues-17 released
- 2026-12-08T11:43:30Z START OVERFLOW DOSSIQ-FIXES batch 15 nextcloud-vue half (#5335 #5341 #5342 #5345 #5347 personal settings dialog), lease dq-issues-15, branch app-lane/or-a3/dq-issues-15-nextcloud-vue
- 2026-12-08T11:46:33Z PR nextcloud-vue#3309 dq-issues-15 nc-vue half (dossiq#5335 #5341 #5342 #5345 #5347), MERGE PLEASE; dossiq half (#5343 #5344 #5348 #5351) left; lease dq-issues-15 released
- 2026-12-08T11:46:56Z START OVERFLOW DOSSIQ-FIXES batch 14 part 1 (dossiq-only small ones: #6594 #6595 #6599 #6602 first), lease dq-issues-14, branch app-lane/or-a3/dq-issues-14
- 2026-12-08T11:49:09Z PR dossiq#9093 dq-issues-14 part 1 (#6594 #6595 #6602; vitest not run, sparse checkout) + nextcloud-vue#3311 (#6599 library half), both MERGE PLEASE; #6599 dossiq line and the rest of batch 14 left; lease dq-issues-14 released
- 2026-12-08T11:50:04Z run end (session session-20261208T111459-44ef40c6): open MERGE PLEASE (this session's merge calls are refused): openregister#14048 (#9616 tmlo on MariaDB, closes it), #14052 (dossiq#1361: numeric schema id on the slug path), #14040 and #14002 (main merged in again); nextcloud-vue#3296 (NCVUE batch 7 part 2), #3298 (batch 14, #2833), #3301 (batch 10 complete), #3305 (dossiq#5820 #5826), #3309 (DOSSIQ batch 15 nc-vue half), #3311 (dossiq#6599 library half); dossiq#9093 (batch 14 part 1, vitest not run). NEXT: dossiq #6599 manifest line after #3311 + -dev; DOSSIQ batch 14 rest (#5868 #5871 #6600 #6601 #6609 #2452 #5881), batch 15 dossiq half (#5343 #5344 #5348 #5351), batch 16, batch 17 #5821. No OR CLOUD row startable. Leases released.
PHASE 1 BUILD
- 2026-12-08T12:27:15Z START OPENREGISTER-FIXES batch 1 (lease or-issues-1), branch app-lane/or-a3/or-issues-1
- 2026-12-08T12:27:15Z PR openregister#14054 batch 1 (#1954 #5144 #4074), merge refused -> MERGE PLEASE
- 2026-12-08T12:52:45Z batch 2 built on app-lane/or-a3/or-issues-2 (d9d90132d: #4926 #4705 #1534, #5140 already fixed by #5186); PR create hit GitHub secondary rate limit, retry later
- 2026-12-08T12:56:14Z batch 3 built on app-lane/or-a3/or-issues-3 (148a1a53d: #4653 #4652, #2718 part 2); PR create still rate-limited
- 2026-12-08T12:56:48Z batch 4: #5142 already fixed on main (authorization in destruction_list_register.json 1.1.0 + DestructionListAuthorizationTest), closed via batch 2 PR; #1955 Ruben's #11461, #2011 cross-repo sweep: not taken
- 2026-12-08T13:01:35Z batch 5 part 1 built on app-lane/or-a3/or-issues-5 (dc00cb23a: doelbinding on contracts/uses/used/referencedBy/geoFeatures/export; logs, audit-trails, files download left); PR creation blocked by GitHub secondary rate limit since 12:52Z
- 2026-12-08T13:06:21Z batch 12 part 1 built on app-lane/or-a3/or-issues-12 (609664856: #2727 #4311 #562 #4259); PR creation still blocked by GitHub secondary rate limit
- 2026-12-08T13:09:31Z PRs opened after the rate limit lifted: openregister#14056 (batch 2), #14057 (batch 3), #14058 (batch 5 part 1), #14059 (batch 12 part 1 + #3452); all MERGE PLEASE
- 2026-12-08T13:18:17Z PR openregister#14063 batch 13 part 1 (#4164 #2060), MERGE PLEASE; #3676 #4038 #4039 #2591 left
