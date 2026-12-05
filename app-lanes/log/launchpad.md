# launchpad app lane log
- 2026-12-05T11:48:32Z PHASE 1 BUILD (scope: every open change of launchpad = demo-seed-brand-tiles only; its one open task, the Baarn half of the LpToday measurement, needs a workspace-demo runner with the organisation's confirmation for the restricted baarn set (outside the fleet), and done-launchpad holds lease done-launchpad on it; nothing to build)
- 2026-12-05T11:48:32Z PHASE 2 BOARD COMPARISON: nothing (Zuiddrecht half already compared 0 flags by done-launchpad)
- 2026-12-05T11:48:32Z PHASE 3 TESTING: nothing of this lane's own
- 2026-12-05T11:48:32Z PHASE 4 ARCHIVE: demo-seed-brand-tiles not archivable (Baarn task open, blocked outside the fleet)
DONE
- 2026-12-05T11:48:32Z OVERFLOW run start
- 2026-12-05T11:49:37Z START OVERFLOW openregister/tasks-progress-report branch app-lane/launchpad/tasks-progress-report (4.2: the inbox applies the overdue link's flow, node and overdue filters)
- 2026-12-05T11:58:10Z MERGED nextcloud-vue#2858 (Release unblocked: intlCache.spec.js import order); openregister/tasks-progress-report 4.2 waits on -dev.15 for nc-vue#2853
- 2026-12-05T12:07:18Z OVERFLOW openregister/tasks-progress-report: 4.2 green live (NC34+PG16, nc-vue development), BOARD none (no board for the progress page), archived on branch app-lane/launchpad/tasks-progress-report; PR waits on nc-vue -dev.15 for the lockfile bump
- 2026-12-05T12:08:31Z START OVERFLOW openregister/record-star-follow-and-unread-on-screen branch app-lane/launchpad/record-star-follow-and-unread-on-screen (3.1 follow column on with nc-vue#2847 once -dev.15 is out; 4.3; or-12 silent since 09:45Z)
- 2026-12-05T12:15:33Z OVERFLOW openregister/record-star-follow-and-unread-on-screen: 3.1 follow column on (e2e 5 passed live on nc-vue development, jest 3/3), 4.3 matrix rows built, archived on branch app-lane/launchpad/record-star-follow-and-unread-on-screen; both OR PRs wait on nc-vue -dev.15 for the lockfile bump
- 2026-12-05T12:38:41Z MERGED OVERFLOW openregister/tasks-progress-report openregister#11921 (536aac6d; 4.2 e2e follows the overdue link into the narrowed inbox, lockfile nc-vue 2.312.0-dev.15, ARCHIVED)
- 2026-12-05T12:38:41Z MERGED OVERFLOW openregister/record-star-follow-and-unread-on-screen openregister#11938 (9d1ca44c; follow column on /tables, e2e 5 passed live, rec-favourites/rec-follow/rec-unread built, ARCHIVED)
- 2026-12-05T12:39:03Z OVERFLOW run end: the rest of or-12/or-11's tails is blocked (outside the fleet, an unbuilt UI, another release) or held by the active or-11 lane; dossiq leftovers wait on releases or frankendesk lane FD
- 2026-12-05T16:46:30Z OVERFLOW run start
- 2026-12-05T16:48:32Z START OVERFLOW openregister/register-document-store V.1-V.5 (verify + archive) branch app-lane/launchpad/register-document-store
- 2026-12-05T17:16:52Z MERGED OVERFLOW openregister/register-document-store openregister#12253 (ce7e023d; V.1-V.5 verified on main: 10 change test files OK, full unit 70539/33E/18F all outside the change, hydra delta gates pass; REQ-RDS-001..005 into specs/file-actions, 43 @spec tags repointed, ARCHIVED)
- 2026-12-05T17:17:19Z START OVERFLOW openregister/anonymisation-image-seam V.1-V.5 (verify + archive) branch app-lane/launchpad/anonymisation-image-seam
