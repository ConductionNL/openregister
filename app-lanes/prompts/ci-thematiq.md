# Lane ci-thematiq (16 Dec 2026): thematiq follows the fleet's CI rules

Read accounts/WORKER.md first. One non-draft PR in ConductionNL/thematiq from feature/ci-thematiq to main.
thematiq runs its own workflows instead of (or next to) the shared quality.yml: its PRs into main run PHPUnit on PHP 8.3 in shards and Playwright E2E, which the fleet rules no longer do on PRs into main. Bring thematiq's workflows in line with ADR-142, ADR-144 and ADR-145 (ConductionNL/.github openspec/architecture):
- PRs into main and pushes on main: PHPUnit on the newest PHP (8.4) x newest Nextcloud, one database; no E2E, no Newman, no CodeQL; jobs only for the paths that changed.
- drafts run nothing; ready_for_review starts the run.
- beta/stable* (PRs and pushes), dispatch and schedule: the full matrix, E2E, Newman, CodeQL.
Prefer calling the shared quality.yml with thematiq's inputs over keeping a private copy; keep any thematiq-only job (e.g. a token build check) but give it the same routing. Read back every file; YAML must parse. Touch accounts/done/ci-thematiq when the PR is open.
