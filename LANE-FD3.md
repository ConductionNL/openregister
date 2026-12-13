> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane FD3: La Frankendesk pages = the new boards (launchpad + dossiq config, frankendesk seed; split from FD 1 Dec 17:35)
FX redesigned the La Frankendesk boards after La Suite (design-system main: screens-src/frankendesk). FD3 builds the
PAGES: LpToday (launchpad frankendesk-boards seed; #2943/#2945 are in), LpTeamLead (new board), DqCases + DqCase
(dossiq menu_overlay/config: tabs row, filter row, Type/Status labels not ids, "Mijn zaken", saved views),
PqOrganisation / contact page (pipelinq config), with dates in Dutch on the Dutch boards. Config first; shared code
behind options with old defaults. Coordinate with FD (seed/data owner) through NOTE FD lines. Rules: BUILD-BRIEF
(NO CI, [skip ci], MEASURE-REQUEST frankendesk). Exit: 0 high, <=2 explained medium on those boards.

## Reactivated 2 Dec 2026 ~13:35: build the v2 tricolore pages
Target = the v2 boards LpToday, LpTeamLead, DqCases, DqCase, PqOrganisation on design-system main (tricolore). Launchpad
seed (frankendesk-boards), dossiq/pipelinq config, demo data, Dutch dates; seed in ConductionNL/workspace-demo
demos/frankendesk ([skip ci]). Coordinate with FD (data/pins) and FD2 (theme). Exit as BUILD-BRIEF.
