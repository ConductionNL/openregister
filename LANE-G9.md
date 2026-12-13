> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G9: team leader start page (launchpad + nextcloud-vue)
Gap #9 in feasibility.md. Board: kvk/LpTeamleider (English name after ADR-007), design-system branch feat/kvk-screens.
Missing today: lead time per case type against a norm, a next action per row in "Termijnen in gevaar", and team
presence with role and status. Build generically as configurable launchpad/nextcloud-vue widgets (no KVK in code):
1. a KPI/bar widget showing an aggregate per group (e.g. average lead time per case type) against a configured norm,
   reading from an app's API or OpenRegister aggregations;
2. a table widget column that renders a per-row next action (link/button from row data, configurable);
3. a team widget: members of a group with role and Nextcloud user status (online/away/afwezig), configurable group.
Then a launchpad page configuration for a team lead (as Buildiq/launchpad config, not code) that reproduces the board
with Dossiq's KvK cases (dossiq development has the KvK packages and example set, #7552-#7577).
Repos: launchpad (development), nextcloud-vue (development).
