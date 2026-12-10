# lp-done pixel rerun (cloud-lptq lane 23) 2026-12-08 ~04:55-05:50Z

Rig: NC 34.0.6 (github.com/nextcloud-releases tarball) + PostgreSQL 16 + Redis + APCu, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main c29fb88f, thematiq development 0289e81 (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 98e7ad5 (#3807 in).
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main 4daf00d; 15 stale Lp flats rebuilt locally with build.py --no-thumbs (not committed).

All 58 rows of tests/compdiff/zuiddrecht.tsv measured. Clean (paired > 0, 0 flagged), 15:
LpEditTile LpRemoveWidget LpVisibility LpDiscardChanges LpDashboardSettings LpShare LpVersions LpDeleteDashboard LpSetup LpKioskPlaylist LpReadReceipts LpAdminTemplates LpAdminDemoData LpAdminDetailFields LpAdminProfileFields
Pair nothing (0 flagged, vacuous): LpRestoreVersion (no saved version in a fresh seed: Restore disabled), LpFlows, LpFlow (no flows in this seed: empty list).
Flagged: LpStart 4 LpToday 12 LpWorkspace 10 LpDepartment 6 LpIntranet 12 LpIntranet1440 4 LpManagement 12 LpManagement1440 6 LpKiosk 1 LpMobile 7 LpTitleWidget 1 LpMenuWidget 2 LpEdit 6 LpDraft 2 LpDragWidget 4 LpChooseWidget 5 LpAddTile 3 LpConfigureWidget 2 LpConfigureWell 2 LpConfigureMenuWidget 4 LpPublication 1 LpPersonal 2 LpStore 2 LpReports 3 LpAnnouncements 3 LpEditAnnouncement 2 LpAdminGeneral 4 LpAdminRoles 5 LpAdminSharing 3 LpAdminSecurity 8 LpAdminKiosk 4 LpAdminAnalytics 5 LpAdminMaintenance 7 LpAdminGroupDashboards 1
Notable moves since 7 Dec: LpEditTile 1 -> 0, LpPublication 2 -> 1 (Draft tint, no draft in the seed), LpChooseWidget 38 -> 5 (shared CnWidgetPicker, #3803/#3807), LpEditAnnouncement 3 -> 2.

Fixed:
- nextcloud-vue#3264 (main, 2.312.2) + #3265 (development, merged): CnLanguageSwitch buttons kept core's 3px button margin (core rule 0,2,1 beat the scoped one-class rule), row 44 px instead of 38. With the CSS injected: LpEditAnnouncement Language card 2 -> 0 flags (LpEditAnnouncement-with-nv3264.md), LpConfigureWidget 3 -> 1 (width left = nv#3262). Reaches launchpad with the next dev-channel release (none cut yet at 05:45Z) + bump.
- launchpad#3809: LpConfigureWell clicks cn-widget-picker-add (the picker moved in #3807); LpRestoreVersion skips a disabled Restore.

Left on LpEditAnnouncement after nv#3264: the preview card only. radius 12 vs 0 (square-radius question; board uses var(--sc-radius-lg) = 0 in zuiddrecht) and "header present": the board draws the title as <strong>, live as a heading (reads as a title row). Not a launchpad fix.
