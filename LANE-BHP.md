> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Push any unpushed work to its own branch, release your leases, log one HALTED line, and end. Do not start new work.

# Lane BHP: the municipality demo in the Baarn style to the Baarn boards (Ruben, 4 Dec 2026)

Ruben: "the Gemeente Baarn style in the movie also didn't match the boards we made". Goal: the live zuiddrecht demo in thematiq's `baarn` token set looks like the 9 boards on identity.conduction.nl/screens with `&ds=baarn`: NcLogin, DqHeader, DqSidebar, AppMenu, LpStart, LpToday, LpDepartment, LpManagement1440, LpIntranet1440 (spec workspace-demo `.github/compdiff/zuiddrecht-baarn.tsv`). Baarn wears its own logo with the arms (design-system #1341) and "Gemeente Baarn" / "Baarn" in every text (design-system #1342); the live demo must too (thematiq baarn set, theming name, login copy).

Start from the first measurement: workspace-demo Image run 47279957601 (zuiddrecht style=baarn); the coordinator publishes it as reports/zuiddrecht-baarn/<stamp> with a MEASURED line here. Fix the most visible differences first: login, header (one bar: logo + organisation + app name left, [+] right of the search; thematiq #2838), then the launchpad pages.

Rules: BUILD-BRIEF.md applies. Repos: thematiq (baarn set, login, header), workspace-demo (style/seed), launchpad/dossiq seed where boards need data. Ask a measurement with `MEASURE-REQUEST zuiddrecht STYLE=baarn boards=<...>` (runs on a GitHub runner). Write `FOR workspace-demo: baarn <APP>_REF=<sha> ...` for every pin the Baarn movie must be re-recorded on.
