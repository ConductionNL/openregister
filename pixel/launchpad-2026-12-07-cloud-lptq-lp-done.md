# lp-done (cloud-lptq lane 2) 2026-12-07: pixel pass, part 1 (58 rows of tests/compdiff/zuiddrecht.tsv)

Rig: NC 34.0.6 + PostgreSQL 16 (php -S, APCu, Redis), OpenRegister main, thematiq development, launchpad development 9b025823 + #3741, house style zuiddrecht (--sync-core), `launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main (74 Lp flats rebuilt locally with build.py --no-thumbs first).

Result: 53 of 58 measured, 16 compdiff-clean (5 Dec: 1 of 69): LpPublic, LpFirstTime, LpMore, LpMoreAll, LpMoreReadOnly, LpAddTile, LpVisibility, LpViewVersion, LpFlows, LpFlow, LpSetup, LpReadReceipts, LpAdminTemplates, LpKioskPlaylist, LpAdminDetailFields, LpAdminProfileFields
Not measured (step selectors miss the state on this seed, as 5 Dec): LpConfigureWell, LpEditTile, LpRestoreVersion, LpPersonal, LpEditAnnouncement.
Flagged components per board: LpStart 4 LpToday 16 LpWorkspace 14 LpDepartment 6 LpIntranet 12 LpIntranet1440 12 LpManagement 12 LpManagement1440 12 LpKiosk 1 LpMobile 7 LpTitleWidget 1 LpMenuWidget 2 LpEdit 6 LpDraft 2 LpDragWidget 4 LpChooseWidget 38 LpConfigureWidget 2 LpConfigureMenuWidget 4 LpRemoveWidget 1 LpDiscardChanges 1 LpDashboardSettings 1 LpShare 2 LpPublication 3 LpVersions 1 LpDeleteDashboard 1 LpStore 2 LpReports 3 LpAnnouncements 3 LpAdminGeneral 4 LpAdminRoles 5 LpAdminSharing 3 LpAdminSecurity 8 LpAdminKiosk 4 LpAdminAnalytics 4 LpAdminMaintenance 7 LpAdminDemoData 1 LpAdminGroupDashboards 1

Fixed this run: launchpad#3740 #3741 (confirm dialogs at the confirm role 560, Ruben 5 Dec option a); LpDiscardChanges / LpRemoveWidget / LpDeleteDashboard keep one flag each = board width 480/480/520, asked of the design lane.
Per-board reports in the folder of the same name.

## Part 2 (12:00-12:35Z): the 16 showcase rows, the admin tables, the radius decision

Showcases installed with `demo-showcases:install <id> --force` (all eight), same rig. compdiff flagged / paired:
LpDemoCaseHandler 7/8 (1440 7/8), LpDemoDeBron 0/3 (1440 0/1: few cards pair, see report), LpDemoDeLinden 2/5 (2/3), LpDemoDrilldown 5/6 (5/6), LpDemoGemeenteDuin 6/13 (6/6), LpDemoHorizonLabs 5/8 (5/6), LpDemoVanDerBerg 3/6 (3/4), LpDemoKcc 5/12 (5/12).

Most of the change since r-final-1 (1 Dec) is ONE cause: `props.borderRadius 12 > 0` on dashboard cards. thematiq `square-surfaces-zuiddrecht-baarn` (archived 7 Dec) squares every surface in the zuiddrecht style on Ruben's 5 Dec decision ("square corners in every demo style, overriding boards that draw rounded cards"). That is accepted, not an app red. With radius-only components set aside (radius-classification.txt): LpDemoDeLinden, LpDemoDeLinden1440 and LpDemoHorizonLabs are clean. LpDemoHorizonLabs1440 has 1 left (Sprint 14). LpIntranet1440 has 8 of 12 radius-only, LpManagement1440 6 of 12, LpToday and LpWorkspace 4 each. The design-system zuiddrecht ds should draw 0 (asked of the design lane).

Fixed: launchpad#3752. Core server.css `table { white-space: nowrap }` kept AdminTable rows from wrapping, and the Demo data table ran 320 px out of its card. Its pill now matches the board. LpAdminDemoData went 1 -> 0 flagged, and the other 14 admin boards are unchanged.

## Next steps for whoever continues (largest groups first)
1. Dashboard settings dialog (LpDashboardSettings, LpShare, LpVersions, LpPublication): the board draws Details as a two-column grid (Title | Parent dashboard; Opens in | Drill-down levels, under a 'View' section with Theme | Language of this dashboard), a compact icon row (7 icons + Custom image) instead of the inline CnIconBrowser, a Copy link line under Web address name, and Extra details (Department | Owner) last. Live is one column with the full icon browser. src/modals/DashboardConfigModal.vue (2231 lines): a structural rebuild, not a CSS tweak. The dialog flag on all four boards (header.actions 0>6, separator, gapBelowTitle 21.5>79) comes from the tabs sitting in the header slot.
2. LpChooseWidget (38): the board's picker is a category rail + rows; live is CnAddWidgetModal (as 5 Dec).
3. Admin cards (LpAdminSecurity 8, LpAdminMaintenance 7, LpAdminRoles 5, LpAdminGeneral 5, LpAdminKiosk 4, LpAdminAnalytics 4): content.gapBelowTitle / firstRowInsetLeft / structure per card. See per-board reports.
4. Demo dashboards (LpToday 16, LpWorkspace 15, LpIntranet 12, LpManagement 12): after the radius set-aside, mostly cards of apps the sandbox lacks (T5) and seed content, as 5 Dec.
5. Not measured (step selectors miss the state): LpConfigureWell, LpEditTile, LpRestoreVersion, LpPersonal, LpEditAnnouncement. Their rows in tests/compdiff/zuiddrecht.tsv need new steps.
