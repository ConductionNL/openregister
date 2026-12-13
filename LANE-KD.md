> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KD: KvK dashboards at container start + the default start page (launchpad, base development)
Ruben (30 Nov 17:00 UTC):
A. The default "Vandaag" start page (launchpad's shipped default dashboard every user lands on): make the Conduction,
   Sendent and Nextcloud tiles twice as wide and shrink the "Goedemiddag" greeting tile to make room (same row); drop the
   apps bar at the bottom of that page. This is launchpad's shipped default, used fleet-wide: coordinate with the launchpad/
   thematiq coordinator session (it ships launchpad demo seeds, zuiddrecht-boards #2843-#2847): read launchpad's recent
   history on that template before changing it, keep it small, one PR.
B. KvK dashboards available at container start, matching the KvK boards (design-system main, screens-src/kvk/:
   LpStart = registratiemedewerker start page, LpTeamLead = team lead, Dashboard = Nextcloud dashboard look): ship them as
   launchpad configuration for the kvk story, installed by the kvk example set (launchpad's fragment of
   `occ openregister:example-set:install kvk`, the way launchpad ships set fragments; or a launchpad seed command for a named
   story if that is its pattern), assigned per group from the kvk cast (registratie groups, teamleider ruud.hofstede, KCC).
   Use lane G9's merged pieces (launchpad #2852 team-lead template, nextcloud-vue #2587-#2589 widgets) where they fit. Data
   from the kvk set (Dossiq cases, Pipelinq tickets). No KVK names in code: config only.
Verify with the launchpad tests and a validator for the config; the KvK stack lane (KS) installs and smoke-tests it.
Rules: BUILD-BRIEF.md; merge on local green (authorised). Log in log/KD.md; DONE when A and B are merged.

## Conditions from the launchpad/thematiq coordinator (30 Nov 17:05 UTC), binding for part A
1. Boards are the UI canon: change the start page's board in design-system main in the same go (`LpToday`, formerly
   LpVandaag, and its 1440 variant), so board and template keep matching (their done check compares them tonight).
   design-system PR to main; merge it yourself (authorised); rebuild the boards the repo's way.
2. The top row was set by Ruben's REVIEW-LAUNCHPAD item 74: welcome banner, then the Conduction/Sendent/Nextcloud tiles
   and the weather in ONE row, 3 grid rows high. Change that row as a whole: tiles wider, greeting narrower, everything on
   the 52 + 16 px grid, and adjust launchpad's `ArrangeStartPageTop` repair step so existing start pages follow too.
3. Launchpad merges pause between :45 and :59 UTC every hour (release window): do not merge launchpad PRs then.

## Extension (Ruben, 1 Dec 06:40 UTC): the dashboards pixel-perfect
Read BUILD-BRIEF "Pixel-perfect rule" and compare-report.json (Dashboard, LpStart, LpTeamLead). Make the role start pages for
the kvk story match kvk/Dashboard, kvk/LpStart (registratiemedewerker) and kvk/LpTeamLead (team lead) pixel for pixel: greeting
band with figures, "Vandaag eerst", "Mijn werkvoorraad" (Dossiq cases of the user), "Vragen van het KCC" (Pipelinq), agenda,
news, "Snel naar" tiles, werkinstructies, team strip; for the team lead the KPI tiles, work per person, lead time per case type
against a norm, "Termijnen in gevaar", team presence (use G9's widgets: nextcloud-vue #2587-#2589, launchpad #2852). Widget
style for the kvk set as launchpad/thematiq set options: 4px orange top line, square corners, petrol title with icon, flat
cards (Zuiddrecht keeps its own). Assign per group from the cast, installed with the kvk example set. Measure with PX's
compdiff job; done = no high flags on the three boards and Zuiddrecht's LpToday baseline not exceeded (except your intended
LpToday change, which updates its board and baseline in the same go).

## SPLIT (1 Dec 06:50 UTC): this lane (KD = KD1) keeps kvk/Dashboard and the shared widget style options for the kvk set (orange
top line, square, petrol title, flat cards). Lane KD2 builds kvk/LpStart (registratiemedewerker), lane KD3 kvk/LpTeamLead (team
lead). Land the widget style options first; KD2/KD3 merge development in and use them.

## Do not wait for a launchpad release (Ruben, 1 Dec 2026 08:15)
The image already builds from source: set `LAUNCHPAD_REF` (and `THEMATIQ_REF` if needed) in kvk-demo's Dockerfile to a
launchpad development commit, e.g. 10ad83662ff9dc36d6d1c4387599c9af0c184bf8 (contains 7578f293 / #2886). Do the same for
every later fix: pin the merged commit, rebuild, measure. Switch back to release pins only when the demo is handed over.
