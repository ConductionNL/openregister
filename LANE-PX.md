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
