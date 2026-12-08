# lp-done rerun (cloud-lptq lane 23, run 3) 2026-12-08 ~08:05-08:35Z

Rig: NC 34.0.6 + PostgreSQL 16 + Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development ad311843 + the two fixes below.
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main b048da5; LpAdminGroupDashboards was stale and was rebuilt locally (build.py --only, not committed).

| row | before | after | note |
|---|---|---|---|
| LpAdminGroupDashboards | 1 | 0 CLEAN | launchpad#3824: group name weight 600 |
| LpPersonal | 2 | 2 | launchpad#3825: dialog titled Personal settings (now pairs by title), Count my visits state in the switch's description slot; crop 3.9 -> 3.6%. Left: dialog content inset 4 vs 14, Summary by email gapBelowTitle |
| LpEditAnnouncement | 1 | 1 | preview card radius (square-radius question) |
| LpConfigureWidget / LpConfigureWell | 2 / 2 | 2 / 2 | wait on nextcloud-vue#3262 (development) |
| LpMenuWidget | 2 | 2 | seed gap: zuiddrecht-boards has no dashboard with a menu widget (board draws 'Intranet employees'); the row lands on My workspace |
| LpStore | 2 | - | Publish is admin-only (REQ-STORE-013, row logs in as pieter); as admin nothing pairs: no register in the sandbox (T5) and a 'Set up Launchpad, step 1 of 3' dialog opens over the page for beheer |
| LpTitleWidget / LpKiosk | 1 / 1 | 1 / 1 | the board draws the organisation emblem beside the page title (titleX 74/85 vs 28); live has no emblem there |
