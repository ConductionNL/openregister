> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane PX: pixel measurement in CI for KvK and Zuiddrecht (kvk-demo, zuiddrecht, design-system)
Goal: an objective pixel/component measure the other lanes can use in the cloud (BUILD-BRIEF "Pixel-perfect rule").
1. In ConductionNL/kvk-demo `.github/workflows/image.yml` (after the smoke test, same running stack): a job/step that checks out
   design-system main, installs playwright + Chromium, and runs `scripts/screens/compdiff/runall.sh` with a specs TSV for
   the KvK boards: kvk/Header, kvk/Sidebar (Dossiq page), kvk/AppMenu (click the app menu button open), kvk/SignIn
   (`--login none`), kvk/Dashboard, kvk/LpStart (as the registratiemedewerker), kvk/LpTeamLead (as the team lead), all with
   `--ds kvk` and the right users from the kvk cast. Upload the reports (json, md, png) as an artifact and write the flag counts
   per board into $GITHUB_STEP_SUMMARY. For KvK it reports only (does not fail) until the TQ/KD lanes finish.
2. The same in ConductionNL/zuiddrecht for its equivalent boards (its header, app menu, sidebar, login, start page LpToday and the
   role dashboards; find the right board ids in design-system screens.json and the zuiddrecht set, `--ds zuiddrecht`). Record
   the current flag counts per board as a committed baseline file; the step FAILS when a board's high or medium flag count rises
   above its baseline (this protects Zuiddrecht while thematiq/launchpad change for KvK). Lower counts update the baseline in a PR.
3. Document in both READMEs (one short section) how a lane measures its branch: pin the branch ref in a draft PR, read the
   artifact. Make the pins easy to override (workflow_dispatch inputs or one env block).
Respect launchpad's release window (no launchpad merges :45-:59) if you touch launchpad. Merge on green (authorised).
Log in log/PX.md; DONE when both repos run the measurement on main and the Zuiddrecht baseline is committed.

## Reopened 1 Dec 2026 10:30: measure the chrome properly
compdiff barely measures kvk-Header (1 board component), kvk-Sidebar (0) and the app menu tiles, so their counts say
nothing. Make compdiff detect and compare: header bar parts (logo, org/app label, pinned app links, search, create
button, bell, contacts, avatar + name + role), sidebar parts (create button, nav items with active state and accent,
section captions, badges), app menu tiles and sections. Generic (role-based detection), for every --ds. Also: the
first-run app menu tour must be dismissed before the AppMenu shot, and measure each board as the user the board shows
(Dashboard as sanne.verhoeven, not esmee.vos). Keep the Zuiddrecht baseline guard; rebaseline zuiddrecht only for
newly measured components, in its own PR. DONE when those boards report real component counts on kvk-demo main.
- (La Frankendesk wiring moved to lane FD, 1 Dec 10:55. PX: chrome measurement only.)

## FIRST, before anything else (Ruben, 1 Dec 14:00): local measurement without CI
Write LOCAL-MEASURE.md on this branch: how a lane starts the kvk-demo (and zuiddrecht, frankendesk) stack INSIDE its
cloud box and runs compdiff against it. Constraints seen so far: ghcr.io blobs and quay.io are blocked from the cloud;
Docker Hub may work. So: build the demo image locally from the repo's Dockerfile (base nextcloud from Docker Hub, apps
built from the *_REF commits), skip Keycloak (password login), seed with snapshot/seed.sh, then run design-system's
compdiff with --ds kvk|zuiddrecht|frankendesk. Measure how long it takes. If docker is not available in the box, find
the next best way (php built-in server + sqlite, or a prebuilt tarball) and write that down. Test the recipe end to end
once and log the counts. Commits [skip ci]. Then continue the chrome-measurement items.
