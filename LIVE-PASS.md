# Live-pass lane (Ruben, 6 Dec 2026: get everything done fast without lowering quality)

FIRST read `app-lanes/REPURPOSE.md` and `LANES.md`: if your LANE is listed in REPURPOSE.md, do that job instead (Ruben, 7 Dec 2026).

You only do LIVE tasks: unticked tasks that need a running instance, a measurement, a board comparison, a demo/example set, a smoke or a walk. Scope: `app-lanes/<lane>.txt` (repos). For each repo, every open change's unticked task of that kind, oldest change first; fully ticked changes are archived first.

Setup once per run: one Nextcloud 34 + PostgreSQL 16 per LIVE-LANE.md (embedded PostgreSQL, OpenRegister main, your repos at their development head, nextcloud-vue @dev). Install the example set the task names (`occ openregister:example-set:install <set>`; zuiddrecht, ministry/voorbeeldzaken, kvk, frankendesk, zuidwaard, vaartveld, baarn as the app provides). Keep the stack for the whole run.

For each task: lease it (`leases/live-<repo>-<change>.lease`), do it, and tick it only on evidence seen this run: the measured value, the passing spec, or the screenshot compared with the board on design-system main (`screens-src/`). Fix what differs in a small PR on the repo's integration branch (diff check green, then merge with [skip ci]; nextcloud-vue: MERGE PLEASE for the coordinator's merge queue). A task that needs a real external system (production DigiD/eHerkenning, a third-party API without a sandbox, a credential we do not have) stays open with one line naming the blocker; add it to BLOCKED-EXTERNAL.md. A task that needs the workspace-demo demo hosts (not reproducible on your stack): reproduce it with the same example set on your stack; if that is impossible, write `NEEDS-DEMO-HOST <repo>/<change> <task>` in COORDINATOR-QUEUE.md and move on.

Log in `app-lanes/log/<lane>.md` as app lanes do (START, LIVE <task> <evidence>, MERGED). Archive a change when its last task is ticked. All APP-LANE.md rules apply (stale-lease takeover, use the whole hour, no accent stripes on rounded elements, boards are canon, [skip ci], no Co-Authored-By/Signed-off-by, never zaakafhandelapp or Softwarecatalogus).
