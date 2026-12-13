> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KPB: build the Mijn KVK portal to the redrawn board (build, Opus; Ruben 5 Dec 2026)

Start only when log/KPD.md ends with DONE. Until then, write "waiting for KPD" and end.

1. Read LANE-KPD.md and log/KPD.md for the redrawn board `kvk-PtStart` and its measurable spec.
2. Find what renders the Mijn KVK portal in the KvK demo (the public portal page in the kvk seed; check workspace-demo demos/kvk and the portal app it uses) and build it to the board: the left edge, the rhythm, the lockup, square cards, the login card aligned. Keep every change in the kvk set or the kvk seed, so other demos are untouched.
3. Add `kvk-PtStart` with its portal route to workspace-demo `.github/compdiff/kvk.tsv`, so it is measured from now on. Measure on a GitHub runner (`gh workflow run image.yml -R ConductionNL/workspace-demo --ref main -f demo=kvk -f boards=PtStart,... -f push=false -f <app>_ref=<sha>`) until PtStart has 0 high and at most 2 explained medium, and the 8 KvK boards stay at their exit.
4. Merge your own verified PRs ([skip ci]); NEEDS-COORDINATOR if refused. Write `FOR workspace-demo: #13 kvk <APP>_REF=<sha> ...` for the KvK movie, then `DONE`.

Rules: BUILD-BRIEF.md applies.

## Also: the portal's own sign-in page (Ruben, 5 Dec 13:27)
Build the in-portal sign-in from KPD's `kvk-PtSignIn` board, so that "Inloggen" on Mijn KVK no longer opens the Nextcloud workplace login. It must be a page in the portal (the portal app's own route and template, in the kvk seed or style) that signs the demo entrepreneur in and returns them to Mijn KVK. The workplace login (kvk-SignIn) stays as it is for staff. Add `kvk-PtSignIn` to kvk.tsv and measure it. Tell the movie session in your FOR workspace-demo line that the KvK movie's portal login now goes through this page.

## Also: the Mijn KVK environment (Ruben, 5 Dec 13:40)
After KPD, wait for log/KMY.md DONE too, then build KMY's Mijn boards (PtHome, PtStatus, PtMessages, PtCompany) in the KvK portal with the kvk seed (Fenna, Bakkerij De Gouden Korst), add them to kvk.tsv and measure them. Your #13 line lists the routes, so the movie can show Fenna's Mijn KVK. It may go out in two parts: #13a for portal start + sign-in when KPD is built, #13b for the Mijn pages.

## Backlog round (Ruben, 6 Dec evening): REOPENED
Ruben asked for the whole backlog. You own the portal/theme pages: **kvk-PtMessages** (3 high / 6 medium), **kvk-PtCompany** (2 / 0) and **kvk-PtStart** (1 / 1), measured against reports/kvk/20261206-1657.
- Each page must reach 0 high and at most 2 explained medium. PtSignIn and PtHome stay 0/0.
- **Not yours:** kvk-PtStatus belongs to the new lane KPS (LANE-KPS.md). Do not touch dossiq's citizen case page or portaliq CitizenCase.
- Measure only your boards (`-f boards=PtMessages,PtCompany,PtStart`). KPS measures PtStatus in parallel, so never cancel its runs.
- Exit: write `FOR workspace-demo: #13c kvk PORTALIQ_REF=<sha> THEMATIQ_REF=<sha> DOSSIQ_REF=<sha>` with full SHAs, plus which pages changed, then `DONE` as the last line.
- The coordinator combines your #13c and KPS's #13c into the final KvK take.
