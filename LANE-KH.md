> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KH: the kvk-demo seed and demo data match the boards (kvk-demo main; config, not code)
Opened 1 Dec 2026 11:25 UTC by the coordinator after the comparison https://claude.ai/artifact/JQLoFyJSNWuu5bMasfgDKf
(read its screenshots: kvk-demo Image run 46620553695, artifact compdiff-kvk). Boards: design-system kvk/Header,
kvk/AppMenu, kvk/LpStart, kvk/LpTeamLead, kvk/Dashboard. Work in kvk-demo's snapshot/seed.sh and the kvk example set
(openregister, base main). Everything here is CONFIGURATION of features that already exist; if a feature is really
missing, build it generically in the owning app (BUILD-BRIEF) and say so in your log.

1. Header (every page). seed.sh still sets the pre-30-Nov look:
   - logoheader is the WHITE emblem (invisible on the white bar). Use the coloured KVK wordmark for both logo and
     logoheader (thematiq's workplace bar logo option; see thematiq #2409 / #2411 / #2420 for the option names).
   - `theming:config name "KVK"` -> "Kamer van Koophandel" (board: small "Kamer van Koophandel" over the app name).
   - Pinned apps for all users: Intranet (launchpad), Dossiq, Pipelinq, Agenda, Mail, via thematiq app config
     `menu.pinned` (ZR did this for zuiddrecht: read zuiddrecht's seed for the exact format).
   - Dashboard app disabled (Ruben 30 Nov), Calendar + Mail enabled (check they are).
   - Role line under the user name (Registratiemedewerker / Teamleider registratie): find the thematiq/core option
     (profile "role" or "headline" field) and seed it for the cast.
2. App menu: mark the first-run app menu tour as seen for every seeded user (so it never covers the menu); tile
   descriptions per app (zaken Handelsregister, klantcontact KCC, ...) and the "KVK-systemen" section with the four
   external links (Handelsregister, Mijn KVK, UBO-register, Deponeringen) as thematiq menu config; hide App Store and the
   "Nieuw maken" block for non-admins if thematiq has the option.
3. Demo data for the board stories (example set, date offsets only):
   - Team registratie Utrecht with 11 people and ~42 open cases spread as on kvk/LpTeamLead (Yusuf 9, Sanne 7, Iris 6
     incl. 1 overdue, ...); 6 at-risk deadlines incl. HR-2026-0349 22 days late.
   - Sanne: 7 cases, 1 balie appointment at 11:00, 2 deadlines this week; "Vandaag eerst" sources filled.
   - Calendar events per the boards (09:30 weekstart, 11:00 Fenna Roelofs balie 2, 14:00 terugbellen, 15:30 UBO 2.3).
   - Launchpad news items (Handelsregister / IT / Facilitair) visible on Dashboard and team page too.
   - Presence/status for the team (Aanwezig / Thuis / Verlof) if Nextcloud user status can be seeded.
   - Display names everywhere: the workload chart shows usernames (iris.brouwer); find why (chart groups by uid) and
     fix it generically (resolve display names) in the owning app.
Measure with compdiff after each image build (kvk-demo builds from *_REF commits; do not wait for releases).
Log in log/KH.md; DONE when 1-3 are merged and measured.
