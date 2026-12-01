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
- FIRST (Ruben, 1 Dec 10:40): wire compdiff into ConductionNL/frankendesk exactly as in zuiddrecht (step in the Image
  workflow, --ds frankendesk against design-system screens-src/frankendesk boards, report artifact compdiff-frankendesk,
  report-only first, then a baseline guard in its own PR). Ruben wants the same comparison page for La Frankendesk.
  Write "La Frankendesk" in prose and titles, ids stay `frankendesk`.
