# lp-done (cloud-lptq lane 2) 2026-12-07: pixel pass, part 1 (58 rows of tests/compdiff/zuiddrecht.tsv)

Rig: NC 34.0.6 + PostgreSQL 16 (php -S, APCu, Redis), OpenRegister main, thematiq development, launchpad development 9b025823 + #3741, house style zuiddrecht (--sync-core), `launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main (74 Lp flats rebuilt locally with build.py --no-thumbs first).

Result: 53 of 58 measured, 16 compdiff-clean (5 Dec: 1 of 69): LpPublic, LpFirstTime, LpMore, LpMoreAll, LpMoreReadOnly, LpAddTile, LpVisibility, LpViewVersion, LpFlows, LpFlow, LpSetup, LpReadReceipts, LpAdminTemplates, LpKioskPlaylist, LpAdminDetailFields, LpAdminProfileFields
Not measured (step selectors miss the state on this seed, as 5 Dec): LpConfigureWell, LpEditTile, LpRestoreVersion, LpPersonal, LpEditAnnouncement.
Flagged components per board: LpStart 4 LpToday 16 LpWorkspace 14 LpDepartment 6 LpIntranet 12 LpIntranet1440 12 LpManagement 12 LpManagement1440 12 LpKiosk 1 LpMobile 7 LpTitleWidget 1 LpMenuWidget 2 LpEdit 6 LpDraft 2 LpDragWidget 4 LpChooseWidget 38 LpConfigureWidget 2 LpConfigureMenuWidget 4 LpRemoveWidget 1 LpDiscardChanges 1 LpDashboardSettings 1 LpShare 2 LpPublication 3 LpVersions 1 LpDeleteDashboard 1 LpStore 2 LpReports 3 LpAnnouncements 3 LpAdminGeneral 4 LpAdminRoles 5 LpAdminSharing 3 LpAdminSecurity 8 LpAdminKiosk 4 LpAdminAnalytics 4 LpAdminMaintenance 7 LpAdminDemoData 1 LpAdminGroupDashboards 1

Fixed this run: launchpad#3740 #3741 (confirm dialogs at the confirm role 560, Ruben 5 Dec option a); LpDiscardChanges / LpRemoveWidget / LpDeleteDashboard keep one flag each = board width 480/480/520, asked of the design lane.
Per-board reports in the folder of the same name.
